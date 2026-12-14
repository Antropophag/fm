<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class FactoryNumberSnapshotRefresh
{
    public function __construct(private \mysqli $db,private string $prefix,private mixed $clock)
    {if(strlen($prefix)>25||preg_match('/^[A-Za-z0-9_]*$/D',$prefix)!==1)throw new \InvalidArgumentException();}
    public function currentTargets():array
    {
        $ids=$this->db->query("SELECT id,workdatestart FROM `{$this->prefix}fm_maintable` ORDER BY id")->fetch_all(MYSQLI_NUM);
        $reader=MariaDbEffectiveObjectDetails::create($this->db,$this->prefix,$this->prefix);$out=[];
        foreach($ids as[$raw,$plannedStartDate]){
            $id=(int)$raw;$d=$reader->read($id);
            $out[]=['objectId'=>$id,'address'=>$d['address']['value']??null,'entrance'=>$d['entrance']['value']??null,'registrationNumber'=>$d['regnumber']['value']??null,
                'factoryNumber'=>$d['zavnumber']['value']??null,'capacityKg'=>$d['weight']['value']??null,'speedMps'=>$d['speed']['value']??null,'stopsCount'=>$d['stops']['value']??null,
                'floors'=>$d['floors']['value']??null,'detailsRevision'=>$d['_revision'],'plannedStartDate'=>$plannedStartDate===null?null:(string)$plannedStartDate];
        }return $out;
    }
    public function prepareCurrent(array$input,?array$orders=null,array$legacy=[]):array
    {
        $before=$this->inventoryIds();$current=$this->currentTargets();$readIds=array_map(static fn($row)=>(int)$row['objectId'],$current);$bindings=$this->db->query("SELECT object_id,registration_number,house_fias_id,source_json FROM `{$this->prefix}fm2_address_import_objects` ORDER BY object_id")->fetch_all(MYSQLI_ASSOC);$after=$this->inventoryIds();
        if($before!==$readIds||$before!==$after)throw new \RuntimeException('FACTORY_NUMBER_TARGET_CATALOG_DRIFT');
        $prepared=(new FactoryNumberSnapshotPreparation())->prepare($input,$current,$bindings,$legacy,$orders);$prepared['targets']['complete']=true;$prepared['targets']['inventoryCount']=count($before);$prepared['targets']['inventoryIdSha256']=hash('sha256',MariaDbFactoryNumberReconciliationStore::json($before));return$prepared;
    }
    public function refresh(string $scope,string $run,?array $orders=null,array $legacy=[]):array
    {
        $store=new MariaDbFactoryNumberReconciliationStore($this->db,$this->prefix);$head=$store->head($scope);
        if(!$head||!is_string($head['run_id']))return['status'=>'not_found'];
        $input=$store->loadInput($head['run_id']);
        $input=$this->prepareCurrent($input,$orders,$legacy);
        return ProductionFactoryNumberReconciliationFactory::publisher($this->db,$this->prefix,$this->clock)->publish($scope,$run,(int)$head['revision'],$input);
    }
    private function inventoryIds():array{return array_map(static fn($row)=>(int)$row[0],$this->db->query("SELECT id FROM `{$this->prefix}fm_maintable` ORDER BY id")->fetch_all(MYSQLI_NUM));}
}
