<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final readonly class MariaDbFactoryNumberTargets
{
    public static function create(\mysqli $db,string $prefix):self{return new self($db,$prefix);}
    public function __construct(private \mysqli $db,private string $prefix)
    {MariaDbSchemaInspector::validateTablePrefix($prefix);}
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
    public function inventoryIds():array{return array_map(static fn($row)=>(int)$row[0],$this->db->query("SELECT id FROM `{$this->prefix}fm_maintable` ORDER BY id")->fetch_all(MYSQLI_NUM));}
    public function bindings():array
    {return $this->db->query("SELECT object_id,registration_number,house_fias_id,source_json FROM `{$this->prefix}fm2_address_import_objects` ORDER BY object_id")->fetch_all(MYSQLI_ASSOC);}
}
