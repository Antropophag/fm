<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class ProductionFactoryNumberLinkFactory
{
    public static function forDailyJob(\mysqli $db,string $prefix,callable $clock):FactoryNumberLinkApplication
    {
        FactoryNumberLinkSchemaMigration::assertCompatible($db,$prefix);
        return new FactoryNumberLinkApplication(MariaDbFactoryNumberLinkStore::create($db,$prefix),$clock,'erp-factory-number-link-daily-v1');
    }
}
