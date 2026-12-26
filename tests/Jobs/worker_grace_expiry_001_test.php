<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/app/autoload.php';use FMonitor2\InstallationProcess\JobsSchemaMigration;use FMonitor2\Jobs\{JobWorkerProcess,MariaDbJobQueue};
assertSameValue(true,class_exists(JobWorkerProcess::class),'INTENTIONAL_RED: worker forced-grace lease recovery exists');
function wgeFinish($process,array$pipes):array{foreach([1,2]as$fd)stream_set_blocking($pipes[$fd],false);$out='';$err='';$deadline=microtime(true)+5;$exit=null;do{$out.=stream_get_contents($pipes[1]);$err.=stream_get_contents($pipes[2]);$s=proc_get_status($process);if(!$s['running']){$exit=$s['exitcode'];break;}if(microtime(true)>=$deadline){proc_terminate($process,9);throw new TestFailure('SETUP_FAILURE grace parent timeout');}usleep(10000);}while(true);$out.=stream_get_contents($pipes[1]);$err.=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$closed=proc_close($process);return[$exit!==null&&$exit>=0?$exit:$closed,$out,$err];}
$host=getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1';$port=(int)(getenv('FMONITOR_TEST_DB_PORT')?:23306);$adminUser=getenv('FMONITOR_TEST_DB_ADMIN_USER')?:'root';$adminPassword=getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local';$token=bin2hex(random_bytes(5));$name='t_worker_grace_'.$token;$runtimeUser='grace_'.$token;$runtimePassword='Synthetic-Grace-2026!';$p='grace_';$control=sys_get_temp_dir().'/fm2-worker-grace-'.$token;mkdir($control,0700);$clock="$control/clock";$arrival="$control/arrival";$release="$control/never-release";file_put_contents($clock,'2026-09-09T10:00:00.000000Z');$admin=new mysqli($host,$adminUser,$adminPassword,'',$port);$process=null;
try{$admin->query("CREATE DATABASE `{$name}` DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");$db=new mysqli($host,$adminUser,$adminPassword,$name,$port);JobsSchemaMigration::apply($db,$p);$now='2026-09-09T10:00:00.000000Z';$queue=new MariaDbJobQueue($db,$p,static function()use(&$now):string{return$now;},static fn():string=>str_repeat('f',64),['erp.factory-number.reconcile'=>[1]]);$job=$queue->enqueue(['jobType'=>'erp.factory-number.reconcile','payloadVersion'=>1,'payload'=>['kind'=>'daily','scopeKey'=>str_repeat('a',64),'requestedRevision'=>0],'availableAtUtc'=>$now,'idempotencyKey'=>'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee','actor'=>['type'=>'system','id'=>'grace-test']]);$escaped=$admin->real_escape_string($runtimePassword);$admin->query("CREATE USER `{$runtimeUser}`@'%' IDENTIFIED BY '{$escaped}'");$admin->query("GRANT SELECT,INSERT,UPDATE,DELETE ON `{$name}`.* TO `{$runtimeUser}`@'%'");$env=array_replace(getenv(),['FMONITOR_TEST_DB_HOST'=>$host,'FMONITOR_TEST_DB_PORT'=>(string)$port,'FMONITOR_TEST_DB_NAME'=>$name,'FMONITOR_TEST_DB_USER'=>$runtimeUser,'FMONITOR_TEST_DB_PASSWORD'=>$runtimePassword,'FMONITOR_PROCESS_TABLE_PREFIX'=>$p,'JOBS_CLOCK_FILE'=>$clock,'JOBS_HANDLER_ARRIVAL'=>$arrival,'JOBS_HANDLER_RELEASE'=>$release,'JOBS_GRACE_SECONDS'=>'1']);$process=proc_open([PHP_BINARY,dirname(__DIR__).'/Support/jobs_worker_runtime.php'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2),$env);if(!is_resource($process))throw new TestFailure('SETUP_FAILURE grace worker');$deadline=microtime(true)+5;
    do {
        $ready = is_file($arrival) ? json_decode(file_get_contents($arrival), true) : null;
        if (isset($ready['pid'])) break;
        usleep(10000);
    } while (microtime(true) < $deadline);
    assertSameValue($job['jobId'], $ready['jobId'] ?? null, 'factory reconciliation handler started');
    $handlerPid = $ready['pid'];
    $oldLease = ['jobId'=>$job['jobId'], 'leaseToken'=>$db->query("SELECT lease_token FROM `{$p}fm2_jobs`")->fetch_column()];
    $claim = ['workerId'=>'recovery-worker','batch'=>1];
    // Move the shared test clock only after each renewal commits. No real ERP requests.
    for ($minute = 1; $minute <= 6; $minute++) {
        $now = sprintf('2026-09-09T10:%02d:00.000000Z', $minute);
        file_put_contents($clock.'.next', $now);
        rename($clock.'.next', $clock);
        $deadline = microtime(true) + 2;
        do {
            $expiry = $db->query("SELECT lease_expires_at_utc FROM `{$p}fm2_jobs` WHERE heartbeat_at_utc='$now'")->fetch_column();
            if ($expiry !== false) break;
            usleep(10000);
        } while (microtime(true) < $deadline);
        assertSameValue(sprintf('2026-09-09T10:%02d:00.000000Z', $minute + 5), $expiry, 'live worker extends lease');
        assertSameValue([], $queue->claim($claim), 'no takeover while original handler runs');
    }
    assertSameValue(true, posix_kill($handlerPid, 0), 'same handler alive beyond original lease');
    proc_terminate($process,SIGTERM);[$exit,$out,$err]=wgeFinish($process,$pipes);$process=null;assertSameValue([0,''],[$exit,$err],'parent exits after bounded forced grace');assertSameValue(false,@posix_kill($handlerPid,0),'forced grace reaps handler child');$state=$db->query("SELECT status,attempt,lease_expires_at_utc,result_json FROM `{$p}fm2_jobs` WHERE job_id=".(int)$job['jobId'])->fetch_assoc();assertSameValue(['leased',1,null],[$state['status'],(int)$state['attempt'],$state['result_json']],'forced stop guesses no result and leaves lease');
    $now = '2026-09-09T10:10:59.999999Z';
    assertSameValue([], $queue->claim($claim), 'stop does not release renewed lease early');
    $now = '2026-09-09T10:11:00.000000Z';
    $reclaimed = $queue->claim($claim)[0];
    assertSameValue('stale_lease', $queue->heartbeat($oldLease)['status'], 'old worker cannot extend new lease');
    assertSameValue('stale_lease', $queue->complete($oldLease + ['result'=>[]])['status'], 'old worker cannot settle new lease');
    assertSameValue('completed', $queue->complete(['jobId'=>$job['jobId'],'leaseToken'=>$reclaimed['leaseToken'],'result'=>[]])['status'], 'new worker settles');
    $events = $db->query("SELECT event_type FROM `{$p}fm2_job_events` ORDER BY event_id")->fetch_all(MYSQLI_ASSOC);
    assertSameValue(['created','claimed',...array_fill(0,6,'heartbeat'),'expired','reclaimed','claimed','completed'], array_column($events,'event_type'), 'only one recovery and completion');
    assertSameValue([2,(int)$job['jobId']],[(int)$reclaimed['attempt'],(int)$reclaimed['jobId']],'another worker reclaims only after expiry');echo"PASS: JOBS-WORKER-RUNTIME-001 forced grace expiry and reclaim\n";$db->close();
}finally{if(is_resource($process)){proc_terminate($process,9);proc_close($process);}foreach(glob("$control/*")?:[]as$file)unlink($file);rmdir($control);try{$admin->query("DROP USER IF EXISTS `{$runtimeUser}`@'%'");}catch(Throwable){}try{$admin->query("DROP DATABASE IF EXISTS `{$name}`");}finally{$admin->close();}}
