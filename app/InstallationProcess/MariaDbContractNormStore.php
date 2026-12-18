<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;
final class MariaDbContractNormStore implements ContractNormStore
{
 private \Closure $clock;
 public function __construct(private \mysqli $db,private string $p='',?\Closure $clock=null){if(!preg_match('/^[A-Za-z0-9_]{0,25}$/D',$p))throw new \InvalidArgumentException();$this->clock=$clock??static fn()=>gmdate('Y-m-d\TH:i:s\Z');}
 public function __invoke(array$c,string$f):array
 {
  $locked=false;$owned=false;$commitAttempted=false;
  try{
   if((int)$this->db->query('SELECT @@in_transaction')->fetch_column()!==0)return$this->out('failed','ambient_transaction');
   $database=(string)$this->db->query('SELECT DATABASE()')->fetch_column();$lock='fm2:norm:'.substr(hash('sha256',$database."\0".$this->p."\0".$c['requestId']),0,48);
   $q=$this->db->prepare('SELECT GET_LOCK(?,10)');$q->execute([$lock]);if((int)$q->get_result()->fetch_column()!==1)return$this->out('failed','serialization_unavailable');$locked=true;
   if(!$this->db->begin_transaction())return$this->out('failed','transaction_unknown');$owned=true;
   $case=$this->caseId($c['objectId']);if($case===null||!$this->authorized($c['actorId'])){$this->cancel();return$this->out('rejected',$case===null?'object_not_native':'forbidden');}
   $old=$this->request($c['requestId']);if($old!==null){$this->cancel();return hash_equals($old['fingerprint'],$f)?['status'=>'replayed','revision'=>$old['revision'],'eventId'=>$old['eventId']]:$this->out('conflict','request_id_conflict');}
   $current=MariaDbContractNormFactory::reader($this->db,$this->p)->find($c['objectId']);if(($current['revision']??0)!==$c['expectedRevision']){$this->cancel();return$this->out('conflict','stale_revision');}
   $payload=['objectId'=>$c['objectId'],'days'=>$c['days'],'revision'=>$c['expectedRevision']+1,'previousEventId'=>$current['eventId']??null,'contractNumber'=>$c['contractNumber'],'sourceSha256'=>$c['sourceSha256'],'sourceRow'=>$c['sourceRow'],'requestId'=>$c['requestId'],'requestFingerprint'=>$f];$at=($this->clock)();if(!is_string($at)||preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$at)!==1)throw new \RuntimeException();
   $json=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);$i=$this->db->prepare("INSERT INTO `{$this->p}fm2_process_events`(installation_case_id,event_type,occurred_at,actor_user_id,payload_json)VALUES(?,'contract_norm_recorded',?,?,?)");$i->execute([$case,$at,$c['actorId'],$json]);$id=(int)$this->db->insert_id;
   $commitAttempted=true;if(!$this->db->commit())return$this->out('unknown','commit_outcome_unknown');return['status'=>'applied','revision'=>$payload['revision'],'eventId'=>$id];
  }catch(\Throwable){try{$rolledBack=!$owned||$this->db->rollback();}catch(\Throwable){$rolledBack=false;}if($commitAttempted)return$this->out('unknown','commit_outcome_unknown');if(!$rolledBack)return$this->out('unknown','rollback_outcome_unknown');return$this->out('failed','persistence_failure');}
  finally{if($locked)try{$q=$this->db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}catch(\Throwable){}}
 }
 private function request(string$id):?array{$q=$this->db->prepare("SELECT e.id,e.actor_user_id,e.occurred_at,e.payload_json,c.legacy_installation_object_id FROM `{$this->p}fm2_process_events` e JOIN `{$this->p}fm2_installation_cases` c ON c.id=e.installation_case_id WHERE BINARY e.event_type='contract_norm_recorded' AND JSON_UNQUOTE(JSON_EXTRACT(e.payload_json,'$.requestId'))=? ORDER BY e.id FOR UPDATE");$q->execute([$id]);$rows=$q->get_result()->fetch_all(MYSQLI_ASSOC);if(count($rows)>1)throw new \RuntimeException();if($rows===[])return null;$r=$rows[0];$v=MariaDbContractNormReader::validatedPayload($r,(int)$r['legacy_installation_object_id']);return['fingerprint'=>$v['requestFingerprint'],'revision'=>$v['revision'],'eventId'=>(int)$r['id']];}
 private function caseId(int$o):?int{$q=$this->db->prepare("SELECT id FROM `{$this->p}fm2_installation_cases` WHERE legacy_installation_object_id=? FOR UPDATE");$q->execute([$o]);$r=$q->get_result()->fetch_all(MYSQLI_ASSOC);return count($r)===1?(int)$r[0]['id']:null;}
 private function authorized(int$a):bool{$q=$this->db->prepare("SELECT u.status,u.activation_state,r.code,r.status role_status,rp.permission FROM `{$this->p}fm2_pilot_users`u JOIN `{$this->p}fm2_pilot_user_roles`ur ON ur.user_id=u.user_id JOIN `{$this->p}fm2_pilot_roles`r ON r.role_id=ur.role_id JOIN `{$this->p}fm2_pilot_role_permissions`rp ON rp.role_id=r.role_id WHERE u.user_id=? ORDER BY r.role_id,rp.permission FOR UPDATE");$q->execute([$a]);$permissions=[];$role=false;foreach($q->get_result()->fetch_all(MYSQLI_ASSOC)as$r){if((int)$r['status']!==1||$r['activation_state']!=='active'||(int)$r['role_status']!==1)continue;if(in_array($r['code'],['manager','fkr_operator'],true))$role=true;$permissions[$r['permission']]=true;}return$role&&isset($permissions['objects.read'],$permissions['objects.details.edit']);}
 private function cancel():void{if(!$this->db->rollback())throw new \RuntimeException();}
 private function out(string$s,string$r):array{return['status'=>$s,'reasonCode'=>$r];}
}
