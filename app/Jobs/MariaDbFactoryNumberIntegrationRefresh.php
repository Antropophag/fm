<?php
declare(strict_types=1);
namespace FMonitor2\Jobs;

/** Coalesces committed factory links into the two existing full-catalog refresh jobs. */
final readonly class MariaDbFactoryNumberIntegrationRefresh
{
    public function __construct(private \mysqli $db,private string $prefix)
    {JobValues::text($prefix,'/^[A-Za-z0-9_]{0,25}$/D');}

    public function enqueue(string $publicationRunId):array
    {
        JobValues::text($publicationRunId,'/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di');
        $session=new MariaDbJobsSession($this->db,$this->prefix);
        return $session->transaction(function()use($session,$publicationRunId):array{
            $event=$session->rows("SELECT event_id,occurred_at_utc FROM {$session->table('fm2_factory_number_link_events')} WHERE publication_run_id=? AND event_type='auto_assign' ORDER BY event_id DESC LIMIT 1 FOR UPDATE",[$publicationRunId])[0]??null;
            if($event===null)return['status'=>'none','publicationRunId'=>$publicationRunId,'latestEventId'=>null,'created'=>0,'jobs'=>[]];
            $eventId=(int)$event['event_id'];$available=self::utc((string)$event['occurred_at_utc']);$slot=(new \DateTimeImmutable($available))->setTimezone(new \DateTimeZone('Europe/Moscow'))->format('Y-m-d\TH');$jobs=[];$created=0;
            foreach([
                ['erp.equipment-facts.sync','erp-equipment-facts-hourly-v1'],
                ['bitrix.order-document-links.sync','bitrix-order-document-links-hourly-v1'],
            ]as[$type,$actor]){
                $identity=self::uuid(hash('sha256',implode("\0",['factory-link-refresh-v1',$publicationRunId,(string)$eventId,$type])));
                $command=(new MariaDbJobEnqueue($session,[$type=>[1]]))->command(['jobType'=>$type,'payloadVersion'=>1,'payload'=>['scheduleSlot'=>$slot],'availableAtUtc'=>$available,'idempotencyKey'=>$identity,'actor'=>['type'=>'system','id'=>$actor]]);
                $job=$command();if($job['status']==='conflict')throw new \RuntimeException('FACTORY_LINK_REFRESH_JOB_CONFLICT');$created+=(int)($job['status']==='created');$jobs[$type]=['status'=>$job['status'],'jobId'=>(int)$job['jobId']];
            }
            return['status'=>'enqueued','publicationRunId'=>$publicationRunId,'latestEventId'=>$eventId,'created'=>$created,'jobs'=>$jobs];
        });
    }
    private static function utc(string$value):string{return str_replace(' ','T',$value).'Z';}
    private static function uuid(string$hex):string{$hex[12]='4';$hex[16]=dechex((hexdec($hex[16])&3)|8);return substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20,12);}
}
