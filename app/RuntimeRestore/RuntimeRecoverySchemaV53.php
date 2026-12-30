<?php
declare(strict_types=1);
namespace FMonitor2\RuntimeRestore;

final class RuntimeRecoverySchemaV53
{
    public const VERSION = 53;
    public const DEFERRED = RuntimeRecoverySchemaV52::DEFERRED;

    public static function tables(string $prefix): array
    {
        $tables = [
            ...RuntimeRecoverySchemaV52::tables($prefix),
            $prefix.'fm2_pilot_role_definition_events',
        ];
        sort($tables, SORT_STRING);
        return $tables;
    }

    public static function tablesWithHistoryVersions(string $prefix): array
    {
        $tables = [...self::tables($prefix), $prefix.'fm2_checklist_generation'];
        sort($tables, SORT_STRING);
        return $tables;
    }

    public static function autoIncrement(string $prefix): array
    {
        $tables = [
            ...RuntimeRecoverySchemaV52::autoIncrement($prefix),
            $prefix.'fm2_pilot_role_definition_events',
        ];
        sort($tables, SORT_STRING);
        return $tables;
    }
}
