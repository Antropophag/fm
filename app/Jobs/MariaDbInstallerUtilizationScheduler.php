<?php
declare(strict_types=1);
namespace FMonitor2\Jobs;

final class MariaDbInstallerUtilizationScheduler
{
    private ?array $confirmed = null;
    private ?string $waitingMinute = null;

    public function __construct(private readonly \mysqli $db, private readonly string $p)
    {
        JobValues::text($p, '/^[A-Za-z0-9_]{0,25}$/D');
    }

    public function tick(string $nowUtc): array
    {
        $local = (new \DateTimeImmutable(JobValues::date($nowUtc)))->setTimezone(new \DateTimeZone('Europe/Moscow'));
        $date = $local->format('Y-m-d');
        $due = $local->setTime(3, 17);
        $pending = ['date'=>$date, 'created'=>false, 'jobId'=>null];
        if ($local < $due) return $pending;
        if (($this->confirmed['date'] ?? null) === $date) return $this->confirmed;

        // A missing Workforce run must not turn an outage into a day of per-second SQL.
        $minute = $local->format('Y-m-d H:i');
        $waiting = $pending + ['reason'=>'workforce_sync_incomplete'];
        if ($minute === $this->waitingMinute) return $waiting;
        $utc = new \DateTimeZone('UTC');
        $check = $this->db->prepare("SELECT 1 FROM `{$this->p}fm2_jobs` WHERE job_type='workforce.sync' AND status='completed'
            AND available_at_utc BETWEEN ? AND ? AND completed_at_utc<=? LIMIT 1");
        $check->execute([$local->setTime(3, 0)->setTimezone($utc)->format('Y-m-d\TH:i:s.u\Z'), $nowUtc, $nowUtc]);
        if (!$check->get_result()->fetch_column()) {
            $this->waitingMinute = $minute;
            return $waiting;
        }

        $dueUtc = $due->setTimezone($utc)->format('Y-m-d\TH:i:s.u\Z');
        $session = new MariaDbJobsSession($this->db, $this->p, static fn(): string=>$nowUtc);
        $enqueue = (new MariaDbJobEnqueue($session, ['installer-utilization.capture'=>[1]]))->command([
            'jobType'=>'installer-utilization.capture', 'payloadVersion'=>1,
            'payload'=>['captureDate'=>$date, 'dueAtUtc'=>$dueUtc],
            'availableAtUtc'=>$dueUtc, 'idempotencyKey'=>$this->identity($date),
            'actor'=>['type'=>'system', 'id'=>'installer-utilization-observation-daily-v1'],
        ]);
        $job = $session->transaction($enqueue);
        if ($job['status'] === 'conflict') throw new \RuntimeException('SCHEDULER_JOB_CONFLICT');
        $this->confirmed = ['date'=>$date, 'created'=>false, 'jobId'=>$job['jobId']];
        return array_replace($this->confirmed, ['created'=>$job['status'] === 'created']);
    }

    private function identity(string$d):string{$h=substr(hash('sha256',"installer-utilization-observation-daily-v1\0$d"),0,32);$h[12]='4';$h[16]=dechex((hexdec($h[16])&3)|8);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20,12);}
}
