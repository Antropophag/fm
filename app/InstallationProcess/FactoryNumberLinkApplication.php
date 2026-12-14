<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Trusted Jobs composition is the only constructor exposed by ProductionFactoryNumberLinkFactory. */
final readonly class FactoryNumberLinkApplication
{
    public function __construct(private MariaDbFactoryNumberLinkStore $store,private mixed $clock,private string $systemIdentity)
    {
        if($systemIdentity!=='erp-factory-number-link-daily-v1')throw new \InvalidArgumentException('Untrusted factory link authority.');
    }
    public function execute(FactoryNumberLinkCommand $command):array
    {
        $fingerprint=hash('sha256',MariaDbFactoryNumberReconciliationStore::json(['erp.factory_number.link.v1',$this->systemIdentity,$command->requestId,$command->scopeKey,$command->publicationRevision,$command->objectId,$command->expectedDetailsRevision,$command->mode]));
        return $this->store->apply($command,$fingerprint,$this->systemIdentity,($this->clock)());
    }
}
