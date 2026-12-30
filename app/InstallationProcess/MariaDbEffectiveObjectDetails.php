<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final readonly class MariaDbEffectiveObjectDetails
{
    private bool $linkEvents;
    public static function sqlValue(string$field,string$legacyColumn,string$editAlias='e'):string
    {
        if(!in_array($field,['address','entrance','regnumber','zavnumber'],true)||preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?$/D',$legacyColumn)!==1||preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$editAlias)!==1)throw new \InvalidArgumentException();
        return "CASE WHEN JSON_CONTAINS_PATH({$editAlias}.values_json,'one','$.{$field}') THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$editAlias}.values_json,'$.{$field}')),'null') ELSE {$legacyColumn} END";
    }
    public static function create(\mysqli $db,string $prefix,string $legacyPrefix):self{return new self($db,$prefix,$legacyPrefix);}
    public function __construct(private \mysqli $db,private string $prefix,private string $legacyPrefix){foreach([$prefix,$legacyPrefix]as$p)if(strlen($p)>28||preg_match('/^[A-Za-z0-9_]*$/D',$p)!==1)throw new \InvalidArgumentException();$this->linkEvents=$this->table('fm2_factory_number_link_events');}
    /** Raw evidence for the opening check, independent of any legacy address table. */
    public static function readinessEvidence(\mysqli $db, string $prefix, int $objectId): array
    {
        MariaDbSchemaInspector::validateTablePrefix($prefix);
        $query = $db->prepare("SELECT d.schema_version,d.payload_json,d.content_sha256,e.values_json
            FROM (SELECT ? AS object_id) target
            LEFT JOIN `{$prefix}fm2_pilot_object_details` d USING (object_id)
            LEFT JOIN `{$prefix}fm2_object_detail_edits` e USING (object_id)");
        $query->execute([$objectId]);
        return $query->get_result()->fetch_assoc();
    }

    public function read(int$objectId):array
    {
        $s=$this->db->prepare("SELECT ordadr_address,entrance,regnumber,zavnumber FROM `{$this->legacyPrefix}fm_maintable` WHERE id=? LIMIT 2");$s->execute([$objectId]);$legacy=$s->get_result()->fetch_all(MYSQLI_ASSOC);if(count($legacy)!==1)throw new \RuntimeException('Object details unavailable.');
        $s=$this->db->prepare("SELECT payload_json FROM `{$this->prefix}fm2_pilot_object_details` WHERE object_id=? LIMIT 2");$s->execute([$objectId]);$row=$s->get_result()->fetch_assoc();$fields=[];if($row){$payload=json_decode($row['payload_json'],true,flags:JSON_THROW_ON_ERROR);$fields=$payload['fields']??[];}
        $result=[];$map=['address'=>'ordadr_address','entrance'=>'entrance','regnumber'=>'regnumber','zavnumber'=>'zavnumber'];foreach($map as$name=>$column)$result[$name]=['value'=>$legacy[0][$column],'raw'=>$legacy[0][$column],'display'=>$legacy[0][$column],'source'=>'import'];
        $number = ObjectContractNumber::fromSnapshot($payload ?? []);
        $result['contractNumber'] = ['value'=>$number, 'raw'=>$number, 'display'=>$number, 'source'=>'import'];
        foreach(['floors','stops','weight','speed','pittype','pitmaterial','lift_type','paired']as$name){$field=$fields[$name]??[];$result[$name]=['value'=>$field['raw']??$field['display']??null,'raw'=>$field['raw']??null,'display'=>$field['display']??$field['raw']??null,'source'=>'import'];}
        $s=$this->db->prepare("SELECT revision,values_json FROM `{$this->prefix}fm2_object_detail_edits` WHERE object_id=?");$s->execute([$objectId]);$edit=$s->get_result()->fetch_assoc();if($edit){$values=json_decode($edit['values_json'],true,flags:JSON_THROW_ON_ERROR);$factorySource='manual';if(array_key_exists('zavnumber',$values)&&$this->linkEvents){$s=$this->db->prepare("SELECT event_type,new_number FROM `{$this->prefix}fm2_factory_number_link_events` WHERE object_id=? ORDER BY binding_revision DESC LIMIT 1");$s->execute([$objectId]);$link=$s->get_result()->fetch_assoc();if($link&&$link['event_type']==='auto_assign'&&$this->same($link['new_number'],$values['zavnumber']))$factorySource='system';}foreach($values as$name=>$value){$display=in_array($name,['pittype','pitmaterial','lift_type'],true)&&$value!==null?ObjectDetailsReferenceCatalogue::display($name,(string)$value):(is_bool($value)?($value?'Да':'Нет'):$value);$result[$name]=['value'=>$value,'raw'=>$value,'display'=>$display,'source'=>$name==='zavnumber'?$factorySource:'manual'];}}
        $result['_revision']=(int)($edit['revision']??0);return$result;
    }
    private function table(string$name):bool{$s=$this->db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$s->execute([$this->prefix.$name]);return(int)$s->get_result()->fetch_column()===1;}
    private function same(mixed$a,mixed$b):bool{return get_debug_type($a)===get_debug_type($b)?$a===$b:(is_scalar($a)&&is_scalar($b)&&(string)$a===(string)$b);}
}
