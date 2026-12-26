<?php
declare(strict_types=1);
namespace FMonitor2\RuntimeRestore;

final class RuntimeRecoverySchemaV49
{
    public const VERSION = 49;
    public const DEFERRED = RuntimeRecoverySchemaV48::DEFERRED;

    public static function tables(string $prefix): array
    {
        $tables = [
            ...RuntimeRecoverySchemaV48::tables($prefix),
            $prefix.'fm2_osticket_decisions',
            $prefix.'fm2_osticket_numbers',
            $prefix.'fm2_osticket_sync',
            $prefix.'fm2_osticket_versions',
        ];
        sort($tables, SORT_STRING);
        return $tables;
    }

    public static function autoIncrement(string $prefix): array
    {
        $tables = [
            ...RuntimeRecoverySchemaV48::autoIncrement($prefix),
            $prefix.'fm2_osticket_decisions',
            $prefix.'fm2_osticket_versions',
        ];
        sort($tables, SORT_STRING);
        return $tables;
    }
}
