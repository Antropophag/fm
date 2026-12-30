<?php
declare(strict_types=1);
namespace FMonitor2\RuntimeRestore;

final class RuntimeRecoverySchemaV52
{
    public const VERSION = 52;
    public const DEFERRED = RuntimeRecoverySchemaV51::DEFERRED;

    public static function tables(string $prefix): array
    {
        $tables = [
            ...RuntimeRecoverySchemaV51::tables($prefix),
            $prefix.'fm2_rskr_binding_events',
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
            ...RuntimeRecoverySchemaV51::autoIncrement($prefix),
            $prefix.'fm2_rskr_binding_events',
        ];
        sort($tables, SORT_STRING);
        return $tables;
    }
}
