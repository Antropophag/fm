<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class ProductionFactoryNumberReconciliationFactory
{
    public static function publisher(\mysqli $db, string $prefix, callable $clock): FactoryNumberCandidatePublicationApplication
    {
        $cache=new MariaDbFactoryNumberSyntaxCache($db,$prefix,$clock);
        return new FactoryNumberCandidatePublicationApplication(new MariaDbFactoryNumberReconciliationStore($db, $prefix), new FactoryNumberMatchApplication(), $clock,$cache->load(...),$cache->append(...));
    }

    public static function corrections(\mysqli $db, string $prefix, callable $clock): FactoryNumberAddressCorrectionApplication
    {
        return new FactoryNumberAddressCorrectionApplication(new MariaDbFactoryNumberReconciliationStore($db, $prefix), new FactoryNumberMatchApplication(), $clock);
    }
}
