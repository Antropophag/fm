<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/app/autoload.php';use FMonitor2\InstallationProcess\JobsSchemaMigration;use FMonitor2\Jobs\{JobWorkerProcess,MariaDbJobQueue};
assertSameValue(true,class_exists(JobWorkerProcess::class),'INTENTIONAL_RED: process worker signal/heartbeat runtime exists');
function wsrFinish($process,array$pipes,int$seconds=10):array{foreach([1,2]as$fd)stream_set_blocking($pipes[$fd],false);$out='';$err='';$deadline=microtime(true)+$seconds;$exit=null;do{$out.=stream_get_contents($pipes[1]);$err.=stream_get_contents($pipes[2]);$status=proc_get_status($process);if(!$status['running']){$exit=$status['exitcode'];break;}if(microtime(true)>=$deadline){proc_terminate($process,9);throw new TestFailure('SETUP_FAILURE worker total deadline');}usleep(10000);}while(true);$out.=stream_get_contents($pipes[1]);$err.=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$closed=proc_close($process);return[$exit!==null&&$exit>=0?$exit:$closed,$out,$err];}
$path = sys_get_temp_dir().'/fm2-drain-'.bin2hex(random_bytes(8));
$gate = new \FMonitor2\Jobs\JobDrain($path);
$first = bin2hex(random_bytes(16));
$second = bin2hex(random_bytes(16));
try {
    assertSameValue('waiting', $gate->control('poll', $first), 'request needs an acknowledgement');
    assertSameValue(true, $gate->paused(), 'consumer pauses');
    $gate->control('cancel', $first);
    assertSameValue(false, $gate->paused(), 'cancellation resumes claims');
    assertSameValue('waiting', $gate->control('poll', $second), 'old acknowledgement cannot release new deployment');
    $gate->control('cancel', $first);
    assertSameValue(true, $gate->paused(), 'stale cancellation cannot resume claims');
    file_put_contents($path, $second.':1');
    assertSameValue(false, $gate->paused(), 'lost controller cannot leave a permanent pause');
} finally {
    foreach (glob($path.'*') as $file) unlink($file);
}

foreach ([false, true] as $withDrain) {
$host=getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1';$port=(int)(getenv('FMONITOR_TEST_DB_PORT')?:23306);$adminUser=getenv('FMONITOR_TEST_DB_ADMIN_USER')?:'root';$adminPassword=getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local';$token=bin2hex(random_bytes(5));$name='t_worker_signal_'.$token;$runtimeUser='worker_'.$token;$runtimePassword='Synthetic-Worker-2026!';$p='signal_';$control=sys_get_temp_dir().'/fm2-worker-signal-'.$token;mkdir($control,0700);$clock="$control/clock";$arrival="$control/arrival";$release="$control/release";file_put_contents($clock,'2026-09-09T10:00:00.000000Z');$admin=new mysqli($host,$adminUser,$adminPassword,'',$port);$process=null;
try{$admin->query("CREATE DATABASE `{$name}` DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");$db=new mysqli($host,$adminUser,$adminPassword,$name,$port);JobsSchemaMigration::apply($db,$p);$queue=new MariaDbJobQueue($db,$p,static fn():string=>'2026-09-09T10:00:00.000000Z',static fn():string=>str_repeat('f',64),['test.blocking'=>[1]]);foreach([1,2]as$i)$queue->enqueue(['jobType'=>'test.blocking','payloadVersion'=>1,'payload'=>['ordinal'=>$i],'availableAtUtc'=>'2026-09-09T10:00:00.000000Z','idempotencyKey'=>sprintf('cccccccc-cccc-4ccc-8ccc-%012d',$i),'actor'=>['type'=>'system','id'=>'runtime-test']]);$escaped=$admin->real_escape_string($runtimePassword);$admin->query("CREATE USER `{$runtimeUser}`@'%' IDENTIFIED BY '{$escaped}'");$admin->query("GRANT SELECT,INSERT,UPDATE,DELETE ON `{$name}`.* TO `{$runtimeUser}`@'%'");$env=array_replace(getenv(),['FMONITOR_TEST_DB_HOST'=>$host,'FMONITOR_TEST_DB_PORT'=>(string)$port,'FMONITOR_TEST_DB_NAME'=>$name,'FMONITOR_TEST_DB_USER'=>$runtimeUser,'FMONITOR_TEST_DB_PASSWORD'=>$runtimePassword,'FMONITOR_PROCESS_TABLE_PREFIX'=>$p,'JOBS_CLOCK_FILE'=>$clock,'JOBS_HANDLER_ARRIVAL'=>$arrival,'JOBS_HANDLER_RELEASE'=>$release]);$process=proc_open([PHP_BINARY,dirname(__DIR__).'/Support/jobs_worker_runtime.php'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2),$env);if(!is_resource($process))throw new TestFailure('SETUP_FAILURE worker parent');$deadline=microtime(true)+5;while(!is_file($arrival)&&microtime(true)<$deadline)usleep(10000);assertSameValue(true,is_file($arrival),'separate handler process started');$handler=json_decode(file_get_contents($arrival),true,512,JSON_THROW_ON_ERROR);assertSameValue(true,$handler['pid']!==getmypid(),'handler has separate process identity');
$drain = new \FMonitor2\Jobs\JobDrain("$control/drain");
$owner = bin2hex(random_bytes(16));
if ($withDrain) assertSameValue('waiting', $drain->control('poll', $owner), 'busy handler cannot acknowledge drain');
file_put_contents($clock,'2026-09-09T10:01:00.000000Z',LOCK_EX);$deadline=microtime(true)+3;do{$leased=$db->query("SELECT heartbeat_at_utc,lease_expires_at_utc FROM `{$p}fm2_jobs` WHERE status='leased'")->fetch_assoc();if(($leased['heartbeat_at_utc']??null)==='2026-09-09T10:01:00.000000Z')break;usleep(10000);}while(microtime(true)<$deadline);assertSameValue(['2026-09-09T10:01:00.000000Z','2026-09-09T10:06:00.000000Z'],array_values($leased),'parent heartbeats lease while child blocked');
if ($withDrain) {
assertSameValue('waiting', $drain->control('poll', $owner), 'heartbeat is not readiness to stop');
file_put_contents($release,"go\n",LOCK_EX);
$deadline = microtime(true) + 3;
while ($drain->control('poll', $owner) !== 'idle' && microtime(true) < $deadline) usleep(10000);
assertSameValue('idle', $drain->control('poll', $owner), 'ack after settlement');
usleep(150000);
assertSameValue(['completed','ready'],array_column($db->query("SELECT status FROM `{$p}fm2_jobs` ORDER BY job_id")->fetch_all(MYSQLI_ASSOC),'status'),'drain leaves second job queued');
proc_terminate($process,SIGTERM);
} else {
    proc_terminate($process,SIGTERM);usleep(100000);file_put_contents($release,"go\n",LOCK_EX);
}
[$parentExit,$out,$err]=wsrFinish($process,$pipes);assertSameValue([0,''],[$parentExit,$err],'parent exits and reaps child within bounded grace');$process=null;assertSameValue(['completed','ready'],array_column($db->query("SELECT status FROM `{$p}fm2_jobs` ORDER BY job_id")->fetch_all(MYSQLI_ASSOC),'status'),'signal completes in-flight and stops new claims');assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE USER='".$db->real_escape_string($runtimeUser)."'")->fetch_column(),'worker and handler DB connections reaped');echo"PASS: JOBS-WORKER-RUNTIME-001 real signal/heartbeat process\n";$db->close();
}finally{if(is_resource($process)){proc_terminate($process,9);proc_close($process);}foreach(glob("$control/*")?:[]as$file)unlink($file);rmdir($control);try{$admin->query("DROP USER IF EXISTS `{$runtimeUser}`@'%'");}catch(Throwable){}try{$admin->query("DROP DATABASE IF EXISTS `{$name}`");}finally{$admin->close();}}
}

