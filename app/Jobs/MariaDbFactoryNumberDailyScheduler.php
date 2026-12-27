<?php
declare(strict_types=1);
namespace FMonitor2\Jobs;

/** One local-day refresh plus cheap coalesced rematch discovery on every scheduler tick. */
final class MariaDbFactoryNumberDailyScheduler
{
    private ?string $confirmedSlot = null;
    private ?int $confirmedJob = null;
    private const DAILY='erp-factory-number-daily-v1/';
    public function __construct(private \mysqli$db,private string$prefix,private string$scopeKey)
    {JobValues::text($prefix,'/^[A-Za-z0-9_]{0,25}$/D');JobValues::text($scopeKey,'/^[0-9a-f]{64}$/D');}
    public function tick(string$nowUtc):array
    {
        $local = (new \DateTimeImmutable(JobValues::date($nowUtc)))->setTimezone(new \DateTimeZone('Europe/Moscow'));
        $slot = $local->format('Y-m-d');
        $due = $local->setTime(2, 2);
        $session = new MariaDbJobsSession($this->db, $this->prefix, static fn()=>$nowUtc);
        $result = $session->transaction(function () use ($session, $local, $slot, $due): array {
            $created = 0;
            $jobs = [];
            $enqueue = new MariaDbJobEnqueue($session, ['erp.factory-number.reconcile'=>[1]]);
            if ($local >= $due && $this->confirmedSlot === $slot) {
                $jobs[] = $this->confirmedJob;
            } elseif ($local >= $due) {
                $utc = new \DateTimeZone('UTC');
                $command = [
                    'jobType'=>'erp.factory-number.reconcile', 'payloadVersion'=>1,
                    'payload'=>['kind'=>'daily', 'scopeKey'=>$this->scopeKey, 'requestedRevision'=>0],
                    'availableAtUtc'=>$due->setTimezone($utc)->format('Y-m-d\TH:i:s.u\Z'),
                    'idempotencyKey'=>$this->uuid(self::DAILY.$this->scopeKey.'/'.$slot),
                    'actor'=>['type'=>'system', 'id'=>'erp-factory-number-daily-v1'],
                ];
                $job = $enqueue->command($command)();
                if ($job['status'] === 'conflict') {
                    // Availability is fingerprinted. Accept only the exact pre-rollout 02:00 command.
                    $command['availableAtUtc'] = $local->setTime(2, 0)->setTimezone($utc)->format('Y-m-d\TH:i:s.u\Z');
                    $job = $enqueue->command($command)();
                    if ($job['status'] !== 'replayed') throw new \RuntimeException('FACTORY_DAILY_JOB_CONFLICT');
                }
                $created += (int)($job['status'] === 'created');
                $jobs[] = $job['jobId'];
            }
            $rows = (new \FMonitor2\InstallationProcess\MariaDbFactoryNumberJobInputs($this->db, $this->prefix))->rematches($this->scopeKey);
            foreach($rows as$r){$identity=$this->uuid('erp-factory-number-rematch-v1/'.$r['scope_key'].'/'.$r['requested_revision']);$command=$enqueue->command(['jobType'=>'erp.factory-number.reconcile','payloadVersion'=>1,'payload'=>['kind'=>'rematch','scopeKey'=>$r['scope_key'],'requestedRevision'=>(int)$r['requested_revision']],'availableAtUtc'=>'2000-01-01T00:00:00.000000Z','idempotencyKey'=>$identity,'actor'=>['type'=>'system','id'=>'erp-factory-number-rematch-v1']]);$job=$command();if($job['status']==='conflict')throw new \RuntimeException('FACTORY_REMATCH_JOB_CONFLICT');$created+=(int)($job['status']==='created');$jobs[]=$job['jobId'];}
            return['slot'=>$slot,'created'=>$created,'jobIds'=>$jobs,'rematches'=>count($rows)];
        });
        if ($local >= $due) {
            $this->confirmedSlot = $slot;
            $this->confirmedJob = $result['jobIds'][0];
        }
        return $result;
    }
    private function uuid(string$v):string{$h=hash('sha256',$v);$h[12]='4';$h[16]=dechex((hexdec($h[16])&3)|8);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20,12);}
}
