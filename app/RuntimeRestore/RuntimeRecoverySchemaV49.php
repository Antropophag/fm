<?php
declare(strict_types=1);
namespace FMonitor2\RuntimeRestore;

use FMonitor2\InstallationProcess\MariaDbOtizHistoryRestore;

final class RuntimeRecoverySchemaV49
{
    public const VERSION = 49;
    public const DEFERRED = RuntimeRecoverySchemaV48::DEFERRED;

    public static function tables(string $prefix): array
    {
        $tables = RuntimeRecoverySchemaV48::tables($prefix);
        $tables[] = $prefix.'fm2_otiz_history_markers';
        sort($tables, SORT_STRING);
        return $tables;
    }

    public static function autoIncrement(string $prefix): array
    {
        return RuntimeRecoverySchemaV48::autoIncrement($prefix);
    }

    public static function restoreStandHistory(string $prefix, string $schema, callable $query): void
    {
        MariaDbOtizHistoryRestore::restoreStandHistory($prefix, $schema, $query);
    }
}
