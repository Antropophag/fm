<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Canonical schema45 owner for factory-number matching and reconciliation evidence. */
final class FactoryNumberReconciliationSchemaMigration
{
    /** @return array<string,array{columns:list<string>,keys:array<string,array{int,string}>,checks:list<string>,foreign?:list<array{mixed,string,mixed}>}> */
    private static function schema(): array
    {
        $json = static fn(string $field, int $limit = 1048576): array => [
            "JSON_VALID({$field}_json)",
            "JSON_TYPE({$field}_json)='OBJECT'",
            "OCTET_LENGTH({$field}_json)<={$limit}",
            "{$field}_sha256=SHA2({$field}_json,256)",
        ];
        return [
            'fm2_factory_match_runs' => [
                'columns' => ['run_id char(36)', 'scope_key char(64)', 'input_sha256 char(64)', 'observed_at_utc datetime(6)', 'created_at_utc datetime(6)', 'manifest_json longtext', 'manifest_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'run_id'], 'scope_time'=>[1,'scope_key,created_at_utc'], 'scope_run'=>[0,'scope_key,run_id']],
                'checks' => $json('manifest'),
            ],
            'fm2_factory_match_chunks' => [
                'columns' => ['run_id char(36)', 'kind varchar(16)', 'ordinal int(10) unsigned', 'item_count smallint(5) unsigned', 'payload_json longtext', 'payload_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'run_id,kind,ordinal']],
                'checks' => ["kind IN('source','targets','houses','dictionary','results')", 'JSON_VALID(payload_json)', "JSON_TYPE(payload_json)='ARRAY'", 'OCTET_LENGTH(payload_json)<=4194304', 'payload_sha256=SHA2(payload_json,256)', 'item_count BETWEEN 1 AND 128', 'JSON_LENGTH(payload_json)=item_count'],
                'foreign' => [['run_id','fm2_factory_match_runs','run_id']],
            ],
            'fm2_factory_match_heads' => [
                'columns' => ['scope_key char(64)', 'revision bigint(20) unsigned', 'run_id char(36) NULL', 'epoch char(36)', 'attempt_json longtext', 'attempt_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'scope_key'], 'head_run'=>[1,'scope_key,run_id']],
                'checks' => $json('attempt'),
                'foreign' => [[['scope_key','run_id'],'fm2_factory_match_runs',['scope_key','run_id']]],
            ],
            'fm2_factory_address_events' => [
                'columns' => ['event_id char(36)', 'scope_key char(64)', 'subject_key char(64)', 'revision bigint(20) unsigned', 'actor_user_id bigint(20) unsigned', 'kind varchar(16)', 'raw_address_sha256 char(64)', 'recorded_at_utc datetime(6)', 'event_json longtext', 'event_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'event_id'], 'subject_revision'=>[0,'scope_key,subject_key,revision'], 'event_identity'=>[0,'scope_key,subject_key,revision,event_id']],
                'checks' => [...$json('event'), 'revision>0', 'actor_user_id>0', "kind IN('correct','alias','revoke')"],
            ],
            'fm2_factory_address_current' => [
                'columns' => ['scope_key char(64)', 'subject_key char(64)', 'revision bigint(20) unsigned', 'event_id char(36)'],
                'keys' => ['PRIMARY'=>[0,'scope_key,subject_key'], 'current_event'=>[1,'scope_key,subject_key,revision,event_id']],
                'checks' => ['revision>0'],
                'foreign' => [[['scope_key','subject_key','revision','event_id'],'fm2_factory_address_events',['scope_key','subject_key','revision','event_id']]],
            ],
            'fm2_factory_match_receipts' => [
                'columns' => ['actor_user_id bigint(20) unsigned', 'request_id char(36)', 'scope_key char(64)', 'fingerprint char(64)', 'outcome_json longtext', 'outcome_sha256 char(64)', 'recorded_at_utc datetime(6)'],
                'keys' => ['PRIMARY'=>[0,'actor_user_id,request_id']],
                'checks' => [...$json('outcome'), 'actor_user_id>0'],
            ],
            'fm2_factory_match_rematch' => [
                'columns' => ['scope_key char(64)', 'requested_revision bigint(20) unsigned', 'completed_revision bigint(20) unsigned', 'lease_owner char(36) NULL', 'lease_until_utc datetime(6) NULL'],
                'keys' => ['PRIMARY'=>[0,'scope_key']],
                'checks' => ['completed_revision<=requested_revision', '(lease_owner IS NULL)=(lease_until_utc IS NULL)'],
            ],
            'fm2_factory_house_cache' => [
                'columns' => ['entry_id char(36)', 'request_sha256 char(64)', 'entry_version bigint(20) unsigned', 'result varchar(24)', 'catalog_revision varchar(128)', 'rules_version varchar(64)', 'captured_at_utc datetime(6)', 'expires_at_utc datetime(6)', 'evidence_json longtext', 'evidence_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'entry_id'], 'request_version'=>[0,'request_sha256,entry_version']],
                'checks' => [...$json('evidence'), 'entry_version>0', 'expires_at_utc>=captured_at_utc', "result IN('accepted','negative','no_target','provider_error')"],
            ],
            'fm2_factory_paid_batches' => [
                'columns' => ['batch_id char(36)', 'scope_key char(64)', 'batch_sha256 char(64)', 'request_cap int(10) unsigned DEFAULT 0', 'reserved_count int(10) unsigned DEFAULT 0', 'actor_user_id bigint(20) unsigned', 'approved_at_utc datetime(6)', 'expires_at_utc datetime(6)', 'approval_json longtext', 'approval_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'batch_id']],
                'checks' => [...$json('approval'), 'reserved_count<=request_cap', 'actor_user_id>0', 'expires_at_utc>=approved_at_utc'],
            ],
            'fm2_factory_paid_attempts' => [
                'columns' => ['attempt_id char(36)', 'batch_id char(36)', 'request_sha256 char(64)', 'state varchar(16)', 'inflight_key char(64) NULL', 'created_at_utc datetime(6)', 'updated_at_utc datetime(6)', 'outcome_json longtext', 'outcome_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'attempt_id'], 'attempt_batch'=>[1,'batch_id'], 'one_inflight'=>[0,'inflight_key']],
                'checks' => [...$json('outcome'), "state IN('reserved','unknown','completed','cancelled')", "((state IN('reserved','unknown')) AND inflight_key=request_sha256 AND inflight_key IS NOT NULL) OR ((state IN('completed','cancelled')) AND inflight_key IS NULL)", 'updated_at_utc>=created_at_utc'],
                'foreign' => [['batch_id','fm2_factory_paid_batches','batch_id']],
            ],
        ];
    }

    public static function apply(\mysqli $db, string $prefix): array
    {
        self::validPrefix($prefix);
        $schema = self::schema();
        foreach (array_keys($schema) as $name) {
            if (self::exists($db, $prefix.$name)) self::assertTable($db, $prefix, $name, $schema[$name]);
        }
        $created = [];
        foreach ($schema as $name => $definition) {
            if (self::exists($db, $prefix.$name)) continue;
            $db->query(self::ddl($prefix, $name, $definition));
            $created[] = $name;
        }
        self::assertCompatible($db, $prefix);
        return ['applied'=>$created !== [], 'schemaVersion'=>45, 'tablesCreated'=>$created];
    }

    public static function assertCompatible(\mysqli $db, string $prefix): void
    {
        self::validPrefix($prefix);
        foreach (self::schema() as $name => $definition) self::assertTable($db, $prefix, $name, $definition);
    }

    private static function ddl(string $prefix, string $name, array $definition): string
    {
        $parts = [];
        foreach ($definition['columns'] as $column) {
            $nullable = str_ends_with($column, ' NULL');
            $default = str_ends_with($column, ' DEFAULT 0');
            $column = (string)preg_replace('/ (NULL|DEFAULT 0)$/', '', $column);
            $parts[] = $column.($nullable ? ' NULL' : ' NOT NULL').($default ? ' DEFAULT 0' : '');
        }
        foreach ($definition['keys'] as $key => [$nonUnique, $columns]) {
            $quoted = implode('`,`', explode(',', $columns));
            $parts[] = $key === 'PRIMARY'
                ? "PRIMARY KEY (`{$quoted}`)"
                : ($nonUnique === 0 ? "UNIQUE KEY `{$key}` (`{$quoted}`)" : "KEY `{$key}` (`{$quoted}`)");
        }
        foreach ($definition['checks'] as $check) $parts[] = "CHECK ({$check})";
        foreach ($definition['foreign'] ?? [] as $position => $foreign) {
            $local = (array)$foreign[0];
            $remote = (array)$foreign[2];
            $constraint = 'fk_f45_'.substr(hash('sha256', $prefix.$name.'|'.$position), 0, 24);
            $parts[] = "CONSTRAINT `{$constraint}` FOREIGN KEY (`".implode('`,`', $local)."`) REFERENCES `{$prefix}{$foreign[1]}` (`".implode('`,`', $remote)."`) ON UPDATE RESTRICT ON DELETE RESTRICT";
        }
        return "CREATE TABLE `{$prefix}{$name}` (\n  ".implode(",\n  ", $parts)."\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin";
    }

    private static function assertTable(\mysqli $db, string $prefix, string $name, array $definition): void
    {
        $table = $prefix.$name;
        $escaped = $db->real_escape_string($table);
        $properties = $db->query("SELECT ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}'")->fetch_assoc();
        if (!$properties || $properties['ENGINE'] !== 'InnoDB' || $properties['TABLE_COLLATION'] !== 'utf8mb4_bin') throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');

        $rows = $db->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}' ORDER BY ORDINAL_POSITION")->fetch_all(MYSQLI_ASSOC);
        $actual = [];
        foreach ($rows as $row) {
            $default = in_array($row['COLUMN_DEFAULT'], [null, 'NULL'], true) ? null : (string)$row['COLUMN_DEFAULT'];
            $actual[] = [(string)$row['COLUMN_NAME'], (string)$row['COLUMN_TYPE'], (string)$row['IS_NULLABLE'], $default, (string)$row['EXTRA']];
            if ($row['CHARACTER_SET_NAME'] !== null && $row['COLLATION_NAME'] !== 'utf8mb4_bin') throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
        }
        if ($actual !== self::expectedColumns($definition['columns'])) throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');

        $indexes = [];
        $indexRows = $db->query("SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}' ORDER BY BINARY INDEX_NAME,SEQ_IN_INDEX")->fetch_all(MYSQLI_ASSOC);
        foreach ($indexRows as $row) {
            if ($row['SUB_PART'] !== null || $row['INDEX_TYPE'] !== 'BTREE') throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
            $index = (string)$row['INDEX_NAME'];
            $indexes[$index] ??= [(int)$row['NON_UNIQUE'], ''];
            $indexes[$index][1] .= ($indexes[$index][1] === '' ? '' : ',').$row['COLUMN_NAME'];
        }
        ksort($indexes, SORT_STRING);
        $expectedIndexes = $definition['keys'];
        ksort($expectedIndexes, SORT_STRING);
        if ($indexes !== $expectedIndexes) throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');

        $foreignRows = $db->query("SELECT k.CONSTRAINT_NAME,k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.UPDATE_RULE,r.DELETE_RULE,k.ORDINAL_POSITION FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.TABLE_NAME='{$escaped}' ORDER BY BINARY k.CONSTRAINT_NAME,k.ORDINAL_POSITION")->fetch_all(MYSQLI_ASSOC);
        $foreign = array_map(static fn(array $row): array => [(string)$row['COLUMN_NAME'], (string)$row['REFERENCED_TABLE_NAME'], (string)$row['REFERENCED_COLUMN_NAME'], (string)$row['UPDATE_RULE'], (string)$row['DELETE_RULE']], $foreignRows);
        if ($foreign !== self::expectedForeign($prefix, $definition['foreign'] ?? [])) throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');

        $checks = array_map(static fn(array $row): string => self::normalizeCheck((string)$row['CHECK_CLAUSE']), $db->query("SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}'")->fetch_all(MYSQLI_ASSOC));
        sort($checks, SORT_STRING);
        $expectedChecks = array_map(static fn(string $check): string => self::normalizeCheck(self::canonicalExpectedCheck($check)), $definition['checks']);
        sort($expectedChecks, SORT_STRING);
        if ($checks !== $expectedChecks) throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');

        $triggerCount = (int)$db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='{$escaped}'")->fetch_column();
        if ($triggerCount !== 0) throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
    }

    private static function expectedColumns(array $columns): array
    {
        return array_map(static function(string $column): array {
            $nullable = str_ends_with($column, ' NULL');
            $default = str_ends_with($column, ' DEFAULT 0') ? '0' : null;
            $column = (string)preg_replace('/ (NULL|DEFAULT 0)$/', '', $column);
            [$name, $type] = explode(' ', $column, 2);
            return [$name, $type, $nullable ? 'YES' : 'NO', $default, ''];
        }, $columns);
    }

    private static function expectedForeign(string $prefix, array $definitions): array
    {
        $expected = [];
        foreach ($definitions as $foreign) {
            $local = (array)$foreign[0];
            $remote = (array)$foreign[2];
            foreach ($local as $position => $column) $expected[] = [$column, $prefix.$foreign[1], $remote[$position], 'RESTRICT', 'RESTRICT'];
        }
        return $expected;
    }

    private static function normalizeCheck(string $value): string
    {
        $normalized = '';
        $quoted = false;
        $length = strlen($value);
        for ($offset = 0; $offset < $length; $offset++) {
            $character = $value[$offset];
            if ($character === "'") {
                $normalized .= $character;
                if ($quoted && $offset + 1 < $length && $value[$offset + 1] === "'") {
                    $normalized .= "'";
                    $offset++;
                    continue;
                }
                $quoted = !$quoted;
                continue;
            }
            if ($quoted) {
                $normalized .= $character;
                continue;
            }
            if ($character === '`' || ctype_space($character)) continue;
            $normalized .= strtolower($character);
        }
        if ($quoted) throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
        return $normalized;
    }

    private static function canonicalExpectedCheck(string $check): string
    {
        return match ($check) {
            '(lease_owner IS NULL)=(lease_until_utc IS NULL)'
                => 'lease_owner IS NULL=(lease_until_utc IS NULL)',
            "((state IN('reserved','unknown')) AND inflight_key=request_sha256 AND inflight_key IS NOT NULL) OR ((state IN('completed','cancelled')) AND inflight_key IS NULL)"
                => "state IN('reserved','unknown') AND inflight_key=request_sha256 AND inflight_key IS NOT NULL OR state IN('completed','cancelled') AND inflight_key IS NULL",
            default => $check,
        };
    }

    private static function exists(\mysqli $db, string $table): bool
    {
        $statement = $db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $statement->execute([$table]);
        return (int)$statement->get_result()->fetch_column() === 1;
    }

    private static function validPrefix(string $prefix): void
    {
        if (strlen($prefix) > 25 || preg_match('/^[A-Za-z0-9_]*$/D', $prefix) !== 1) throw new \InvalidArgumentException('CONFIGURATION_INVALID');
    }
}
