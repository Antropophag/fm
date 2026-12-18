<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class MariaDbEquipmentFactsRead
{
    public function __construct(private \mysqli$db,private string$p){MariaDbSchemaInspector::validateTablePrefix($p);}
    public function forObject(int$id):array
    {
        $meta=$this->db->query("SELECT * FROM `{$this->p}fm2_equipment_fact_sync_metadata` WHERE singleton_id=1")->fetch_assoc();if($this->lineageSchema()){$effective=MariaDbEffectiveObjectDetails::sqlValue('zavnumber','m.zavnumber');$s=$this->db->prepare("SELECT f.* FROM `{$this->p}fm2_equipment_fact_current` f JOIN `{$this->p}fm_maintable` m ON m.id=f.object_id LEFT JOIN `{$this->p}fm2_object_detail_edits` e ON e.object_id=f.object_id LEFT JOIN (SELECT object_id,MAX(binding_revision) binding_revision FROM `{$this->p}fm2_factory_number_link_events` GROUP BY object_id) l ON l.object_id=f.object_id WHERE f.object_id=? AND ((l.binding_revision IS NULL AND f.binding_revision IS NULL AND f.binding_number_sha256 IS NULL) OR (f.binding_revision=COALESCE(l.binding_revision,0) AND f.binding_number_sha256=SHA2($effective,256)))");}else$s=$this->db->prepare("SELECT * FROM `{$this->p}fm2_equipment_fact_current` WHERE object_id=?");$s->bind_param('i',$id);$s->execute();$row=$s->get_result()->fetch_assoc();
        $success=$meta['last_successful_observed_at']??null;$failure=$meta['latest_failure_observed_at']??null;$status=$row===null?($success===null&&$failure!==null?'failed_before_success':'never_synced'):($failure!==null&&$failure>$success?'failed_after_success':'fresh');
        return['readinessDate'=>$row['readiness_date']??null,'firstShipmentDate'=>$row['first_shipment_date']??null,'fullShipmentDate'=>$row['full_shipment_date']??null,'source'=>'1c_erp','status'=>$status,'sourceOrderHmac'=>$row['source_order_hmac']??null,'lastSuccessfulRunId'=>$row['last_successful_run_id']??null,'lastSuccessfulSyncAt'=>$row===null?null:$this->utc($row['last_successful_observed_at']),'latestFailureReason'=>$meta['latest_failure_reason']??null,'latestFailureAt'=>$this->utc($failure)];
    }
    public function historyForObjectIds(array$ids):array
    {
        if($ids===[])return[];$ids=array_values(array_unique(array_map('intval',$ids)));$marks=implode(',',array_fill(0,count($ids),'?'));$lineage=$this->lineageSchema();$select=$lineage?'object_id,binding_revision,binding_number_sha256,fact_type':'object_id,NULL binding_revision,NULL binding_number_sha256,fact_type';$s=$this->db->prepare("SELECT $select,old_value,new_value,source,source_order_hmac,run_id,observed_at FROM `{$this->p}fm2_equipment_fact_history` WHERE object_id IN($marks) ORDER BY id");$types=str_repeat('i',count($ids));$s->bind_param($types,...$ids);$s->execute();return array_map(fn($r)=>['objectId'=>(int)$r['object_id'],'bindingRevision'=>$r['binding_revision']===null?null:(int)$r['binding_revision'],'bindingNumberSha256'=>$r['binding_number_sha256'],'factType'=>$r['fact_type'],'oldValue'=>$r['old_value'],'newValue'=>$r['new_value'],'source'=>$r['source'],'sourceOrderHmac'=>$r['source_order_hmac'],'runId'=>$r['run_id'],'observedAtUtc'=>$this->utc($r['observed_at'])],$s->get_result()->fetch_all(MYSQLI_ASSOC));
    }
    public function diagnosticsForRun(string$run):array{$s=$this->db->prepare("SELECT source_order_hmac,reason FROM `{$this->p}fm2_equipment_fact_diagnostics` WHERE run_id=? ORDER BY id");$s->bind_param('s',$run);$s->execute();return array_map(static fn($r)=>['sourceOrderHmac'=>$r['source_order_hmac'],'reason'=>$r['reason']],$s->get_result()->fetch_all(MYSQLI_ASSOC));}
    private function utc(?string$v):?string{return$v===null?null:str_replace(' ','T',$v).'Z';}
    private function lineageSchema():bool{$table=$this->p.'fm2_factory_number_link_reservations';$s=$this->db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$s->execute([$table]);return(int)$s->get_result()->fetch_column()===1;}
}
