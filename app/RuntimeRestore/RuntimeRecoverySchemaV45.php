<?php
declare(strict_types=1);
namespace FMonitor2\RuntimeRestore;

final class RuntimeRecoverySchemaV45
{
    public const VERSION = 45;
    public const DEFERRED = RuntimeRecoverySchemaV44::DEFERRED;
    private const TABLES = [
        'fm2_factory_match_runs',
        'fm2_factory_match_chunks',
        'fm2_factory_match_heads',
        'fm2_factory_address_events',
        'fm2_factory_address_current',
        'fm2_factory_match_receipts',
        'fm2_factory_match_rematch',
        'fm2_factory_house_cache',
        'fm2_factory_paid_batches',
        'fm2_factory_paid_attempts',
    ];

    public static function tables(string $prefix): array
    {
        $tables = [...RuntimeRecoverySchemaV44::tables(''), ...self::TABLES];
        sort($tables, SORT_STRING);
        return array_map(static fn(string $table): string => $prefix.$table, $tables);
    }

    public static function autoIncrement(string $prefix): array
    {
        return RuntimeRecoverySchemaV44::autoIncrement($prefix);
    }
}
