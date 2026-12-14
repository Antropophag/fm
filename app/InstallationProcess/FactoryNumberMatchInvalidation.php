<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Stable application entry point; persistence remains in its named adapter. */
final class FactoryNumberMatchInvalidation
{
    public static function afterObjectChange(\mysqli $db,string $prefix):void
    {MariaDbFactoryNumberMatchInvalidation::afterObjectChange($db,$prefix);}
}
