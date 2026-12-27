<?php
declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';

use FMonitor2\EquipmentReclamation\OsTicketSync;
use FMonitor2\InstallationProcess\JobsSchemaMigration;
use FMonitor2\Jobs\{JobHandlerClaim, JobHandlerRuntime, JobsRuntimeConfiguration, MariaDbJobQueue, MariaDbLegacyChecklistScheduler, MariaDbOsTicketScheduler};

// Exercise the actual dispatch and native connection without loading the HTTP client.
final class OsTicketSyncFixture
{
    public static array|Throwable $response;
    public static int $calls = 0;

    public function __construct(mysqli $db, string $prefix, string $username, string $password)
    {
        self::$calls++;
        assertSameValue(true, $db->query('SELECT DATABASE()')->fetch_column() === getenv('FMONITOR_DB_NAME')
            && $prefix === 'ot_' && $username === 'fixture-user' && $password === 'fixture-password', 'worker inputs');
    }

    public function run(): array
    {
        if (self::$response instanceof Throwable) throw self::$response;
        return self::$response;
    }
}
assertSameValue(true, class_alias(OsTicketSyncFixture::class, OsTicketSync::class), 'offline service fixture');

function runJobsUntil(string $mode, array $env, callable $done): void
{
    $command = 'require "app/autoload.php"; exit(FMonitor2\\Jobs\\JobsRuntimeCommand::execute([$argv[1]])[0]);';
    $process = proc_open([PHP_BINARY, '-r', $command, $mode], [0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],
        $pipes, dirname(__DIR__, 2), $env);
    try {
        $deadline = microtime(true) + 10;
        while (!$done()) {
            if (microtime(true) >= $deadline || !proc_get_status($process)['running']) throw new TestFailure("$mode did not settle");
            usleep(20000);
        }
        proc_terminate($process, SIGTERM);
        while (($status = proc_get_status($process))['running']) {
            if (microtime(true) >= $deadline) throw new TestFailure("$mode did not stop");
            usleep(20000);
        }
        assertSameValue([0, '', ''], [$status['exitcode'], stream_get_contents($pipes[1]), stream_get_contents($pipes[2])], "$mode clean stop");
    } finally {
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_get_status($process)['running']) proc_terminate($process, SIGKILL);
        proc_close($process);
    }
}

$env = [
    'FMONITOR_DB_HOST'=>getenv('FMONITOR_TEST_DB_HOST') ?: '127.0.0.1',
    'FMONITOR_DB_PORT'=>getenv('FMONITOR_TEST_DB_PORT') ?: '23306',
    'FMONITOR_DB_USER'=>getenv('FMONITOR_TEST_DB_ADMIN_USER') ?: 'root',
    'FMONITOR_DB_PASSWORD'=>getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD') ?: 'fmonitor2_test_root_local',
    'FMONITOR_DB_NAME'=>'t_osticket_jobs_'.bin2hex(random_bytes(5)),
    'FMONITOR_PROCESS_TABLE_PREFIX'=>'ot_', 'FMONITOR_SESSION_INSTANCE'=>'fixture',
    'FMONITOR_ERP_HOST'=>'offline.invalid', 'FMONITOR_ERP_USER'=>'test', 'FMONITOR_ERP_PASSWORD'=>'test',
    'FMONITOR_ERP_DATABASE'=>'test', 'FMONITOR_ERP_EQUIPMENT_FACTS_HMAC_KEY'=>str_repeat('x', 32),
    'FMONITOR_ERP_EQUIPMENT_FACTS_TIMEOUT_SECONDS'=>'5', 'FMONITOR_ERP_EQUIPMENT_FACTS_MAX_ROWS'=>'10',
    'FMONITOR_ERP_EQUIPMENT_FACTS_CHUNK_SIZE'=>'5',
];
foreach ($env as $key=>$value) putenv($key.'='.$value);
foreach (['ENABLED','USERNAME','PASSWORD'] as $suffix) putenv('FMONITOR_OSTICKET_'.$suffix);
$name = $env['FMONITOR_DB_NAME'];
$db = new mysqli($env['FMONITOR_DB_HOST'], $env['FMONITOR_DB_USER'], $env['FMONITOR_DB_PASSWORD'], '', (int)$env['FMONITOR_DB_PORT']);
$db->query("CREATE DATABASE `$name`");
try {
    $db->select_db($name);
    JobsSchemaMigration::apply($db, 'ot_');
    $scheduler = new MariaDbOsTicketScheduler($db, 'ot_');
    $first = $scheduler->tick('2020-12-31T21:15:00.000000Z');
    $repeat = $scheduler->tick('2020-12-31T21:59:59.999999Z');
    assertSameValue(['2021-01-01T00', '2020-12-31T21:15:00.000000Z', true, $first['jobId'], false],
        [$first['slot'], $first['dueAt'], $first['created'], $repeat['jobId'], $repeat['created']], 'one Moscow hour');

    // A job already queued when the integration was turned off must still have a registered handler.
    runJobsUntil('worker', $env, static fn()=>$db->query('SELECT status FROM ot_fm2_jobs')->fetch_column() === 'completed');
    assertSameValue(['outcome'=>'disabled'], json_decode($db->query('SELECT result_json FROM ot_fm2_jobs')->fetch_column(), true), 'disabled worker');
    $later = $scheduler->tick('2021-01-01T01:30:00.000000Z');
    assertSameValue([true, 3], [$later['created'], $later['skippedSlots']], 'current slot only; sync owns catch-up');
    $queue = new MariaDbJobQueue($db, 'ot_');
    $jobs = $queue->claim(['workerId'=>'one', 'batch'=>5]);
    assertSameValue(1, count($jobs), 'no backlog');
    assertSameValue([], $queue->claim(['workerId'=>'two', 'batch'=>1]), 'second worker cannot claim active slot');
    $job = JobHandlerClaim::decode(json_encode($jobs[0], JSON_THROW_ON_ERROR));
    assertSameValue(['osticket.sync', 1, ['scheduleSlot'=>'2021-01-01T04']], [$job['jobType'], $job['payloadVersion'], $job['payload']], 'slot-only payload');
    $invalid = $job;
    $invalid['payload']['username'] = 'unexpected';
    try {
        JobHandlerClaim::decode(json_encode($invalid, JSON_THROW_ON_ERROR));
        throw new TestFailure('open claim payload');
    } catch (InvalidArgumentException) {}

    putenv('FMONITOR_OSTICKET_ENABLED=1');
    assertSameValue(['status'=>'permanent', 'failureCode'=>'CONFIGURATION_INVALID'],
        JobHandlerRuntime::handle($job, JobsRuntimeConfiguration::fromEnvironment()), 'missing credentials');
    assertSameValue(0, OsTicketSyncFixture::$calls, 'no call without credentials');
    putenv('FMONITOR_OSTICKET_USERNAME=fixture-user');
    putenv('FMONITOR_OSTICKET_PASSWORD=fixture-password');
    $config = JobsRuntimeConfiguration::fromEnvironment();
    foreach ([
        [['status'=>'ok', 'count'=>4, 'extra'=>'sensitive'], ['status'=>'completed', 'result'=>['outcome'=>'ok', 'count'=>4]]],
        [['status'=>'paused', 'count'=>0], ['status'=>'completed', 'result'=>['outcome'=>'paused']]],
        [['status'=>'busy', 'count'=>0], ['status'=>'retryable', 'failureCode'=>'OSTICKET_SYNC_BUSY']],
        [new DomainException('OSTICKET_AUTH_FAILED'), ['status'=>'permanent', 'failureCode'=>'OSTICKET_AUTH_FAILED']],
        [new DomainException('fixture-password'), ['status'=>'retryable', 'failureCode'=>'OSTICKET_SYNC_FAILED']],
    ] as [$response, $expected]) {
        OsTicketSyncFixture::$response = $response;
        assertSameValue($expected, JobHandlerRuntime::handle($job, $config), 'safe sync outcome');
    }

    $count = static fn()=>(int)$db->query("SELECT COUNT(*) FROM ot_fm2_jobs WHERE job_type='osticket.sync'")->fetch_column();
    runJobsUntil('scheduler', $env, static fn()=>$db->query("SELECT COUNT(*) FROM ot_fm2_worker_heartbeats WHERE worker_id='scheduler:fixture'")->fetch_column() > 0);
    assertSameValue(2, $count(), 'disabled by default');
    runJobsUntil('scheduler', ['FMONITOR_OSTICKET_ENABLED'=>'1'] + $env, static fn()=>$count() > 2);
    assertSameValue(3, $count(), 'scheduler requires the switch only');
    // Independent hourly sources share a connection, not a confirmation.
    JobsSchemaMigration::apply($db, 'both_');
    $tickets = new MariaDbOsTicketScheduler($db, 'both_');
    $checklists = new MariaDbLegacyChecklistScheduler($db, 'both_');
    $start = new DateTimeImmutable('2026-12-31T20:05:00Z');
    $format = 'Y-m-d\TH:i:s.u\Z';
    $ticketStart = $start->modify('+10 minutes');
    $ticket = $tickets->tick($ticketStart->format($format));
    $checklist = $checklists->tick($start->format($format));
    assertSameValue(['2026-12-31T20:05:00.000000Z', '2026-12-31T20:15:00.000000Z'], [$checklist['dueAt'], $ticket['dueAt']], 'checklist :05 and osTicket :15');
    assertSameValue([true, true, true], [$ticket['created'], $checklist['created'], $ticket['jobId'] !== $checklist['jobId']], 'distinct jobs in one hour');
    $questions = static fn(): int => (int)$db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch_row()[1];
    $before = $questions();
    for ($i = 1; $i < 3600; ++$i) {
        $now = $start->modify("+$i seconds")->format($format);
        assertSameValue(array_replace($ticket, ['created'=>false]), $tickets->tick($ticketStart->modify("+$i seconds")->format($format)), 'confirmed osTicket hour');
        assertSameValue(array_replace($checklist, ['created'=>false]), $checklists->tick($now), 'confirmed checklist hour');
    }
    assertSameValue(1, $questions() - $before, 'only SHOW STATUS itself queries MariaDB after confirmation');

    $midnight = '2026-12-31T21:15:00.000000Z';
    $db->begin_transaction();
    try {
        $tickets->tick($midnight);
        throw new TestFailure('new hour must access the database');
    } catch (LogicException $error) {
        assertSameValue('Jobs requires an idle connection.', $error->getMessage(), 'failed check');
    } finally {
        $db->rollback();
    }
    $next = $checklists->tick('2026-12-31T21:05:00.000000Z');
    assertSameValue(['2027-01-01T00', true], [$next['slot'], $next['created']], 'checklist advances independently');
    assertSameValue(true, $tickets->tick($midnight)['created'], 'osTicket retries after failure');
    $restart = new MariaDbLegacyChecklistScheduler($db, 'both_');
    assertSameValue(array_replace($next, ['created'=>false]), $restart->tick($midnight), 'restart reuses committed checklist job');
    assertSameValue(4, (int)$db->query('SELECT COUNT(*) FROM both_fm2_scheduler_slots')->fetch_column(), 'two slots per source');
    echo "PASS: osTicket hourly schedule and offline worker dispatch\n";
} finally {
    $db->query("DROP DATABASE `$name`");
    $db->close();
}
