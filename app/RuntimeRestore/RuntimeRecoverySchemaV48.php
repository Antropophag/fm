<?php
declare(strict_types=1);
namespace FMonitor2\RuntimeRestore;
/** Schema 48 includes derived calculation fields and compact fund inputs. */
final class RuntimeRecoverySchemaV48
{
    public const VERSION=48;
    public const DEFERRED=RuntimeRecoverySchemaV47::DEFERRED;
    public static function tables(string $prefix):array
    {
        $tables=RuntimeRecoverySchemaV47::tables($prefix);
        $tables[]=$prefix.'fm2_otiz_fund_inputs';
        sort($tables,SORT_STRING);
        return $tables;
    }
    public static function autoIncrement(string $prefix):array{return RuntimeRecoverySchemaV47::autoIncrement($prefix);}
}
