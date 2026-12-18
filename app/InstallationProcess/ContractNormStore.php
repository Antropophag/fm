<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;
interface ContractNormStore { public function __invoke(array $command,string $requestFingerprint):array; }
