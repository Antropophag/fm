<?php
declare(strict_types=1);
namespace FMonitor2\RuntimeRestore;
/** Schema 48 adds only derived columns and their maintenance triggers to the calculation table. */
final class RuntimeRecoverySchemaV48
{
    public const VERSION=48;
    public const DEFERRED=RuntimeRecoverySchemaV47::DEFERRED;
    public static function tables(string $prefix):array{return RuntimeRecoverySchemaV47::tables($prefix);}
    public static function autoIncrement(string $prefix):array{return RuntimeRecoverySchemaV47::autoIncrement($prefix);}
}
