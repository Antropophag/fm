<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;
/** Compatibility composition alias for consumers; creation remains in the MariaDB adapter factory. */
final class ContractNormPersistenceFactory
{
 public static function reader(\mysqli|\PDO$db,string$p=''):MariaDbContractNormReader{$factory=__NAMESPACE__.'\\MariaDbContractNormFactory';return $factory::reader($db,$p);}
}
