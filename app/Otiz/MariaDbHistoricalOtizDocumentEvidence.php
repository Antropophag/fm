<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;

/** MariaDB read adapter for immutable documents attached to accepted historical calculations. */
class MariaDbHistoricalOtizDocumentEvidence
{
 public function __construct(private \mysqli$db,private string$p){if(preg_match('/^[A-Za-z0-9_]{0,25}$/D',$p)!==1)throw new \InvalidArgumentException();}
 public function listing(int$actor,int$calculation):array
 {
  $this->authorize($actor);$row=$this->calculation($calculation);if($row===null||$row['status']!=='accepted')throw new \DomainException('NOT_FOUND');
  try{$projection=json_decode((string)$row['projection_json'],true,512,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new \DomainException('EVIDENCE_UNAVAILABLE');}
  if(!is_array($projection)||!is_array($projection['objects']??null))throw new \DomainException('EVIDENCE_UNAVAILABLE');$documents=[];
  foreach($projection['objects']as$object){if(!is_array($object)||(!is_int($object['objectId']??null)&&!ctype_digit((string)($object['objectId']??''))))throw new \DomainException('EVIDENCE_UNAVAILABLE');$objectId=(int)$object['objectId'];$metadata=$object['historicalDocuments']??[];if(!is_array($metadata))throw new \DomainException('EVIDENCE_UNAVAILABLE');foreach($metadata as$document){if(!is_array($document))throw new \DomainException('EVIDENCE_UNAVAILABLE');$documents[]=['objectId'=>$objectId]+$this->metadata($document);}}
  return['calculationId'=>$calculation,'documents'=>$documents];
 }
 public function download(int$actor,int$calculation,int$object,string$sha):array
 {
  $listing=$this->listing($actor,$calculation);$metadata=array_values(array_filter($listing['documents'],static fn(array$d):bool=>$d['objectId']===$object&&hash_equals($d['sha256'],$sha)));if($metadata===[])throw new \DomainException('NOT_FOUND');if(count($metadata)!==1)throw new \DomainException('EVIDENCE_UNAVAILABLE');$metadata=$metadata[0];$matched=[];
  foreach($this->events()as$event){try{$payload=json_decode((string)$event['payload_json'],true,64,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new \DomainException('EVIDENCE_UNAVAILABLE');}if(!is_array($payload))throw new \DomainException('EVIDENCE_UNAVAILABLE');if(($payload['stableLocator']??null)===$metadata['stableLocator'])$matched[]=$payload;}
  if($matched===[])throw new \DomainException('NOT_FOUND');if(count($matched)!==1)throw new \DomainException('EVIDENCE_UNAVAILABLE');$payload=$matched[0];if(($payload['kind']??null)!=='immutable_historical_document_evidence')throw new \DomainException('EVIDENCE_UNAVAILABLE');$payloadMetadata=$this->metadata($payload);foreach(['stableLocator','sha256','filename','mediaType','size','sourceLabel']as$field)if($payloadMetadata[$field]!==$metadata[$field])throw new \DomainException('EVIDENCE_UNAVAILABLE');
  $encoded=$payload['base64']??null;if(!is_string($encoded)||$encoded==='')throw new \DomainException('EVIDENCE_UNAVAILABLE');$bytes=base64_decode($encoded,true);if(!is_string($bytes)||strlen($bytes)!==$metadata['size']||!hash_equals($metadata['sha256'],hash('sha256',$bytes))||!$this->signature($metadata['mediaType'],$bytes))throw new \DomainException('EVIDENCE_UNAVAILABLE');return$metadata+['bytes'=>$bytes];
 }
 private function metadata(array$d):array
 {
  foreach(['stableLocator','sha256','filename','mediaType','size','sourceLabel']as$field)if(!array_key_exists($field,$d))throw new \DomainException('EVIDENCE_UNAVAILABLE');$stableLocator=$d['stableLocator'];$sha256=$d['sha256'];$filename=$d['filename'];$mediaType=$d['mediaType'];$size=$d['size'];$sourceLabel=$d['sourceLabel'];
  if(!is_string($stableLocator)||$stableLocator===''||strlen($stableLocator)>500||preg_match('/[\x00-\x1F\x7F]/',$stableLocator)===1)throw new \DomainException('EVIDENCE_UNAVAILABLE');if(!is_string($sha256)||preg_match('/^[a-f0-9]{64}$/D',$sha256)!==1)throw new \DomainException('EVIDENCE_UNAVAILABLE');if(!is_string($filename)||$filename===''||strlen($filename)>255||!mb_check_encoding($filename,'UTF-8')||preg_match('~[\x00-\x1F\x7F/\\\\]~u',$filename)===1||in_array($filename,['.','..'],true))throw new \DomainException('EVIDENCE_UNAVAILABLE');if(!in_array($mediaType,['application/pdf','image/jpeg'],true))throw new \DomainException('EVIDENCE_UNAVAILABLE');$extension=mb_strtolower((string)pathinfo($filename,PATHINFO_EXTENSION));if($mediaType==='application/pdf'&&$extension!=='pdf'||$mediaType==='image/jpeg'&&!in_array($extension,['jpg','jpeg'],true))throw new \DomainException('EVIDENCE_UNAVAILABLE');if((!is_int($size)&&!ctype_digit((string)$size))||(int)$size<1)throw new \DomainException('EVIDENCE_UNAVAILABLE');if(!is_string($sourceLabel)||$sourceLabel===''||mb_strlen($sourceLabel)>500||!mb_check_encoding($sourceLabel,'UTF-8'))throw new \DomainException('EVIDENCE_UNAVAILABLE');return compact('stableLocator','sha256','filename','mediaType','sourceLabel')+['size'=>(int)$size];
 }
 private function signature(string$media,string$bytes):bool{return$media==='application/pdf'?str_starts_with($bytes,'%PDF-'):strlen($bytes)>=3&&substr($bytes,0,3)==="\xFF\xD8\xFF";}
 private function authorize(int$actor):void{$q=$this->db->prepare("SELECT 1 FROM `{$this->p}fm2_pilot_users`u JOIN `{$this->p}fm2_pilot_user_roles`ur ON ur.user_id=u.user_id JOIN `{$this->p}fm2_pilot_roles`r ON r.role_id=ur.role_id JOIN `{$this->p}fm2_pilot_role_permissions`rp ON rp.role_id=r.role_id WHERE u.user_id=? AND u.status=1 AND BINARY u.activation_state='active' AND r.status=1 AND BINARY rp.permission='otiz.manage' LIMIT 1");$q->execute([$actor]);if(!$q->get_result()->fetch_column())throw new \DomainException('FORBIDDEN');}
 private function calculation(int$id):?array{$q=$this->db->prepare("SELECT status,projection_json FROM `{$this->p}fm2_otiz_calculation_revisions` WHERE id=?");$q->execute([$id]);return$q->get_result()->fetch_assoc()?:null;}
 private function events():array{return$this->db->query("SELECT payload_json FROM `{$this->p}fm2_otiz_v2_events` WHERE event_type='document_evidence' ORDER BY id")->fetch_all(MYSQLI_ASSOC);}
}
