<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;
final class ContractNormApplication
{
 private ContractNormStore $store;
 public function __construct(\mysqli|ContractNormStore $persistence,string $prefix='',?\Closure $clock=null){$this->store=$persistence instanceof ContractNormStore?$persistence:MariaDbContractNormFactory::store($persistence,$prefix,$clock);}
 public function record(array $command):array{$normalized=ContractNormCommand::normalize($command);return $normalized===null?['status'=>'rejected','reasonCode'=>'invalid_command']:($this->store)($normalized,ContractNormCommand::fingerprint($normalized));}
}
