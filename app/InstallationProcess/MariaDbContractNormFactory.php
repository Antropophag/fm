<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;
final class MariaDbContractNormFactory
{
 public static function store(\mysqli$db,string$p='',?\Closure$c=null):ContractNormStore{$class=__NAMESPACE__.'\\MariaDbContractNormStore';return new $class($db,$p,$c);}
 public static function reader(\mysqli|\PDO$db,string$p=''):MariaDbContractNormReader{$class=__NAMESPACE__.'\\MariaDbContractNormReader';return new $class($db,$p);}
}
