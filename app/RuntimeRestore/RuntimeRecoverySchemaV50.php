<?php
declare(strict_types=1);
namespace FMonitor2\RuntimeRestore;

final class RuntimeRecoverySchemaV50
{
    public const VERSION = 50;
    public const DEFERRED = RuntimeRecoverySchemaV49::DEFERRED;

    public static function tables(string $prefix): array
    {
        $tables = [
            ...RuntimeRecoverySchemaV49::tables($prefix),
            $prefix.'fm2_control_list_events',
        ];
        sort($tables, SORT_STRING);
        return $tables;
    }

    public static function autoIncrement(string $prefix): array
    {
        $tables = [
            ...RuntimeRecoverySchemaV49::autoIncrement($prefix),
            $prefix.'fm2_control_list_events',
        ];
        sort($tables, SORT_STRING);
        return $tables;
    }
}
