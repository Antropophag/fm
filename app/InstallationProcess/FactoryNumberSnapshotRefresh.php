<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class FactoryNumberSnapshotRefresh
{
    public function __construct(private \mysqli $db,private string $prefix,private mixed $clock)
    {if(strlen($prefix)>25||preg_match('/^[A-Za-z0-9_]*$/D',$prefix)!==1)throw new \InvalidArgumentException();}
    public function currentTargets():array
    {return MariaDbFactoryNumberTargets::create($this->db,$this->prefix)->currentTargets();}
    public function prepareCurrent(array$input,?array$orders=null,array$legacy=[]):array
    {
        $before=MariaDbFactoryNumberTargets::create($this->db,$this->prefix)->inventoryIds();$current=$this->currentTargets();$readIds=array_map(static fn($row)=>(int)$row['objectId'],$current);$bindings=MariaDbFactoryNumberTargets::create($this->db,$this->prefix)->bindings();$after=MariaDbFactoryNumberTargets::create($this->db,$this->prefix)->inventoryIds();
        if($before!==$readIds||$before!==$after)throw new \RuntimeException('FACTORY_NUMBER_TARGET_CATALOG_DRIFT');
        $prepared=(new FactoryNumberSnapshotPreparation())->prepare($input,$current,$bindings,$legacy,$orders);$prepared['targets']['complete']=true;$prepared['targets']['inventoryCount']=count($before);$prepared['targets']['inventoryIdSha256']=hash('sha256',MariaDbFactoryNumberReconciliationStore::json($before));return$prepared;
    }
    public function refresh(string $scope,string $run,?array $orders=null,array $legacy=[]):array
    {
        $store=MariaDbFactoryNumberReconciliationStore::create($this->db,$this->prefix);$head=$store->head($scope);
        if(!$head||!is_string($head['run_id']))return['status'=>'not_found'];
        $input=$store->loadInput($head['run_id']);
        $input=$this->prepareCurrent($input,$orders,$legacy);
        return ProductionFactoryNumberReconciliationFactory::publisher($this->db,$this->prefix,$this->clock)->publish($scope,$run,(int)$head['revision'],$input);
    }
}
