<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class MariaDbFactoryNumberLinkStore
{
    public static function create(\mysqli $db, string $prefix):self{return new self($db,$prefix);}
    public function __construct(private \mysqli $db,private string $p){MariaDbSchemaInspector::validateTablePrefix($p);}

    public function apply(FactoryNumberLinkCommand $c,string $requestFingerprint,string $systemIdentity,string $now):array
    {
        try{
            $this->db->begin_transaction();
            $prior=$this->one("SELECT request_fingerprint,outcome_json FROM `{$this->p}fm2_factory_number_link_receipts` WHERE request_id=? FOR UPDATE",[$c->requestId]);
            if($prior!==null){$this->db->rollback();if(!hash_equals($prior['request_fingerprint'],$requestFingerprint))return['status'=>'conflict','reasonCode'=>'request_id_conflict'];$out=json_decode($prior['outcome_json'],true,32,JSON_THROW_ON_ERROR);$out['status']='replayed';return$out;}
            $case=$this->one("SELECT id,actual_start_date FROM `{$this->p}fm2_installation_cases` WHERE legacy_installation_object_id=? FOR UPDATE",[$c->objectId]);
            if($case===null){$this->db->rollback();return['status'=>'rejected','reasonCode'=>'object_not_found'];}
            // A present explicit null is a durable operator veto. A conservative read before
            // publication locks lets the worker report the hold even though that edit has
            // intentionally invalidated the old publication; no mutation follows this branch.
            $hold=$this->one("SELECT object_id FROM `{$this->p}fm2_object_detail_edits` WHERE object_id=? AND JSON_CONTAINS_PATH(values_json,'one','$.zavnumber') AND JSON_TYPE(JSON_EXTRACT(values_json,'$.zavnumber'))='NULL'",[$c->objectId]);
            if($hold!==null)return$this->rollback(['status'=>'skipped','reasonCode'=>'manual_hold']);
            $head=$this->one("SELECT revision,run_id FROM `{$this->p}fm2_factory_match_heads` WHERE scope_key=? FOR UPDATE",[$c->scopeKey]);
            if($head===null||(int)$head['revision']!==$c->publicationRevision){$this->db->rollback();return['status'=>'conflict','reasonCode'=>'input_changed'];}
            $run=$this->one("SELECT manifest_json FROM `{$this->p}fm2_factory_match_runs` WHERE run_id=?",[$head['run_id']]);$manifest=$run===null?[]:json_decode($run['manifest_json'],true,64,JSON_THROW_ON_ERROR);$envelope=$manifest['envelope']??[];
            if(!$this->freshQualifiedEnvelope($envelope,$now,($manifest['previewSourceStatus']??null)==='ready'))return$this->rollback(['status'=>'skipped','reasonCode'=>'candidate_not_ready']);
            [$target,$result]=$this->publicationRows($head['run_id'],$c->objectId);
            if ($target !== null && !ObjectDetailsFieldRegistry::validStops($target['stopsCount'] ?? null)) {
                return $this->rollback(['status'=>'skipped', 'reasonCode'=>'stops_required']);
            }
            if($target===null||$result===null||($result['status']??null)!=='qualified_unique'||!is_string($result['qualifiedUnitId']??null)){return $this->rollback(['status'=>'skipped','reasonCode'=>'candidate_not_ready']);}
            $candidate=null;foreach($result['candidates']??[]as$row)if(($row['unitId']??null)===$result['qualifiedUnitId']){$candidate=$row;break;}
            if(!is_array($candidate)||!is_string($candidate['factoryNumber']??null)||preg_match('/^[0-9]+\.[0-9]{2}$/D',$candidate['factoryNumber'])!==1)return$this->rollback(['status'=>'skipped','reasonCode'=>'candidate_not_ready']);
            $plan = $this->one("SELECT workdatestart FROM `{$this->p}fm_maintable` WHERE id=? FOR UPDATE", [$c->objectId]);
            if ($plan === null || YiiObjectCardValues::date($case['actual_start_date']) !== ($target['actualStartDate'] ?? null)
                || YiiObjectCardValues::date($plan['workdatestart']) !== ($target['plannedStartDate'] ?? null)) {
                return $this->rollback(['status'=>'conflict','reasonCode'=>'input_changed']);
            }
            $number=$candidate['factoryNumber'];$unit=$result['qualifiedUnitId'];$inputFingerprint=hash('sha256',MariaDbFactoryNumberReconciliationStore::json($target));
            {$keys=[$number,'1c_erp\0'.$unit];sort($keys,SORT_STRING);foreach($keys as$key)$this->one("SELECT object_id FROM `{$this->p}fm2_factory_number_link_reservations` WHERE factory_number=? OR CONCAT(source_system,CHAR(0),qualified_unit_id)=? FOR UPDATE",[$key,$key]);$conflict=$this->one("SELECT object_id FROM `{$this->p}fm2_factory_number_link_reservations` WHERE (BINARY factory_number=BINARY ? OR (BINARY source_system='1c_erp' AND BINARY qualified_unit_id=BINARY ?)) AND object_id<>? LIMIT 1",[$number,$unit,$c->objectId]);if($conflict!==null)return$this->rollback(['status'=>'conflict','reasonCode'=>'number_in_use']);}
            $edit=$this->one("SELECT revision,values_json FROM `{$this->p}fm2_object_detail_edits` WHERE object_id=? FOR UPDATE",[$c->objectId]);$revision=(int)($edit['revision']??0);
            $values=$edit===null?[]:json_decode($edit['values_json'],true,64,JSON_THROW_ON_ERROR);
            if(array_key_exists('zavnumber',$values)&&$values['zavnumber']===null)return$this->rollback(['status'=>'skipped','reasonCode'=>'manual_hold']);
            if($revision!==$c->expectedDetailsRevision||(int)($target['detailsRevision']??-1)!==$c->expectedDetailsRevision)return$this->rollback(['status'=>'conflict','reasonCode'=>'input_changed','revision'=>$revision]);
            $details=MariaDbEffectiveObjectDetails::create($this->db,$this->p,$this->p)->read($c->objectId);$effective=['address'=>$details['address']['value']??null,'registrationNumber'=>$details['regnumber']['value']??null,'entrance'=>$details['entrance']['value']??null,'factoryNumber'=>$details['zavnumber']['value']??null,'capacityKg'=>$details['weight']['value']??null,'speedMps'=>$details['speed']['value']??null,'stopsCount'=>$details['stops']['value']??null];
            if (!ObjectDetailsFieldRegistry::validStops($effective['stopsCount'])) {
                return $this->rollback(['status'=>'skipped', 'reasonCode'=>'stops_required']);
            }
            if(!$this->sameTarget($target,$effective))return$this->rollback(['status'=>'conflict','reasonCode'=>'input_changed']);
            if(!FactoryNumberTargetValue::isMissing($effective['factoryNumber']))return$this->rollback(['status'=>'skipped','reasonCode'=>'already_linked']);
            $duplicate=$this->one("SELECT m.id object_id FROM `{$this->p}fm_maintable` m LEFT JOIN `{$this->p}fm2_object_detail_edits` e ON e.object_id=m.id WHERE m.id<>? AND BINARY (CASE WHEN JSON_CONTAINS_PATH(e.values_json,'one','$.zavnumber') THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(e.values_json,'$.zavnumber')),'null') ELSE m.zavnumber END)=BINARY ? ORDER BY m.id LIMIT 1 FOR UPDATE",[$c->objectId,$number]);
            if($duplicate!==null)return$this->rollback(['status'=>'conflict','reasonCode'=>'number_in_use']);
            if($c->mode==='shadow')return$this->rollback(['status'=>'would_assign','objectId'=>$c->objectId,'factoryNumber'=>$number,'qualifiedUnitId'=>$unit]);
            $next=$revision+1;$mysql=self::sqlTime($now);$values['zavnumber']=$number;$json=MariaDbFactoryNumberReconciliationStore::json($values);
            if($edit===null){$s=$this->db->prepare("INSERT INTO `{$this->p}fm2_object_detail_edits`(object_id,revision,values_json,updated_at_utc,updated_by_user_id,updated_by_actor_kind,updated_by_system_identity)VALUES(?,?,?,?,NULL,'system',?)");$s->execute([$c->objectId,$next,$json,$mysql,$systemIdentity]);}
            else{$s=$this->db->prepare("UPDATE `{$this->p}fm2_object_detail_edits` SET revision=?,values_json=?,updated_at_utc=?,updated_by_user_id=NULL,updated_by_actor_kind='system',updated_by_system_identity=? WHERE object_id=? AND revision=?");$s->execute([$next,$json,$mysql,$systemIdentity,$c->objectId,$revision]);if($s->affected_rows!==1)throw new \RuntimeException('Concurrent detail update.');}
            $changes=MariaDbFactoryNumberReconciliationStore::json([['field'=>'zavnumber','label'=>'Заводской номер','old'=>['value'=>$effective['factoryNumber'],'raw'=>$effective['factoryNumber'],'display'=>$effective['factoryNumber'],'unit'=>null,'referenceLabel'=>null],'new'=>['value'=>$number,'raw'=>$number,'display'=>$number,'unit'=>null,'referenceLabel'=>null]]]);
            $s=$this->db->prepare("INSERT INTO `{$this->p}fm2_object_detail_edit_events`(installation_case_id,object_id,revision,event_type,changes_json,actor_user_id,actor_kind,actor_system_identity,actor_display_snapshot,occurred_at_utc,request_id)VALUES(?,?,?,'object_details_changed',?,NULL,'system',?,'Система: ежедневное сличение ERP',?,?)");$s->execute([(int)$case['id'],$c->objectId,$next,$changes,$systemIdentity,$mysql,$c->requestId]);
            $evidence=['scopeKey'=>$c->scopeKey,'publicationRevision'=>$c->publicationRevision,'publicationRunId'=>$head['run_id'],'qualifiedUnitId'=>$unit,'candidate'=>$candidate,'inputFingerprint'=>$inputFingerprint];$evidenceJson=MariaDbFactoryNumberReconciliationStore::json($evidence);
            $s=$this->db->prepare("INSERT INTO `{$this->p}fm2_factory_number_link_events`(installation_case_id,object_id,binding_revision,event_type,old_number,new_number,actor_kind,actor_user_id,actor_system_identity,scope_key,publication_revision,publication_run_id,qualified_unit_id,input_fingerprint,evidence_json,occurred_at_utc,request_id)VALUES(?,?,?,'auto_assign',?,?,'system',NULL,?,?,?,?,?,?,?,?,?)");$s->execute([(int)$case['id'],$c->objectId,$next,$effective['factoryNumber'],$number,$systemIdentity,$c->scopeKey,$c->publicationRevision,$head['run_id'],$unit,$inputFingerprint,$evidenceJson,$mysql,$c->requestId]);$eventId=(int)$this->db->insert_id;
            $s=$this->db->prepare("INSERT INTO `{$this->p}fm2_factory_number_link_reservations`(object_id,installation_case_id,binding_revision,factory_number,source_system,qualified_unit_id,scope_key,publication_revision,publication_run_id,input_fingerprint,event_id,created_at_utc)VALUES(?,?,?,?,'1c_erp',?,?,?,?,?,?,?)");$s->execute([$c->objectId,(int)$case['id'],$next,$number,$unit,$c->scopeKey,$c->publicationRevision,$head['run_id'],$inputFingerprint,$eventId,$mysql]);
            $out=['status'=>'applied','objectId'=>$c->objectId,'revision'=>$next,'eventId'=>$eventId,'factoryNumber'=>$number,'qualifiedUnitId'=>$unit];$outJson=MariaDbFactoryNumberReconciliationStore::json($out);
            $s=$this->db->prepare("INSERT INTO `{$this->p}fm2_factory_number_link_receipts`(request_id,request_fingerprint,object_id,outcome_json,outcome_sha256,created_at_utc)VALUES(?,?,?,?,?,?)");$s->execute([$c->requestId,$requestFingerprint,$c->objectId,$outJson,hash('sha256',$outJson),$mysql]);
            // This transition is the expected output of the immutable publication. It changes
            // neither another object's FM fingerprint nor candidate evidence, so invalidating
            // every scope here would make a bounded batch consume only one row per rematch.
            $this->db->commit();return$out;
        }catch(\mysqli_sql_exception $e){try{$this->db->rollback();}catch(\Throwable){}if((int)$e->getCode()===1062)return['status'=>'conflict','reasonCode'=>'number_in_use'];return['status'=>'failed','reasonCode'=>'persistence_unavailable'];}
        catch(\Throwable){try{$this->db->rollback();}catch(\Throwable){}return['status'=>'failed','reasonCode'=>'persistence_unavailable'];}
    }
    private function publicationRows(string$run,int$object):array
    {
        // The per-run projection is published in the same transaction as the immutable
        // source and result chunks. Its primary key avoids rescanning every chunk per lift.
        $row=$this->one("SELECT row_json FROM `{$this->p}fm2_factory_projection_rows` WHERE run_id=? AND view_kind='objects' AND row_key=?",[$run,(string)$object]);
        if($row===null)return[null,null];$result=json_decode($row['row_json'],true,512,JSON_THROW_ON_ERROR);
        if((int)($result['objectId']??0)!==$object||!is_array($result['fm']??null))return[null,null];
        return[$result['fm'],$result];
    }
    private function sameTarget(array $target, array $effective): bool
    {
        foreach (['readableAddress'=>'address','registrationNumber'=>'registrationNumber','entrance'=>'entrance','capacityKg'=>'capacityKg'] as $left=>$right) {
            if ((string)($target[$left] ?? '') !== (string)($effective[$right] ?? '')) return false;
        }
        return (int)$target['stopsCount'] === (int)$effective['stopsCount']
            && $this->speed($target['speedMps'] ?? null) === $this->speed($effective['speedMps'] ?? null)
            && FactoryNumberTargetValue::isMissing($target['factoryNumber'] ?? null)
            && FactoryNumberTargetValue::isMissing($effective['factoryNumber'] ?? null);
    }
    private function speed(mixed$v):string{$s=(string)($v??'');$s=match($s){'44'=>'1.0','134'=>'1.6',default=>$s};if(!str_contains($s,'.'))return$s;return rtrim(rtrim($s,'0'),'.');}
    private function freshQualifiedEnvelope(array$e,string$now,bool$publishedReady):bool
    {
        // The publication manifest deliberately strips dictionary payload; readiness is the
        // immutable matcher verdict recorded at publication, while policy/source/target facts remain explicit.
        if(!$publishedReady||($e['matchingRulesVersion']??null)!==FactoryNumberMatchApplication::MATCHING_RULES_VERSION||($e['policyVersion']??null)!==2||($e['source']['complete']??null)!==true||($e['targets']['complete']??null)!==true)return false;
        try{$observed=new \DateTimeImmutable((string)($e['source']['observedAt']??''));$current=new \DateTimeImmutable($now);}catch(\Throwable){return false;}$age=$current->getTimestamp()-$observed->getTimestamp();return$age>=0&&$age<=86400;
    }
    private function rollback(array$out):array{$this->db->rollback();return$out;}
    private function one(string$sql,array$args=[]):?array{$r=$this->rows($sql,$args);return$r[0]??null;}
    private function rows(string$sql,array$args=[]):array{$s=$this->db->prepare($sql);$s->execute($args);return$s->get_result()->fetch_all(MYSQLI_ASSOC);}
    private static function sqlTime(string$v):string{return str_replace('T',' ',rtrim($v,'Z'));}
}
