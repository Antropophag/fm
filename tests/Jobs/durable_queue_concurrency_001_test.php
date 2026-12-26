<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/app/autoload.php';
use FMonitor2\InstallationProcess\JobsSchemaMigration;use FMonitor2\Jobs\MariaDbJobQueue;
assertSameValue(true,class_exists(MariaDbJobQueue::class)&&class_exists(JobsSchemaMigration::class),'INTENTIONAL_RED: durable queue concurrency seam exists');
$host=getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1';$port=(int)(getenv('FMONITOR_TEST_DB_PORT')?:23306);$user=getenv('FMONITOR_TEST_DB_ADMIN_USER')?:'root';$password=getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local';$name='t_job_race_'.bin2hex(random_bytes(5));$admin=new mysqli($host,$user,$password,'',$port);$admin->query("CREATE DATABASE `{$name}` DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");$db=new mysqli($host,$user,$password,$name,$port);$p='race_';$barrier=sys_get_temp_dir().'/fm2-job-race-'.bin2hex(random_bytes(6));mkdir($barrier,0700);$children=[];
try{JobsSchemaMigration::apply($db,$p);$queue=new MariaDbJobQueue($db,$p,static fn():string=>'2026-09-09T10:00:00.000000Z',static fn():string=>str_repeat('a',64),['test.echo'=>[1]]);$job=$queue->enqueue(['jobType'=>'test.echo','payloadVersion'=>1,'payload'=>['value'=>'race'],'availableAtUtc'=>'2026-09-09T10:00:00.000000Z','idempotencyKey'=>'99999999-9999-4999-8999-999999999999','actor'=>['type'=>'system','id'=>'race']]);
    $producer = new MariaDbJobQueue($db, $p, static fn()=>'2026-09-09T10:00:00.000000Z', registry: ['outbox.dispatch'=>[1]]);
    $mail = $producer->enqueue([
        'jobType'=>'outbox.dispatch', 'payloadVersion'=>1, 'payload'=>['intentId'=>1],
        'availableAtUtc'=>'2026-09-09T10:00:00.000000Z', 'idempotencyKey'=>'55555555-5555-4555-8555-555555555555',
        'actor'=>['type'=>'system','id'=>'race'],
    ]);
    $db->begin_transaction();
    $db->query("SELECT job_id FROM `{$p}fm2_jobs` ORDER BY job_id FOR UPDATE");
    foreach ([1=>'non-mail', 2=>'non-mail', 3=>'mail'] as $i=>$role) {
        $arrival="$barrier/arrival-$i";
        $cmd=[PHP_BINARY,dirname(__DIR__).'/Support/jobs_claim_worker.php',$name,$p,"worker-$i",$arrival,"$barrier/release",str_repeat((string)$i,64),$role];
        $process=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2),array_replace(getenv(),['FMONITOR_TEST_DB_ADMIN_PASSWORD'=>$password]));if(!is_resource($process))throw new TestFailure('SETUP_FAILURE claim worker');$children[]=[$process,$pipes,$arrival];}
    $deadline=microtime(true)+5;
    foreach ($children as [$process, $pipes, $arrival]) {
        while (!is_file($arrival) && microtime(true)<$deadline) usleep(1000);
        assertSameValue(true, is_file($arrival) && proc_get_status($process)['running'], 'each worker reaches the barrier');
    }
    file_put_contents("$barrier/release","go\n",LOCK_EX);
    usleep(100000);
    foreach ($children as [$process]) assertSameValue(true,proc_get_status($process)['running'],'claims wait on held ready rows');
    $db->commit();
    $buffers=array_fill(0,count($children),['out'=>'','err'=>'','exit'=>null]);foreach($children as[, $pipes])foreach([1,2]as$fd)stream_set_blocking($pipes[$fd],false);$deadline=microtime(true)+10;do{$running=false;foreach($children as$i=>[$process,$pipes]){$buffers[$i]['out'].=stream_get_contents($pipes[1]);$buffers[$i]['err'].=stream_get_contents($pipes[2]);$status=proc_get_status($process);if($status['running'])$running=true;elseif($buffers[$i]['exit']===null)$buffers[$i]['exit']=$status['exitcode'];}if(!$running)break;if(microtime(true)>=$deadline){foreach($children as[$process])if(proc_get_status($process)['running'])proc_terminate($process,9);throw new TestFailure('SETUP_FAILURE bounded claim children timeout');}usleep(10000);}while(true);$results=[];foreach($children as$i=>[$process,$pipes]){$buffers[$i]['out'].=stream_get_contents($pipes[1]);$buffers[$i]['err'].=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$closed=proc_close($process);$exit=$buffers[$i]['exit']??$closed;assertSameValue([0,''],[$exit,$buffers[$i]['err']],'bounded claim child');$results[]=json_decode(trim($buffers[$i]['out']),true,512,JSON_THROW_ON_ERROR);}
    $mailResult = array_pop($results);
    assertSameValue([$mail['jobId']], array_column($mailResult, 'jobId'), 'mail worker claims only dispatch during race');
    $counts=array_map('count',$results);$sorted=$counts;sort($sorted);assertSameValue([0,1],$sorted,'two simultaneous claims return the one job exactly once');$winner=$results[array_search(1,$counts,true)][0];assertSameValue((int)$job['jobId'],(int)$winner['jobId'],'winner owns exact queued job');assertSameValue(1,(int)$db->query("SELECT COUNT(*)n FROM `{$p}fm2_job_events` WHERE job_id=".(int)$job['jobId']." AND event_type='claimed'")->fetch_assoc()['n'],'race persists one claim event');echo"PASS: DURABLE-BACKGROUND-JOBS-001 bounded MariaDB claim race\n";
}finally{foreach($children as[$process,$pipes])if(is_resource($process)){proc_terminate($process,9);proc_close($process);}foreach(glob("$barrier/*")?:[]as$file)unlink($file);rmdir($barrier);$db->close();$admin->query("DROP DATABASE IF EXISTS `{$name}`");$admin->close();}
