<?php
declare(strict_types=1);
namespace FMonitor2\RuntimeRestore;
final class RuntimeRecoverySchemaV46
{
    public const VERSION=46;
    public const DEFERRED=RuntimeRecoverySchemaV45::DEFERRED;
    public static function tables(string$prefix):array
    {
        $tables=[...RuntimeRecoverySchemaV45::tables(''),'fm2_factory_projection_meta','fm2_factory_projection_rows','fm2_factory_projection_houses','fm2_factory_daily_state','fm2_factory_daily_attempts','fm2_factory_notification_states','fm2_factory_number_link_events','fm2_factory_number_link_receipts','fm2_factory_number_link_reservations'];sort($tables,SORT_STRING);return array_map(static fn($t)=>$prefix.$t,$tables);
    }
    public static function autoIncrement(string$prefix):array
    {
        $tables=[...RuntimeRecoverySchemaV45::autoIncrement(''),'fm2_factory_number_link_events'];sort($tables,SORT_STRING);return array_map(static fn($t)=>$prefix.$t,$tables);
    }
}
