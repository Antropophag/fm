<?php
declare(strict_types=1);

use FMonitor2\InstallationProcess\JobsSchemaMigration;
use FMonitor2\Jobs\{JobHandlerClaim, JobsSchedulerProcess, JobsWorkerRoles, JobWorkerProcess, MariaDbEquipmentFactsScheduler,
    MariaDbJobQueue, MariaDbJobsSession, MariaDbOrderDocumentLinksScheduler, MariaDbWorkerHeartbeat,
    MariaDbWorkforceScheduler};

require '/bench/app/autoload.php';

if ($argv[1] === 'handler') {
    $job = JobHandlerClaim::decode(stream_get_contents(STDIN));
    if ($job['jobType'] === 'erp.factory-number.reconcile') sleep($argv[2] === 'long' ? 4 : 12);
    if ($job['jobType'] === 'outbox.dispatch' && in_array($argv[2], ['blocked','split'], true)) {
        file_put_contents('/tmp/'.$argv[3].'deliveries', "sent\n", FILE_APPEND | LOCK_EX);
    }
    $retry = $job['jobType'] === 'outbox.dispatch' && $job['payload']['intentId'] === 2 && $job['attempt'] === 1;
    echo $retry ? '{"status":"retryable","failureCode":"BENCH_RETRY"}' : '{"status":"completed","result":{"ok":true}}';
    exit;
}

[, $role, $prefix, $scenario, $hours, $duration, $start] = $argv;
$db = new mysqli('db', 'bench', 'synthetic', 'bench');
$session = new MariaDbJobsSession($db, $prefix);
$workforce = new MariaDbWorkforceScheduler($db, $prefix);
$links = new MariaDbOrderDocumentLinksScheduler($db, $prefix);
$equipment = new MariaDbEquipmentFactsScheduler($db, $prefix);
$heartbeat = new MariaDbWorkerHeartbeat($db, $prefix);
$base = new DateTimeImmutable($scenario === 'hour' ? '2026-01-02T09:59:58Z' : '2026-01-02T09:30:00Z');
$format = 'Y-m-d\TH:i:s.u\Z';
$types = ['workforce.sync', 'bitrix.order-document-links.sync', 'erp.equipment-facts.sync',
    'erp.factory-number.reconcile', 'outbox.dispatch'];
$registry = array_fill_keys($types, [1]);

if ($role === 'seed') {
    JobsSchemaMigration::apply($db, $prefix);
    for ($i = (int)$hours; $i >= 0; --$i) {
        $time = $base->modify("-$i hours")->format($format);
        foreach ([$workforce, $links, $equipment] as $schedule) $schedule->tick($time);
    }
    // Only the disposable fixture: exclude warm-up slots from measured work.
    $db->query("UPDATE {$prefix}fm2_jobs SET status='completed', completed_at_utc=created_at_utc");
    $count = (int)$db->query("SELECT COUNT(*) FROM {$prefix}fm2_scheduler_slots")->fetch_column();
    if ($count !== 3 * ((int)$hours + 1)) throw new RuntimeException('Unexpected slot count');
    echo json_encode([$count, (int)$db->query("SELECT MAX(job_id) FROM {$prefix}fm2_jobs")->fetch_column()]);
    exit;
}
if ($role === 'report') {
    if ($scenario === 'dual-idle') {
        $workers = $db->query("SELECT worker_id FROM {$prefix}fm2_worker_heartbeats ORDER BY worker_id")->fetch_all();
        if (array_column($workers, 0) !== ['mail:bench', 'non-mail:bench', 'scheduler:bench']) {
            throw new RuntimeException('Unexpected idle processes');
        }
    }
    $lastSeedId = (int)$argv[7];
    $sql = "SELECT j.job_id,j.job_type,j.created_at_utc,j.available_at_utc,e.event_type,e.occurred_at_utc,e.attempt,e.worker_id
        FROM {$prefix}fm2_jobs j JOIN {$prefix}fm2_job_events e USING(job_id)
        WHERE j.job_id > $lastSeedId
        ORDER BY e.event_id";
    echo json_encode($db->query($sql)->fetch_all(MYSQLI_ASSOC), JSON_THROW_ON_ERROR);
    exit;
}
// Preserve elapsed DB time while moving the schedule to a reproducible UTC boundary.
$clock = static function () use ($session, $base, $start, $format): string {
    $now = new DateTimeImmutable($session->now());
    return $now->modify(sprintf('%+d seconds', $base->getTimestamp() - (int)$start))->format($format);
};
while (time() < (int)$start) usleep(10000);
pcntl_async_signals(true);
pcntl_signal(SIGALRM, static fn() => posix_kill(getmypid(), SIGTERM));
pcntl_alarm((int)$duration);
if ($role === 'scheduler') {
    $process = new JobsSchedulerProcess($workforce, null, $links, $heartbeat, $clock, 'scheduler:bench', equipmentFacts: $equipment);
} else {
    $roles = JobsWorkerRoles::fromEnvironment();
    $queue = new MariaDbJobQueue($db, $prefix, $clock, null, $registry, $roles->claimRole());
    $initial = [];
    if ($role === 'worker' && in_array($scenario, ['long','blocked','split'], true)) {
        foreach (($scenario === 'long' ? [0, 1, 2] : [0, 1]) as $id) {
            $due = $base->modify("+$id seconds")->format($format);
            $job = $queue->enqueue([
                'jobType'=>$id ? 'outbox.dispatch' : 'erp.factory-number.reconcile', 'payloadVersion'=>1,
                'payload'=>$id ? ['intentId'=>$id] : ['kind'=>'daily','scopeKey'=>str_repeat('a',64),'requestedRevision'=>0],
                'actor'=>['type'=>'system','id'=>'benchmark'], 'availableAtUtc'=>$due,
                'idempotencyKey'=>sprintf('11111111-1111-4111-8111-%012d', $id),
            ]);
            $initial[$job['jobId']] = $due;
        }
    }
    if ($role === 'worker' && $scenario === 'latency') {
        // Stagger readiness against the one-second polling interval, not against other work.
        for ($i = 0; $i < 20; ++$i) {
            $due = $base->modify('+'.(2000 + 3350 * $i).' milliseconds')->format($format);
            foreach (['outbox.dispatch', 'erp.equipment-facts.sync'] as $type) {
                $queue->enqueue([
                    'jobType'=>$type, 'payloadVersion'=>1,
                    'payload'=>$type === 'outbox.dispatch' ? ['intentId'=>100 + $i] : ['scheduleSlot'=>'2026-01-02T09'],
                    'actor'=>['type'=>'system','id'=>'benchmark'], 'availableAtUtc'=>$due,
                    'idempotencyKey'=>sprintf('11111111-1111-4111-8111-%012d', $i),
                ]);
            }
        }
    }
    echo json_encode($initial, JSON_THROW_ON_ERROR);
    $command = static fn() => [PHP_BINARY, __FILE__, 'handler', $scenario, $prefix];
    $workerId = $roles->isMail() ? $roles->mailId('bench') : $roles->workerId('bench');
    $process = new JobWorkerProcess($queue, $heartbeat, array_fill_keys($types, [1=>$command]), $clock, $workerId, 1, 1_000_000);
}
exit($process->run()['exitCode']);
