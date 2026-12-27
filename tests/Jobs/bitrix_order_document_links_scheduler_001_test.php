<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__,2).'/app/autoload.php';

use FMonitor2\InstallationProcess\JobsSchemaMigration;
use FMonitor2\Jobs\{JobHandlerRuntime,JobsRuntimeConfiguration,MariaDbOrderDocumentLinksScheduler,MariaDbEquipmentFactsScheduler};

$host=getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1';$port=(int)(getenv('FMONITOR_TEST_DB_PORT')?:23306);
$user=getenv('FMONITOR_TEST_DB_ADMIN_USER')?:'root';$pass=getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local';
$name='t_doc_schedule_'.bin2hex(random_bytes(5));$p='ds_';$admin=new mysqli($host,$user,$pass,'',$port);$db=null;
try{
    $admin->query("CREATE DATABASE `$name` DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");$db=new mysqli($host,$user,$pass,$name,$port);JobsSchemaMigration::apply($db,$p);
    assertSameValue(true,class_exists(MariaDbOrderDocumentLinksScheduler::class),'INTENDED_RED hourly document scheduler missing');
    $scheduler=new MariaDbOrderDocumentLinksScheduler($db,$p);
    $one=$scheduler->tick('2026-09-15T07:30:00.000000Z');$repeat=$scheduler->tick('2026-09-15T07:59:59.000000Z');
    assertSameValue(['2026-09-15T10',true],[$one['slot'],$one['created']],'one Moscow hourly slot');
    assertSameValue([$one['jobId'],false],[$repeat['jobId'],$repeat['created']],'repeat same slot no duplicate');
    $later=$scheduler->tick('2026-09-15T11:35:00.000000Z');
    assertSameValue(['2026-09-15T14',true,3],[$later['slot'],$later['created'],$later['skippedSlots']],'pause schedules only current slot');
    assertSameValue(2,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_jobs WHERE job_type='bitrix.order-document-links.sync'")->fetch_column(),'no backlog jobs');
    $job=$db->query("SELECT payload_json,actor_json FROM {$p}fm2_jobs WHERE job_id=".(int)$later['jobId'])->fetch_assoc();
    assertSameValue([['scheduleSlot'=>'2026-09-15T14'],['id'=>'bitrix-order-document-links-hourly-v1','type'=>'system']],[json_decode($job['payload_json'],true,512,JSON_THROW_ON_ERROR),json_decode($job['actor_json'],true,512,JSON_THROW_ON_ERROR)],'minimal safe job payload');

    $syncCalls=0;$configuration=(new ReflectionClass(JobsRuntimeConfiguration::class))->newInstanceWithoutConstructor();
    $outcome=JobHandlerRuntime::handle(['jobType'=>'bitrix.order-document-links.sync','payloadVersion'=>1,'payload'=>['scheduleSlot'=>'2026-09-15T14']],$configuration,static function()use(&$syncCalls):array{$syncCalls++;return['status'=>'published','count'=>2];});
    assertSameValue(['completed',['published'=>2],1],[$outcome['status'],$outcome['result'],$syncCalls],'existing worker dispatches same sync composition once');
    $metrics = ['received'=>2, 'updated'=>1, 'unchanged'=>1, 'fetchMs'=>100, 'publishMs'=>3];
    $measured = JobHandlerRuntime::handle(
        ['jobType'=>'bitrix.order-document-links.sync', 'payloadVersion'=>1, 'payload'=>['scheduleSlot'=>'2026-09-15T14']],
        $configuration,
        static fn(): array => ['status'=>'published', 'count'=>2, 'metrics'=>$metrics + ['ignored'=>1]],
    );
    assertSameValue(['published'=>2] + $metrics, $measured['result'], 'handler forwards only allowlisted publication metrics');
    $handler=(string)file_get_contents(dirname(__DIR__,2).'/app/Jobs/JobHandlerRuntime.php');foreach(['INSERT ','UPDATE ','DELETE ','->query(']as$forbidden)assertSameValue(false,str_contains($handler,$forbidden),'worker handler owns no links persistence');
    // Both schedules run on the same connection at the same hour, but own distinct slots.
    $equipment = new MariaDbEquipmentFactsScheduler($db, $p);
    $start = new DateTimeImmutable('2026-09-15T12:00:00Z');
    $format = 'Y-m-d\TH:i:s.u\Z';
    assertSameValue($later['jobId'], $scheduler->tick('2026-09-15T12:29:59.999999Z')['jobId'], 'before :30 the latest due slot is still the previous hour');
    $linksStart = $start->modify('+30 minutes');
    $links = $scheduler->tick($linksStart->format($format));
    $facts = $equipment->tick($start->format($format));
    assertSameValue(['2026-09-15T12:00:00.000000Z', '2026-09-15T12:30:00.000000Z'], [$facts['dueAt'], $links['dueAt']], 'equipment :00 and Bitrix :30');
    assertSameValue([true, true, true], [$links['created'], $facts['created'], $links['jobId'] !== $facts['jobId']], 'independent hourly jobs');
    $questions = static fn(): int => (int)$db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch_row()[1];
    $before = $questions();
    for ($i = 1; $i < 3600; ++$i) {
        $now = $start->modify("+$i seconds")->format($format);
        assertSameValue(array_replace($links, ['created'=>false]), $scheduler->tick($linksStart->modify("+$i seconds")->format($format)), 'confirmed Bitrix slot');
        assertSameValue(array_replace($facts, ['created'=>false]), $equipment->tick($now), 'confirmed ERP slot');
    }
    assertSameValue(1, $questions() - $before, 'only SHOW STATUS itself queries MariaDB after confirmation');

    $next = '2026-09-15T13:00:00.000000Z';
    $db->begin_transaction();
    try {
        $equipment->tick($next);
        throw new TestFailure('ERP must check the new slot');
    } catch (LogicException $error) {
        assertSameValue('Jobs requires an idle connection.', $error->getMessage(), 'ERP check cannot start');
    } finally {
        $db->rollback();
    }
    assertSameValue(true, $scheduler->tick('2026-09-15T13:30:00.000000Z')['created'], 'Bitrix advances independently');
    assertSameValue(true, $equipment->tick($next)['created'], 'ERP retries unconfirmed slot');
    foreach ([$scheduler, $equipment] as $schedule) {
        $current = $schedule->tick('2026-09-15T17:30:00.000000Z');
        assertSameValue([true, 3], [$current['created'], $current['skippedSlots']], 'jump records missed hours');
        $rewind = $schedule->tick('2026-09-15T15:00:00.000000Z');
        assertSameValue(array_replace($current, ['created'=>false]), $rewind, 'no backfill on rewind');
        $restart = new $schedule($db, $p);
        assertSameValue($rewind, $restart->tick($current['dueAt']), 'restart reads the committed slot');
    }
    assertSameValue(8, (int)$db->query("SELECT COUNT(*) FROM {$p}fm2_jobs")->fetch_column(), 'two initial jobs and three per source');
    echo"PASS: BITRIX-ORDER-DOCUMENT-LINKS-001 hourly schedule\n";
}finally{if($db instanceof mysqli)$db->close();$admin->query("DROP DATABASE IF EXISTS `$name`");$admin->close();}
