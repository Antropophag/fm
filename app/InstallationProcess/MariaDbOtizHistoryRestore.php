<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class MariaDbOtizHistoryRestore
{
    private const HISTORY_MARKERS = 'fm2_otiz_history_markers';

    /** The stand imports full DDL (including DEFINER), not the canonical data-only bundle.
     * @param callable(string):string $query MariaDB batch output without column headings
     */
    public static function restoreStandHistory(string $prefix, string $schema, callable $query): void
    {
        $table = $prefix.self::HISTORY_MARKERS;
        // Do not mistake a different prefix or engine for a verified pre-v49 inventory.
        $markers = [];
        foreach (explode("\n", $schema) as $row) {
            if (str_ends_with(explode('|', $row, 2)[0], self::HISTORY_MARKERS)) $markers[] = $row;
        }
        if (!$markers) return;
        if ($markers !== ["$table|InnoDB|0"]) throw new \RuntimeException('OTIZ_HISTORY_SCHEMA_MISMATCH');

        $definitions = [];
        foreach (OtizHistorySchemaMigration::triggers($prefix) as $name => [$source, $event, $body]) {
            $digest = hash('sha256', $body);
            $definitions[] = "(BINARY t.TRIGGER_NAME='$name' AND BINARY t.EVENT_OBJECT_TABLE='$source'
                AND t.EVENT_MANIPULATION='$event' AND SHA2(t.ACTION_STATEMENT,256)='$digest')";
        }
        // A dump may name a valid account with rights on the source database only.
        // Require grants on the restored tables, not identity with the importing user.
        $matches = $query("WITH grants_on_target AS (
                SELECT GRANTEE, PRIVILEGE_TYPE, NULL AS table_name FROM information_schema.USER_PRIVILEGES
                UNION ALL SELECT GRANTEE, PRIVILEGE_TYPE, NULL FROM information_schema.SCHEMA_PRIVILEGES
                    WHERE BINARY DATABASE() LIKE TABLE_SCHEMA
                UNION ALL SELECT GRANTEE, PRIVILEGE_TYPE, TABLE_NAME FROM information_schema.TABLE_PRIVILEGES
                    WHERE BINARY TABLE_SCHEMA=DATABASE()
            ), required_grants AS (
                SELECT 'TRIGGER' AS privilege_type, NULL AS table_name
                UNION ALL SELECT 'SELECT', NULL
                UNION ALL SELECT 'SELECT', '{$prefix}fm2_checklist_operations'
                UNION ALL SELECT 'SELECT', '$table'
                UNION ALL SELECT 'INSERT', '$table'
                UNION ALL SELECT 'UPDATE', '$table'
            )
            SELECT COUNT(*) FROM information_schema.TRIGGERS t
            JOIN mysql.user u ON BINARY CONCAT(u.User,'@',u.Host)=t.DEFINER
            WHERE t.TRIGGER_SCHEMA=DATABASE() AND t.ACTION_TIMING='AFTER'
            AND NOT EXISTS (SELECT 1 FROM required_grants r WHERE NOT EXISTS (
                SELECT 1 FROM grants_on_target g WHERE BINARY g.GRANTEE=CONCAT(QUOTE(u.User),'@',QUOTE(u.Host))
                AND g.PRIVILEGE_TYPE=r.privilege_type
                AND (g.table_name IS NULL OR BINARY g.table_name=COALESCE(r.table_name,t.EVENT_OBJECT_TABLE))
            )) AND (".implode(' OR ', $definitions).')');
        if ($matches !== (string)count($definitions)) throw new \RuntimeException('OTIZ_HISTORY_TRIGGER_MISMATCH');
        if ($query("SELECT 1 FROM `{$prefix}fm2_checklist_operations` o LEFT JOIN `$table` m
            ON m.case_id=o.installation_case_id WHERE m.case_id IS NULL LIMIT 1") !== '') {
            throw new \RuntimeException('OTIZ_HISTORY_BACKFILL_INCOMPLETE');
        }
        if ($query("UPDATE `$table` SET generation=RANDOM_BYTES(16) WHERE case_id=0; SELECT ROW_COUNT()") !== '1') {
            throw new \RuntimeException('OTIZ_HISTORY_EPOCH_MISSING');
        }
    }
}
