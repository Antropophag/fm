<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** MariaDB 11.4 reads the source LOBs even for STORED generated columns.
 * Maintain only display fields in the same row and transaction as their source.
 * INVISIBLE preserves legacy SELECT * and positional inserts on rollback.
 */
final class OtizDisplayProjectionSchemaMigration
{
    private const COLUMNS = ['register_json','release_json','recipients_json'];
    private const DERIVE = <<<'SQL'
SET NEW.register_json = IF(JSON_VALID(NEW.projection_json), JSON_OBJECT(
    'ids', JSON_EXTRACT(NEW.projection_json,'$.objects[*].objectId'),
    'n', JSON_LENGTH(NEW.projection_json,'$.objects'),
    'totalCents', JSON_EXTRACT(NEW.projection_json,'$.totalCents'),
    'blockingReason', JSON_EXTRACT(NEW.projection_json,'$.blockingReason')), 'null'),
    NEW.release_json = IF(JSON_VALID(NEW.input_json), JSON_EXTRACT(NEW.input_json,'$.reserveRelease'), NULL),
    NEW.recipients_json = IF(NEW.register_json <> 'null', JSON_EXTRACT(NEW.projection_json,'$.recipients'), NULL)
SQL;

    public static function apply(\mysqli $db, string $prefix=''): array
    {
        $table = self::table($prefix);
        $columns = self::columns($db, $table);
        $changed = $columns === [];
        if ($changed) {
            $add = array_map(static fn(string $name): string => "ADD COLUMN `$name` LONGTEXT NULL INVISIBLE", self::COLUMNS);
            $db->query("ALTER TABLE `$table` ".implode(',', $add));
        } elseif ($columns !== self::COLUMNS) {
            return ['reason'=>'SCHEMA_MIGRATION_CONFLICT'];
        }
        foreach (['UPDATE','INSERT'] as $event) {
            $name = $prefix.'otiz_display_'.$event;
            $valid = self::trigger($db, $table, $name, $event);
            if ($valid === false) return ['reason'=>'SCHEMA_MIGRATION_CONFLICT'];
            if ($valid === null) {
                // A missing UPDATE trigger on populated projections is drift, not an
                // interrupted initial install. Do not silently bless stale bytes.
                if ($event==='UPDATE' && $db->query("SELECT 1 FROM `$table` WHERE register_json IS NOT NULL LIMIT 1")->num_rows) {
                    return ['reason'=>'SCHEMA_MIGRATION_CONFLICT'];
                }
                $db->query("CREATE TRIGGER `$name` BEFORE $event ON `$table` FOR EACH ROW ".self::DERIVE);
                $changed = true;
            }
        }
        // SQL NULL means not derived yet. Invalid historical JSON becomes JSON null.
        // Re-running after interruption resumes by primary key, never changing source fields.
        $after = '';
        while (true) {
            $ids = $db->query("SELECT id FROM `$table` WHERE register_json IS NULL $after ORDER BY id LIMIT 25")->fetch_all();
            if (!$ids) break;
            $last = $ids[array_key_last($ids)][0];
            $db->query("UPDATE `$table` SET register_json=NULL WHERE register_json IS NULL $after AND id<=$last");
            $after = "AND id>$last";
            $changed = true;
        }
        $changed = OtizFundInputsSchemaMigration::apply($db,$prefix) || $changed;
        self::assertCompatible($db, $prefix);
        return ['applied'=>$changed,'schemaVersion'=>48];
    }

    public static function assertCompatible(\mysqli $db, string $prefix=''): void
    {
        self::assertReadable($db,$prefix);
        $table = self::table($prefix);
        OtizFundInputsSchemaMigration::assertTriggers($db,$prefix);
        if (!self::trigger($db, $table, $prefix.'otiz_display_UPDATE', 'UPDATE')
            || !self::trigger($db, $table, $prefix.'otiz_display_INSERT', 'INSERT')) {
            throw new \RuntimeException('OTIZ_DISPLAY_TRIGGER_MISSING');
        }
    }

    /** The startup principal has DML only; trigger metadata is migration-only. */
    public static function assertReadable(\mysqli $db, string $prefix): void
    {
        $table = self::table($prefix);
        OtizFundInputsSchemaMigration::assertReadable($db,$prefix);
        if (self::columns($db, $table) !== self::COLUMNS
            || $db->query("SELECT 1 FROM `$table` WHERE register_json IS NULL LIMIT 1")->num_rows) {
            throw new \RuntimeException('OTIZ_DISPLAY_PROJECTION_SCHEMA_MISMATCH');
        }
    }

    private static function table(string $prefix): string
    {
        if (!preg_match('/^[A-Za-z0-9_]{0,25}$/D', $prefix)) throw new \InvalidArgumentException('INVALID_TABLE_PREFIX');
        return $prefix.'fm2_otiz_calculation_revisions';
    }

    private static function columns(\mysqli $db, string $table): array
    {
        $rows = $db->query("SELECT COLUMN_NAME,DATA_TYPE,EXTRA,IS_NULLABLE FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table'
            AND COLUMN_NAME IN ('register_json','release_json','recipients_json') ORDER BY ORDINAL_POSITION");
        $columns = [];
        foreach ($rows as $row) {
            $columns[] = $row['DATA_TYPE']==='longtext' && $row['EXTRA']==='INVISIBLE' && $row['IS_NULLABLE']==='YES'
                ? $row['COLUMN_NAME'] : null;
        }
        return $columns;
    }

    private static function trigger(\mysqli $db, string $table, string $name, string $event): ?bool
    {
        $row = $db->query("SELECT EVENT_OBJECT_TABLE,EVENT_MANIPULATION,ACTION_TIMING,ACTION_STATEMENT
            FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME='$name'")->fetch_assoc();
        if (!$row) return null;
        return $row['EVENT_OBJECT_TABLE']===$table && $row['EVENT_MANIPULATION']===$event
            && $row['ACTION_TIMING']==='BEFORE' && $row['ACTION_STATEMENT']===self::DERIVE;
    }
}
