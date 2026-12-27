<?php
declare(strict_types=1);

use FMonitor2\InstallationProcess\JobsSchemaMigration;
use FMonitor2\Jobs\{MariaDbJobQueue, MariaDbOperatorJobs};

require dirname(__DIR__, 3).'/tests/bootstrap.php';

// Exercise the exact Portainer entry point, with only SELECT on the two queue tables.
$script = implode('', array_slice(file(__DIR__.'/queue-report.php'), 1));
$host = getenv('FMONITOR_TEST_DB_HOST') ?: '127.0.0.1';
$port = (int)(getenv('FMONITOR_TEST_DB_PORT') ?: 23306);
$admin = new mysqli($host, getenv('FMONITOR_TEST_DB_ADMIN_USER') ?: 'root',
    getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD') ?: 'fmonitor2_test_root_local', '', $port);
$name = 'queue_report_'.bin2hex(random_bytes(6));
$password = bin2hex(random_bytes(16));
$report = static function (string $hours = '24', string $prefix = 'qr_', bool $success = true) use ($host, $port, $name, $password, $script): array {
    $process = proc_open([PHP_BINARY, '-r', $script, '--', $hours], [1=>['pipe','w'], 2=>['pipe','w']], $pipes, null, [
        'FMONITOR_DB_HOST'=>$host, 'FMONITOR_DB_PORT'=>(string)$port, 'FMONITOR_DB_NAME'=>$name,
        'FMONITOR_DB_USER'=>$name, 'FMONITOR_DB_PASSWORD'=>$password, 'FMONITOR_PROCESS_TABLE_PREFIX'=>$prefix,
    ]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    foreach ($pipes as $pipe) fclose($pipe);
    $exit = proc_close($process);
    foreach ([$password, $name, 'private', 'lease_token', 'providerReference'] as $sensitive) {
        assertSameValue(false, str_contains($output.$errors, $sensitive), 'report must not expose raw data or SQL errors');
    }
    assertSameValue($success, $exit === 0, 'report exit status');
    if (!$success) {
        assertSameValue('', $output, 'no partial report on failure');
        assertSameValue("QUEUE_REPORT_UNAVAILABLE\n", $errors, 'generic error only');
        return [];
    }
    assertSameValue('', $errors, 'no warnings');
    return json_decode($output, true, 32, JSON_THROW_ON_ERROR);
};

$admin->query("CREATE DATABASE `$name`");
try {
    $admin->select_db($name);
    JobsSchemaMigration::apply($admin, 'qr_');
    $admin->query("CREATE USER '$name'@'%' IDENTIFIED BY '$password'");
    $admin->query("GRANT SELECT(job_id,job_type,created_at_utc,available_at_utc,status,retry_of_job_id,result_json) ON `$name`.qr_fm2_jobs TO '$name'@'%'");
    $admin->query("GRANT SELECT(event_id,job_id,attempt,event_type,occurred_at_utc) ON `$name`.qr_fm2_job_events TO '$name'@'%'");
    assertSameValue([], $report()['by_type'], 'empty history');
    $report('169', 'qr_', false);
    $report('24', 'private`', false);
    $report('24', 'private_', false);

    $base = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-2 hours');
    $date = static fn(int $s) => $base->modify("$s seconds")->format('Y-m-d\TH:i:s.u\Z');
    $time = 0;
    $clock = static function () use (&$time, $date) { return $date($time); };
    $queue = new MariaDbJobQueue($admin, 'qr_', $clock, registry: [
        'workforce.sync'=>[1], 'outbox.dispatch'=>[1], 'erp.equipment-facts.sync'=>[1], 'private.type'=>[1], 'osticket.sync'=>[1],
    ]);
    $enqueue = static function (string $type, int $available) use ($queue, $date): void {
        $queue->enqueue(['jobType'=>$type, 'payloadVersion'=>1, 'payload'=>['data'=>'private'], 'actor'=>['id'=>'private'],
            'availableAtUtc'=>$date($available), 'idempotencyKey'=>'aaaaaaaa-bbbb-4ccc-8ddd-'.bin2hex(random_bytes(6))]);
    };
    $claim = static fn() => array_intersect_key($queue->claim(['batch'=>1, 'workerId'=>'private'])[0], array_flip(['jobId','leaseToken']));
    for ($i = 1; $i <= 20; ++$i) {
        $enqueue('workforce.sync', $time + 3);
        $time += 3 + $i;
        $lease = $claim();
        $time += 2 * $i;
        $queue->complete($lease + ['result'=>[]]);
    }
    $enqueue('outbox.dispatch', $time);
    $time += 2;
    $mail = $claim();
    $time += 1;
    $queue->fail($mail + ['failureCode'=>'TEST_RETRY', 'retryable'=>true]);
    $time += 64;
    $mail = $claim();
    $time += 6;
    $queue->complete($mail + ['result'=>['outcome'=>'delivered','smtpHandoffMs'=>75,'providerReference'=>'private']]);
    $enqueue('outbox.dispatch', $time);
    $queue->complete($claim() + ['result'=>['outcome'=>'delivered']]);
    $enqueue('erp.equipment-facts.sync', 0);
    $time += 3;
    $lease = $claim();
    $time += 60;
    $queue->heartbeat($lease);
    $time += 307;
    $lease = $claim();
    $time += 2;
    $queue->fail($lease + ['failureCode'=>'TEST_DEAD', 'retryable'=>false]);
    $enqueue('osticket.sync', $time);
    for ($i = 1; $i <= 5; ++$i) {
        $lease = $claim();
        $time += 300;
    }
    assertSameValue([], $queue->claim(['batch'=>1, 'workerId'=>'private']), 'fifth expired lease becomes dead');
    $operator = new MariaDbOperatorJobs($admin, 'qr_', static fn() => true);
    $operator->retry(['jobId'=>$lease['jobId'], 'authority'=>'deployment-operator', 'nowUtc'=>$clock(),
        'operationId'=>'dddddddd-bbbb-4ccc-8ddd-001122334455']);
    $enqueue('private.type', 0);
    $enqueue('outbox.dispatch', $time + 10);
    $enqueue('outbox.dispatch', $time + 86400);

    $data = $report();
    $types = $data['by_type'];
    $work = $types['workforce.sync'];
    assertSameValue([20,10000,19000,20000], array_values($work['wait_ms']), 'nearest ranks use readiness, not enqueue');
    assertSameValue([20,20000,38000,40000], array_values($work['runtime_ms']), 'attempt runtime percentiles');
    $mail = $types['outbox.dispatch'];
    assertSameValue([3,1,1,2,4000,6000,1,75], [$mail['claims'],$mail['retry_scheduled'],$mail['wait_unknown'],$mail['wait_ms']['n'],
        $mail['wait_ms']['max'],$mail['runtime_ms']['max'],$mail['smtp_handoff_ms']['n'],$mail['smtp_handoff_ms']['max']],
        'no invented first wait, retry backoff or legacy SMTP samples');
    $erp = $types['erp.equipment-facts.sync'];
    assertSameValue([1,1,3000,7000,1,2000], [$erp['expired'],$erp['reclaimed'],$erp['wait_ms']['p50'],$erp['wait_ms']['max'],
        $erp['runtime_ms']['n'],$erp['runtime_ms']['max']], 'heartbeat extends lease; expiration is not runtime');
    $expired = $types['osticket.sync'];
    assertSameValue([5,4,0,1], [$expired['expired'],$expired['reclaimed'],$expired['runtime_ms']['n'],$expired['operator_retries']],
        'no runtime on fifth expiry and manual retry distinct from backoff');
    $age = (int)(new DateTimeImmutable($data['as_of_utc']))->format('Uu') - (int)(new DateTimeImmutable($clock()))->format('Uu');
    assertSameValue([$age/1000,1,($age-10_000_000)/1000], [$data['oldest_ready_ms'],$mail['ready'],$mail['oldest_ready_ms']], 'due only, never before creation');
    assertSameValue(0, $report('1')['by_type']['outbox.dispatch']['claims'], 'older history excluded but current ready retained');

    $admin->query("INSERT INTO qr_fm2_job_events(job_id,event_type,attempt,occurred_at_utc,details_json)
        SELECT 1,'heartbeat',1,'{$clock()}','{}' FROM seq_1_to_10001");
    $admin->query("INSERT INTO qr_fm2_jobs(job_type,payload_version,payload_json,idempotency_key,fingerprint,actor_json,available_at_utc,created_at_utc)
        SELECT 'workforce.sync',1,'{}',UUID(),REPEAT('a',64),'{}','{$clock()}','{$clock()}' FROM seq_1_to_10001");
    $limited = $report();
    assertSameValue([true,10000,true,null], [$limited['history_capped'],$limited['history_rows'],$limited['ready_capped'],$limited['oldest_ready_ms']], 'hard limits are visible, no false oldest age');
    echo "PASS queue-report: restricted reader, bounded history, ready age, wait, attempts and SMTP\n";
} finally {
    $admin->query("DROP USER IF EXISTS '$name'@'%'");
    $admin->query("DROP DATABASE `$name`");
    $admin->close();
}
