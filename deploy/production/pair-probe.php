<?php
declare(strict_types=1);

// Only streamed to disposable CLI containers. No runtime configuration or handlers.
use FMonitor2\InstallationProcess\JobsSchemaMigration;
use FMonitor2\Jobs\MariaDbJobQueue;
use FMonitor2\Otiz\OtizCalculationReportFilter;

require 'app/autoload.php';
$phase = $argv[1] ?? '';
if (!in_array($phase, ['seed', 'switch', 'return'], true)) exit(2);
$db = new mysqli('127.0.0.1', 'probe', 'synthetic', 'probe', 3306);
if ($phase === 'seed') JobsSchemaMigration::apply($db, 'probe_');
$now = '2026-09-09T10:00:00.000000Z';
$queue = new MariaDbJobQueue($db, 'probe_', static fn(): string => $now, registry: ['probe.report' => [1]]);
$claim = ['workerId' => 'probe', 'batch' => 2];
if ($phase !== 'seed') {
    $jobs = $queue->claim($claim);
    if (count($jobs) !== 1 || $jobs[0]['jobType'] !== 'probe.report' || $jobs[0]['attempt'] !== 1) exit(3);
    $job = $jobs[0];
    $report = OtizCalculationReportFilter::apply($job['payload']['calculation'], ['onlyReserved' => '1']);
    $expected = $phase === 'switch' ? 100 : 200;
    if ($report['totalCents'] !== $expected || $report['excludedRecipients'] !== 1) exit(4);
    $queue->complete(['jobId' => $job['jobId'], 'leaseToken' => $job['leaseToken'], 'result' => ['total' => $expected]]);
    if ($queue->claim($claim) !== []) exit(5);
}
if ($phase !== 'return') {
    $calculation = [
        'objects' => [['objectId' => 1]],
        'recipients' => [
            ['objectId' => 1, 'employeeId' => 'one', 'amountCents' => $phase === 'seed' ? 100 : 200, 'reservedCents' => 10],
            ['objectId' => 1, 'employeeId' => 'two', 'amountCents' => 50, 'reservedCents' => 0],
        ],
    ];
    $queue->enqueue([
        'jobType' => 'probe.report', 'payloadVersion' => 1, 'payload' => ['calculation' => $calculation],
        'availableAtUtc' => $now, 'idempotencyKey' => $phase === 'seed'
            ? '11111111-1111-4111-8111-111111111111' : '22222222-2222-4222-8222-222222222222',
        'actor' => ['type' => 'system', 'id' => 'probe'],
    ]);
} elseif ((int) $db->query("SELECT COUNT(*) FROM probe_fm2_jobs WHERE status='completed' AND attempt=1")->fetch_row()[0] !== 2) {
    exit(6);
}
echo "probe:$phase\n";
