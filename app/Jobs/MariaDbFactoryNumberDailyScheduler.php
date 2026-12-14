<?php
declare(strict_types=1);
namespace FMonitor2\Jobs;

/** One local-day refresh plus cheap coalesced rematch discovery on every scheduler tick. */
final class MariaDbFactoryNumberDailyScheduler
{
    private const DAILY='erp-factory-number-daily-v1/';
    public function __construct(private \mysqli$db,private string$prefix,private string$scopeKey)
    {JobValues::text($prefix,'/^[A-Za-z0-9_]{0,25}$/D');JobValues::text($scopeKey,'/^[0-9a-f]{64}$/D');}
    public function tick(string$nowUtc):array
    {
        JobValues::date($nowUtc);$session=new MariaDbJobsSession($this->db,$this->prefix,static fn()=>$nowUtc);$local=(new \DateTimeImmutable($nowUtc))->setTimezone(new \DateTimeZone('Europe/Moscow'));$slot=$local->format('Y-m-d');$due=$local->setTime(2,0)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');$created=0;$jobs=[];
        return$session->transaction(function()use($session,$nowUtc,$slot,$due,$created,$jobs):array{
            if($nowUtc>=$due){$identity=$this->uuid(self::DAILY.$this->scopeKey.'/'.$slot);$command=(new MariaDbJobEnqueue($session,['erp.factory-number.reconcile'=>[1]]))->command(['jobType'=>'erp.factory-number.reconcile','payloadVersion'=>1,'payload'=>['kind'=>'daily','scopeKey'=>$this->scopeKey,'requestedRevision'=>0],'availableAtUtc'=>$due,'idempotencyKey'=>$identity,'actor'=>['type'=>'system','id'=>'erp-factory-number-daily-v1']]);$job=$command();if($job['status']==='conflict')throw new \RuntimeException('FACTORY_DAILY_JOB_CONFLICT');$created+=(int)($job['status']==='created');$jobs[]=$job['jobId'];}
            $table="`{$this->prefix}fm2_factory_match_rematch`";$rows=$session->rows("SELECT scope_key,requested_revision FROM {$table} WHERE scope_key=? AND requested_revision>completed_revision ORDER BY scope_key LIMIT 20",[$this->scopeKey]);$enqueue=new MariaDbJobEnqueue($session,['erp.factory-number.reconcile'=>[1]]);
            foreach($rows as$r){$identity=$this->uuid('erp-factory-number-rematch-v1/'.$r['scope_key'].'/'.$r['requested_revision']);$command=$enqueue->command(['jobType'=>'erp.factory-number.reconcile','payloadVersion'=>1,'payload'=>['kind'=>'rematch','scopeKey'=>$r['scope_key'],'requestedRevision'=>(int)$r['requested_revision']],'availableAtUtc'=>'2000-01-01T00:00:00.000000Z','idempotencyKey'=>$identity,'actor'=>['type'=>'system','id'=>'erp-factory-number-rematch-v1']]);$job=$command();if($job['status']==='conflict')throw new \RuntimeException('FACTORY_REMATCH_JOB_CONFLICT');$created+=(int)($job['status']==='created');$jobs[]=$job['jobId'];}
            return['slot'=>$slot,'created'=>$created,'jobIds'=>$jobs,'rematches'=>count($rows)];
        });
    }
    private function uuid(string$v):string{$h=hash('sha256',$v);$h[12]='4';$h[16]=dechex((hexdec($h[16])&3)|8);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20,12);}
}
