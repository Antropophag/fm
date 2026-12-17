<?php
declare(strict_types=1);
namespace FMonitor2\RuntimeRestore;
/** Schema47 changes selection checks without adding or removing stored tables. */
final class RuntimeRecoverySchemaV47
{
    public const VERSION=47;
    public const DEFERRED=RuntimeRecoverySchemaV46::DEFERRED;
    public static function tables(string $prefix):array{return RuntimeRecoverySchemaV46::tables($prefix);}
    public static function autoIncrement(string $prefix):array{return RuntimeRecoverySchemaV46::autoIncrement($prefix);}
}
