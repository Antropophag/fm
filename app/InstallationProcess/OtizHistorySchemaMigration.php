<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Derived invalidation tokens only. Neither a checklist revision nor an admission decision. */
final class OtizHistorySchemaMigration
{
    public static function apply(\mysqli $db, string $prefix = ''): array
    {
        $table = self::table($prefix);
        // Statement replication would generate different tokens on replicas.
        if ($db->query("SELECT @@global.log_bin AND @@session.binlog_format='STATEMENT'")->fetch_column()) {
            return ['reason'=>'SCHEMA_MIGRATION_CONFLICT'];
        }
        $db->query("CREATE TABLE IF NOT EXISTS `$table` (
            case_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
            generation BINARY(16) NOT NULL
        ) ENGINE=InnoDB");
        self::assertShape($db, $table);
        // The migration account owns the triggers. Check its effective DML rights
        // on this database even on a no-op repeat, without touching any rows.
        $db->query("INSERT INTO `$table` (case_id,generation) SELECT 0,RANDOM_BYTES(16) WHERE FALSE
            ON DUPLICATE KEY UPDATE generation=VALUES(generation)");
        $hasEpoch = $db->query("SELECT 1 FROM `$table` WHERE case_id=0")->num_rows !== 0;
        $changed = false;
        foreach (self::triggers($prefix) as $name => $definition) {
            if (self::installed($db, $name, $definition)) continue;
            // An initialized epoch plus a missing trigger is drift, not an
            // interrupted installation. Never bless the untracked interval.
            if ($hasEpoch) return ['reason'=>'SCHEMA_MIGRATION_CONFLICT'];
            [$source, $event, $body] = $definition;
            $db->query("CREATE TRIGGER `$name` AFTER $event ON `$source` FOR EACH ROW $body");
            $changed = true;
        }
        if (!$hasEpoch) {
            self::renewEpoch($db, $prefix);
            $changed = true;
        }
        $operations = $prefix.'fm2_checklist_operations';
        $after = 0;
        do {
            $rows = $db->query("SELECT DISTINCT o.installation_case_id FROM `$operations` o
                LEFT JOIN `$table` m ON m.case_id=o.installation_case_id
                WHERE m.case_id IS NULL AND o.installation_case_id > $after
                ORDER BY o.installation_case_id LIMIT 500")->fetch_all();
            if (!$rows) break;
            $after = $rows[array_key_last($rows)][0];
            $values = implode(',', array_map(static fn(array $r): string => "($r[0],RANDOM_BYTES(16))", $rows));
            // Never replace a token written by a concurrent operation or a prior batch.
            $db->query("INSERT INTO `$table` (case_id,generation) VALUES $values
                ON DUPLICATE KEY UPDATE generation=`$table`.generation");
            $changed = $changed || $db->affected_rows > 0;
        } while (count($rows) === 500);
        self::assertCompatible($db, $prefix);
        return ['applied'=>$changed, 'schemaVersion'=>49];
    }

    /** Case zero is a shared epoch, also rotated for unresolved installer links. */
    public static function renewEpoch(\mysqli $db, string $prefix): void
    {
        $table = self::table($prefix);
        $db->query("INSERT INTO `$table` (case_id,generation) VALUES (0,RANDOM_BYTES(16))
            ON DUPLICATE KEY UPDATE generation=VALUES(generation)");
    }

    public static function assertCompatible(\mysqli $db, string $prefix = ''): void
    {
        self::assertReadable($db, $prefix);
        $table = self::table($prefix);
        if ($db->query("SELECT 1 FROM `{$prefix}fm2_checklist_operations` o LEFT JOIN `$table` m
            ON m.case_id=o.installation_case_id WHERE m.case_id IS NULL LIMIT 1")->num_rows) {
            throw new \RuntimeException('OTIZ_HISTORY_BACKFILL_INCOMPLETE');
        }
        foreach (self::triggers($prefix) as $name => $definition) {
            if (!self::installed($db, $name, $definition)) throw new \RuntimeException('OTIZ_HISTORY_TRIGGER_MISSING');
        }
    }

    /** Runtime has DML privileges, not TRIGGER. An absent case token is never proof. */
    public static function assertReadable(\mysqli $db, string $prefix): void
    {
        $table = self::table($prefix);
        self::assertShape($db, $table);
        if (!$db->query("SELECT 1 FROM `$table` WHERE case_id=0")->num_rows) {
            throw new \RuntimeException('OTIZ_HISTORY_EPOCH_MISSING');
        }
    }

    private static function table(string $prefix): string
    {
        if (!preg_match('/^[A-Za-z0-9_]{0,25}$/D', $prefix)) throw new \InvalidArgumentException('INVALID_TABLE_PREFIX');
        return $prefix.'fm2_otiz_history_markers';
    }

    private static function assertShape(\mysqli $db, string $table): void
    {
        $columns = $db->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_KEY,EXTRA FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' ORDER BY ORDINAL_POSITION")->fetch_all();
        if ($columns !== [['case_id','bigint(20) unsigned','NO','PRI',''],['generation','binary(16)','NO','','']]
            || !$db->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME='$table' AND ENGINE='InnoDB'")->num_rows) {
            throw new \RuntimeException('OTIZ_HISTORY_SCHEMA_MISMATCH');
        }
    }

    private static function installed(\mysqli $db, string $name, array $definition): bool
    {
        $row = $db->query("SELECT EVENT_OBJECT_TABLE,EVENT_MANIPULATION,ACTION_STATEMENT,ACTION_TIMING,
            BINARY DEFINER=BINARY CURRENT_USER()
            FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME='$name'")->fetch_row();
        if (!$row) return false;
        if ($row !== [...$definition, 'AFTER', '1']) throw new \RuntimeException('OTIZ_HISTORY_TRIGGER_MISMATCH');
        return true;
    }

    /** Canonical definitions shared with full-dump restore verification. */
    public static function triggers(string $prefix): iterable
    {
        $table = self::table($prefix);
        $operations = $prefix.'fm2_checklist_operations';
        $installers = $prefix.'fm2_checklist_operation_installers';
        foreach (['INSERT','UPDATE','DELETE'] as $event) {
            $first = $event === 'INSERT' ? 'NEW' : 'OLD';
            $last = $event === 'DELETE' ? 'OLD' : 'NEW';
            $a = "$first.installation_case_id";
            $b = "$last.installation_case_id";
            $body = self::touch($table, $a, $b);
            yield $prefix.'otiz_op_'.$event => [$operations, $event, $body];

            // A writer may have an old REPEATABLE READ snapshot. Lock the current
            // parents in key order. Unknown links invalidate the entire epoch,
            // including a concurrent parent insert under READ COMMITTED.
            $x = "$first.client_operation_id";
            $y = "$last.client_operation_id";
            $lookup = "SELECT installation_case_id INTO a FROM `$operations` WHERE client_operation_id=LEAST($x,$y) LOCK IN SHARE MODE;";
            if ($event === 'UPDATE') {
                $lookup .= " SELECT installation_case_id INTO b FROM `$operations` WHERE client_operation_id=GREATEST($x,$y) LOCK IN SHARE MODE;";
            } else {
                $lookup .= ' SET b=a;';
            }
            $body = 'BEGIN DECLARE a,b BIGINT UNSIGNED DEFAULT 0; '.$lookup.' '.self::touch($table, 'a', 'b').'; END';
            yield $prefix.'otiz_inst_'.$event => [$installers, $event, $body];
        }
    }

    private static function touch(string $table, string $a, string $b): string
    {
        $insert = "INSERT INTO `$table` (case_id,generation) VALUES";
        $update = 'ON DUPLICATE KEY UPDATE generation=VALUES(generation)';
        // Only installation may create the epoch. An orphan written between two
        // CREATE TRIGGER statements must not make a partial install look complete.
        $low = $a === $b ? $a : "LEAST($a,$b)";
        $first = "IF $low=0 THEN UPDATE `$table` SET generation=RANDOM_BYTES(16) WHERE case_id=0;
            ELSE $insert ($low,RANDOM_BYTES(16)) $update; END IF;";
        if ($a === $b) return "BEGIN $first END";
        return "BEGIN $first
            IF $a <> $b THEN $insert (GREATEST($a,$b),RANDOM_BYTES(16)) $update; END IF; END";
    }
}
