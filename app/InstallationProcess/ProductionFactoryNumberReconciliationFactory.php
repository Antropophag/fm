<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class ProductionFactoryNumberReconciliationFactory
{
    public static function publisher(\mysqli $db, string $prefix, callable $clock): FactoryNumberCandidatePublicationApplication
    {
        $cache=MariaDbFactoryNumberSyntaxCache::create($db,$prefix,$clock);
        return new FactoryNumberCandidatePublicationApplication(MariaDbFactoryNumberReconciliationStore::create($db, $prefix), new FactoryNumberMatchApplication(), $clock,$cache->load(...),$cache->append(...));
    }

    public static function corrections(\mysqli $db, string $prefix, callable $clock): FactoryNumberAddressCorrectionApplication
    {
        return new FactoryNumberAddressCorrectionApplication(MariaDbFactoryNumberReconciliationStore::create($db, $prefix), new FactoryNumberMatchApplication(), $clock);
    }
}
