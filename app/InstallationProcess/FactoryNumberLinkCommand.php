<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final readonly class FactoryNumberLinkCommand
{
    public function __construct(public string $requestId,public string $scopeKey,public int $publicationRevision,public int $objectId,public int $expectedDetailsRevision,public string $mode='auto_fill_empty')
    {
        if(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',$requestId)!==1||preg_match('/^[0-9a-f]{64}$/D',$scopeKey)!==1||$publicationRevision<1||$objectId<1||$expectedDetailsRevision<0||!in_array($mode,['shadow','auto_fill_empty'],true))throw new \InvalidArgumentException('Invalid factory number link command.');
    }
}
