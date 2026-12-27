<?php
declare(strict_types=1);

use FMonitor2\InstallationProcess\JobsSchemaMigration;
use FMonitor2\Jobs\{MariaDbEquipmentFactsScheduler, MariaDbJobsSession, MariaDbLegacyChecklistScheduler,
    MariaDbOrderDocumentLinksScheduler, MariaDbOsTicketScheduler, MariaDbWorkforceScheduler};

require '/bench/app/autoload.php';

function counters(mysqli $db): array
{
    $rows = $db->query("SHOW SESSION STATUS WHERE Variable_name IN
        ('Handler_read_key','Handler_read_next','Handler_read_prev','Handler_read_rnd_next','Sort_rows','Questions')");
    return array_map('intval', array_column($rows->fetch_all(MYSQLI_NUM), 1, 0));
}

function measure(mysqli $db, callable $operation): array
{
    $before = counters($db);
    $start = hrtime(true);
    $result = $operation();
    $ms = (hrtime(true) - $start) / 1e6;
    $delta = counters($db);
    foreach ($delta as $name => $count) $delta[$name] = $count - $before[$name];
    --$delta['Questions']; // Exclude the second SHOW SESSION STATUS.
    return [$result, $delta, $ms];
}

$db = new mysqli('db', 'bench', 'synthetic', 'bench');
$sources = [
    'workforce-hourly-v1' => [MariaDbWorkforceScheduler::class, 10],
    'bitrix-order-document-links-hourly-v1' => [MariaDbOrderDocumentLinksScheduler::class, 30],
    'erp-equipment-facts-hourly-v1' => [MariaDbEquipmentFactsScheduler::class, 0],
    'legacy-checklist-hourly-v1' => [MariaDbLegacyChecklistScheduler::class, 5],
    'osticket-hourly-v1' => [MariaDbOsTicketScheduler::class, 15],
];
foreach ([720, 8760] as $hours) {
    $prefix = "h{$hours}_";
    JobsSchemaMigration::apply($db, $prefix);
    $session = new MariaDbJobsSession($db, $prefix);
    $slots = $session->table('fm2_scheduler_slots');
    $jobs = $session->table('fm2_jobs');
    // Bulk fixtures preserve the real primary, unique and foreign keys without replaying O(n²) ticks.
    $base = 0;
    foreach ($sources as $source => [, $minute]) {
        $due = "DATE_ADD('2026-01-01 09:00:00', INTERVAL $minute MINUTE) - INTERVAL (seq-1) HOUR";
        $utc = "DATE_FORMAT($due, '%Y-%m-%dT%H:%i:%s.000000Z')";
        $db->query("INSERT INTO $jobs (job_id,job_type,payload_version,payload_json,idempotency_key,fingerprint,
            actor_json,available_at_utc,created_at_utc,completed_at_utc,status)
            SELECT $base+seq,'bench.synthetic',1,'{}',UUID(),REPEAT('a',64),'{}',$utc,$utc,$utc,'completed'
            FROM seq_1_to_$hours");
        $db->query("INSERT INTO $slots (schedule_key,due_at_utc,enqueued_at_utc,job_id)
            SELECT CONCAT('$source/',DATE_FORMAT(($due) + INTERVAL 3 HOUR,'%Y-%m-%dT%H')),$utc,$utc,$base+seq
            FROM seq_1_to_$hours");
        $base += $hours;
    }
    $db->query("ANALYZE TABLE $slots")->free();
    $count = (int)$db->query("SELECT COUNT(*) FROM $slots")->fetch_column();
    if ($count !== $base) throw new RuntimeException('Unexpected fixture size');

    foreach ($sources as $source => [$class]) {
        $query = "SELECT * FROM $slots WHERE schedule_key LIKE ? ORDER BY due_at_utc DESC LIMIT 1 FOR UPDATE";
        $args = [$source.'/%'];
        $plan = $session->rows('EXPLAIN '.$query, $args)[0];
        $lookup = static fn() => $session->transaction(static fn() => $session->rows($query, $args)[0]);
        $latest = $lookup(); // Warm the pages before measuring.
        if ($latest['schedule_key'] !== $source.'/2026-01-01T12') throw new RuntimeException('Wrong latest slot');
        $times = [];
        for ($i = 0; $i < 9; ++$i) {
            [$row, $reads, $ms] = measure($db, $lookup);
            if ($row !== $latest) throw new RuntimeException('Unstable result');
            $times[] = $ms;
        }
        sort($times);
        $scheduler = new $class($db, $prefix);
        [$first, $cold] = measure($db, static fn() => $scheduler->tick('2026-01-01T09:30:00.000000Z'));
        [$again, $repeat] = measure($db, static fn() => $scheduler->tick('2026-01-01T09:30:01.000000Z'));
        if ($first['created'] || $first['jobId'] !== (int)$latest['job_id'] || $again !== $first) {
            throw new RuntimeException('Scheduler did not reuse the expected job');
        }
        echo json_encode(['mariadb'=>$db->server_info, 'hours'=>$hours, 'rows'=>$count, 'source'=>$source,
            'plan'=>array_intersect_key($plan, array_flip(['type','key','rows','Extra'])),
            'median_ms'=>$times[4], 'lookup'=>$reads, 'first_tick'=>$cold, 'repeat_tick'=>$repeat], JSON_THROW_ON_ERROR), "\n";
    }
}
