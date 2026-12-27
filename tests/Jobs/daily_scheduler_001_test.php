<?php
declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__, 2).'/app/autoload.php';

use FMonitor2\InstallationProcess\{FactoryNumberReconciliationSchemaMigration, JobsSchemaMigration};
use FMonitor2\Jobs\{MariaDbFactoryNumberDailyScheduler, MariaDbInstallerUtilizationScheduler, MariaDbJobQueue, MariaDbWorkforceScheduler};

$name = 't_daily_jobs_'.bin2hex(random_bytes(5));
$db = new mysqli(getenv('FMONITOR_TEST_DB_HOST') ?: '127.0.0.1', getenv('FMONITOR_TEST_DB_ADMIN_USER') ?: 'root',
    getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD') ?: 'fmonitor2_test_root_local', '', (int)(getenv('FMONITOR_TEST_DB_PORT') ?: 23306));
$db->query("CREATE DATABASE `$name` DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
try {
    $db->select_db($name);
    JobsSchemaMigration::apply($db, 'day_');
    FactoryNumberReconciliationSchemaMigration::apply($db, 'day_');
    $scope = str_repeat('a', 64);
    $factory = new MariaDbFactoryNumberDailyScheduler($db, 'day_', $scope);
    $db->query("INSERT INTO day_fm2_factory_match_rematch(scope_key,requested_revision,completed_revision) VALUES('$scope',1,0)");
    $before = $factory->tick('2026-09-09T23:01:59.999999Z');
    assertSameValue([1, 1], [$before['created'], $before['rematches']], 'only rematches before 02:02 Moscow');
    $daily = $factory->tick('2026-09-09T23:02:00.000000Z');
    assertSameValue(['2026-09-10', 1], [$daily['slot'], $daily['created']], 'daily job at 02:02 Moscow');
    assertSameValue('2026-09-09T23:02:00.000000Z', $db->query('SELECT available_at_utc FROM day_fm2_jobs WHERE job_id='.$daily['jobIds'][0])->fetch_column(), 'nominal availability');
    $again = $factory->tick('2026-09-10T12:00:00.000000Z');
    assertSameValue([0, $daily['jobIds']], [$again['created'], $again['jobIds']], 'confirmed daily job still discovers rematches');

    // Previous release: same scope/day identity but 02:00 participates in the command fingerprint.
    $queue = new MariaDbJobQueue($db, 'day_', static fn()=>'2026-09-10T23:00:00.000000Z', null, ['erp.factory-number.reconcile'=>[1]]);
    $legacyDailyIdentity = 'e7174c58-98a5-4ce4-8e23-d158d8591de9';
    $legacy = $queue->enqueue([
        'jobType'=>'erp.factory-number.reconcile', 'payloadVersion'=>1,
        'payload'=>['kind'=>'daily', 'scopeKey'=>$scope, 'requestedRevision'=>0],
        'availableAtUtc'=>'2026-09-10T23:00:00.000000Z', 'idempotencyKey'=>$legacyDailyIdentity,
        'actor'=>['type'=>'system', 'id'=>'erp-factory-number-daily-v1'],
    ]);
    $rollout = $factory->tick('2026-09-11T00:00:00.000000Z');
    assertSameValue([0, $legacy['jobId']], [$rollout['created'], $rollout['jobIds'][0]], 'rollout accepts the previous daily command');
    assertSameValue(1, $factory->tick('2026-09-13T04:00:00.000000Z')['created'], 'downtime creates only the current daily job');

    $oldDue = '2026-09-09T06:07:00.000000Z';
    $identity = 'c3e263b2-0dff-43f9-82d6-dc9193f201e9';
    $oldQueue = new MariaDbJobQueue($db, 'day_', static fn()=>$oldDue, null, ['workforce.sync'=>[1]]);
    $oldJob = $oldQueue->enqueue([
        'jobType'=>'workforce.sync', 'payloadVersion'=>1,
        'payload'=>['scheduleSlot'=>'2026-09-09T09', 'dueAtUtc'=>$oldDue, 'runIdentity'=>$identity],
        'availableAtUtc'=>$oldDue, 'idempotencyKey'=>$identity,
        'actor'=>['type'=>'system', 'id'=>'workforce-hourly-v1'],
    ]);
    $db->query("INSERT INTO day_fm2_scheduler_slots(schedule_key,due_at_utc,enqueued_at_utc,skipped_slots,job_id)
        VALUES('workforce-hourly-v1/2026-09-09T09','$oldDue','$oldDue',0,{$oldJob['jobId']})");
    $workforce = new MariaDbWorkforceScheduler($db, 'day_');
    $reused = $workforce->tick('2026-09-09T06:10:00.000000Z');
    assertSameValue([false, $oldJob['jobId'], $oldDue], [$reused['created'], $reused['jobId'], $reused['dueAt']], 'rollout keeps the committed :07 slot');

    $capture = new MariaDbInstallerUtilizationScheduler($db, 'day_');
    $earlier = $workforce->tick('2026-09-14T23:10:00.000000Z');
    $db->query("UPDATE day_fm2_jobs SET status='completed', completed_at_utc='2026-09-14T23:11:00.000000Z' WHERE job_id=".$earlier['jobId']);
    $workforce->tick('2026-09-15T00:10:00.000000Z');
    assertSameValue('workforce_sync_incomplete', $capture->tick('2026-09-15T00:17:00.000000Z')['reason'], '02:10 MSK completion does not qualify');
    $selects = static fn() => $db->query("SHOW SESSION STATUS LIKE 'Com_select'")->fetch_row()[1];
    $beforeCheck = $selects();
    $capture->tick('2026-09-15T00:17:59.000000Z');
    assertSameValue($beforeCheck, $selects(), 'missing workforce checked once per minute');
    $later = $workforce->tick('2026-09-15T01:10:00.000000Z');
    $db->query("UPDATE day_fm2_jobs SET status='completed', completed_at_utc='2026-09-15T01:11:00.000000Z' WHERE job_id=".$later['jobId']);
    $late = $capture->tick('2026-09-15T01:12:00.000000Z');
    assertSameValue(['2026-09-15', true], [$late['date'], $late['created']], 'later successful workforce sync recovers the missed minute');
    $payload = $db->query('SELECT payload_json FROM day_fm2_jobs WHERE job_id='.$late['jobId'])->fetch_column();
    assertSameValue(['captureDate'=>'2026-09-15', 'dueAtUtc'=>'2026-09-15T00:17:00.000000Z'], json_decode($payload, true), 'late capture retains 03:17 nominal time');
    $restart = new MariaDbInstallerUtilizationScheduler($db, 'day_');
    assertSameValue(array_replace($late, ['created'=>false]), $restart->tick('2026-09-15T20:59:59.999999Z'), 'restart does not duplicate capture');
    assertSameValue(null, $restart->tick('2026-09-15T21:00:00.000000Z')['jobId'], 'no backfill after Moscow midnight');
    echo "PASS: daily Moscow slots, rollout and same-day recovery\n";
} finally {
    $db->query("DROP DATABASE `$name`");
    $db->close();
}
