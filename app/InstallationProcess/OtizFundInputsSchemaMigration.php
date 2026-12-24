<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** v48 display inputs only. Rates, overlays and cents stay in the application. */
final class OtizFundInputsSchemaMigration
{
    private const INPUTS = <<<'SQL'
IF(JSON_VALID(src.payload_json), JSON_OBJECT(
 'stops',JSON_EXTRACT(src.payload_json,'$.fields.stops.raw'),
 'weight',JSON_EXTRACT(src.payload_json,'$.fields.weight.raw'),
 'lift_type',JSON_EXTRACT(src.payload_json,'$.fields.lift_type.display'),
 'pitmaterial',JSON_EXTRACT(src.payload_json,'$.fields.pitmaterial.display')), '{}')
SQL;

    public static function apply(\mysqli $db, string $prefix): bool
    {
        [$source,$table] = self::tables($prefix);
        $db->query("CREATE TABLE IF NOT EXISTS `$table` (
            object_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
            inputs_json LONGTEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $changed = false;
        foreach (self::triggers($table) as $event=>$body) {
            $name = $prefix.'otiz_fund_'.$event;
            if (self::installed($db,$source,$name,$event,$body)) continue;
            if ($db->query("SELECT 1 FROM `$table` LIMIT 1")->num_rows) {
                throw new \RuntimeException('OTIZ_FUND_TRIGGER_MISSING');
            }
            $db->query("CREATE TRIGGER `$name` AFTER $event ON `$source` FOR EACH ROW $body");
            $changed = true;
        }
        // Missing rows only. A concurrent trigger always wins over a backfill.
        $inputs = self::INPUTS;
        $db->query("INSERT INTO `$table` (object_id,inputs_json)
            SELECT src.object_id,$inputs FROM `$source` src
            LEFT JOIN `$table` f ON f.object_id=src.object_id WHERE f.object_id IS NULL
            ON DUPLICATE KEY UPDATE inputs_json=`$table`.inputs_json");
        return $db->affected_rows>0 || $changed;
    }

    public static function assertReadable(\mysqli $db, string $prefix): void
    {
        [$source,$table] = self::tables($prefix);
        $columns = $db->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_KEY FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' ORDER BY ORDINAL_POSITION")->fetch_all();
        if ($columns!==[['object_id','bigint(20) unsigned','NO','PRI'],['inputs_json','longtext','NO','']]
            || !$db->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' AND ENGINE='InnoDB'")->num_rows) {
            throw new \RuntimeException('OTIZ_FUND_SCHEMA_MISMATCH');
        }
        if ($db->query("SELECT 1 FROM `$source` src LEFT JOIN `$table` f ON f.object_id=src.object_id
            WHERE f.object_id IS NULL LIMIT 1")->num_rows) throw new \RuntimeException('OTIZ_FUND_BACKFILL_INCOMPLETE');
    }

    public static function assertTriggers(\mysqli $db, string $prefix): void
    {
        [$source,$table] = self::tables($prefix);
        foreach (self::triggers($table) as $event=>$body) {
            if (!self::installed($db,$source,$prefix.'otiz_fund_'.$event,$event,$body)) {
                throw new \RuntimeException('OTIZ_FUND_TRIGGER_MISSING');
            }
        }
    }

    private static function tables(string $prefix): array
    {
        if (!preg_match('/^[A-Za-z0-9_]{0,25}$/D',$prefix)) throw new \InvalidArgumentException('INVALID_TABLE_PREFIX');
        return [$prefix.'fm2_pilot_object_details',$prefix.'fm2_otiz_fund_inputs'];
    }

    private static function triggers(string $table): array
    {
        $inputs = str_replace('src.', 'NEW.', self::INPUTS);
        $save = "INSERT INTO `$table` (object_id,inputs_json) VALUES (NEW.object_id,$inputs) ON DUPLICATE KEY UPDATE inputs_json=VALUES(inputs_json)";
        $delete = "DELETE FROM `$table` WHERE object_id=OLD.object_id";
        return ['DELETE'=>$delete,'UPDATE'=>"BEGIN IF OLD.object_id<>NEW.object_id THEN $delete; END IF; $save; END",'INSERT'=>$save];
    }

    private static function installed(\mysqli $db,string $source,string $name,string $event,string $body): bool
    {
        $row = $db->query("SELECT EVENT_OBJECT_TABLE,EVENT_MANIPULATION,ACTION_TIMING,ACTION_STATEMENT
            FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME='$name'")->fetch_row();
        if (!$row) return false;
        if ($row!==[$source,$event,'AFTER',$body]) throw new \RuntimeException('OTIZ_FUND_TRIGGER_MISMATCH');
        return true;
    }
}
