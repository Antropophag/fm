<?php
declare(strict_types=1);
namespace FMonitor2\RuntimeRestore;

final class RuntimeRecoverySchemaV51
{
    public const VERSION = 51;
    public const DEFERRED = RuntimeRecoverySchemaV50::DEFERRED;

    public static function tables(string $prefix): array
    {
        $tables = [
            ...RuntimeRecoverySchemaV50::tables($prefix),
            $prefix.'fm2_rskr_batches',
            $prefix.'fm2_rskr_observations',
        ];
        sort($tables, SORT_STRING);
        return $tables;
    }

    public static function autoIncrement(string $prefix): array
    {
        $tables = [
            ...RuntimeRecoverySchemaV50::autoIncrement($prefix),
            $prefix.'fm2_rskr_batches',
        ];
        sort($tables, SORT_STRING);
        return $tables;
    }
}
