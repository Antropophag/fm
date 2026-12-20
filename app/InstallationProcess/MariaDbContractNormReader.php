<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class MariaDbContractNormReader
{
    public function __construct(private \mysqli|\PDO $db, private string $prefix='')
    { if(!preg_match('/^[A-Za-z0-9_]{0,25}$/D',$prefix))throw new \InvalidArgumentException(); }

    public function find(int $objectId):?array
    {
        if($objectId<1)throw new \InvalidArgumentException();
        $sql="SELECT e.id,e.actor_user_id,e.occurred_at,e.payload_json,c.legacy_installation_object_id FROM `{$this->prefix}fm2_process_events` e JOIN `{$this->prefix}fm2_installation_cases` c ON c.id=e.installation_case_id WHERE c.legacy_installation_object_id=? AND BINARY e.event_type='contract_norm_recorded' ORDER BY e.id";
        try{if($this->db instanceof \mysqli){$q=$this->db->prepare($sql);$q->execute([$objectId]);$rows=$q->get_result()->fetch_all(MYSQLI_ASSOC);}else{$q=$this->db->prepare($sql);$q->execute([$objectId]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);}}
        catch(\Throwable$e){throw new \RuntimeException('CONTRACT_NORM_UNAVAILABLE',0,$e);}
        return self::fromRows($rows,$objectId);
    }
    public static function fromRows(array $rows,int $objectId):?array
    {
        if($rows===[])return null;
        $previous=null;$revision=0;$current=null;
        foreach($rows as$row){
            $p=self::validatedPayload($row,$objectId);
            $id=(int)$row['id'];$expected=++$revision;
            if($p['revision']!==$expected||$p['previousEventId']!==$previous)throw new \RuntimeException('CONTRACT_NORM_INVALID');
            $current=['days'=>$p['days'],'revision'=>$expected,'eventId'=>$id,'contractNumber'=>$p['contractNumber'],'sourceSha256'=>$p['sourceSha256'],'sourceRow'=>$p['sourceRow']];$previous=$id;
        }
        return$current;
    }
    public static function validatedPayload(array$row,int$objectId):array
    {
        try{$p=json_decode((string)$row['payload_json'],true,flags:JSON_THROW_ON_ERROR);}catch(\Throwable){throw new \RuntimeException('CONTRACT_NORM_INVALID');}
        if(!is_array($p)||(int)($p['objectId']??0)!==$objectId||!is_int($p['revision']??null)||$p['revision']<1||!is_int($p['days']??null)||$p['days']<1||$p['days']>36600||!self::text($p['contractNumber']??null)||!self::text($p['sourceRow']??null)||!is_string($p['sourceSha256']??null)||preg_match('/^[a-f0-9]{64}$/D',$p['sourceSha256'])!==1||!is_int($row['actor_user_id']??null)&&!ctype_digit((string)($row['actor_user_id']??''))||preg_match('/^\d{4}-\d{2}-\d{2}(?:T| )[0-2]\d:[0-5]\d:[0-5]\dZ?$/D',(string)($row['occurred_at']??''))!==1)throw new \RuntimeException('CONTRACT_NORM_INVALID');
        $command=ContractNormCommand::normalize(['requestId'=>$p['requestId']??null,'objectId'=>$objectId,'actorId'=>(int)$row['actor_user_id'],'expectedRevision'=>$p['revision']-1,'days'=>$p['days'],'contractNumber'=>$p['contractNumber'],'sourceSha256'=>$p['sourceSha256'],'sourceRow'=>$p['sourceRow']]);
        if($command===null||!is_string($p['requestFingerprint']??null)||!hash_equals(ContractNormCommand::fingerprint($command),$p['requestFingerprint']))throw new \RuntimeException('CONTRACT_NORM_INVALID');
        return$p;
    }
    private static function text(mixed $v):bool{return is_string($v)&&trim($v)!==''&&mb_strlen($v)<=255;}
}
