<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/app/autoload.php';
use FMonitor2\InstallationProcess\JobsSchemaMigration;use FMonitor2\Jobs\MariaDbJobQueue;
function jcliRun(string$file,array$args,array$env,string$cwd):array{$p=[];$r=proc_open([PHP_BINARY,$file,...$args],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$p,$cwd,$env);if(!is_resource($r))throw new TestFailure('SETUP_FAILURE cli');foreach($p as$q)stream_set_blocking($q,false);$o='';$e='';$end=microtime(true)+10;$x=null;do{$o.=stream_get_contents($p[1]);$e.=stream_get_contents($p[2]);$s=proc_get_status($r);if(!$s['running']){$x=$s['exitcode'];break;}if(microtime(true)>=$end){proc_terminate($r,9);throw new TestFailure('SETUP_FAILURE cli timeout');}usleep(10000);}while(true);$o.=stream_get_contents($p[1]);$e.=stream_get_contents($p[2]);foreach($p as$q)fclose($q);$c=proc_close($r);return[$x!==null&&$x>=0?$x:$c,trim($o),$e];}

function checkLegacyChecklistRuntimeFile(string $root): void
{
    $dir = sys_get_temp_dir().'/fmonitor-checklist-config-'.bin2hex(random_bytes(6));
    if (!mkdir($dir,0700)) {
        throw new TestFailure('SETUP_FAILURE checklist configuration fixture directory');
    }

    $config = $dir.'/legacy-checklist.json';
    $link = $dir.'/legacy-link.json';
    $secretFile = $dir.'/password';
    $probe = $dir.'/probe.php';
    $secret = 'fixture-source-password-do-not-print';
    try {
        file_put_contents($secretFile,$secret);
        chmod($secretFile,0600);
        file_put_contents($probe, <<<'PHP'
<?php
require getcwd().'/app/autoload.php';

use FMonitor2\Jobs\JobsRuntimeConfiguration;

$config = JobsRuntimeConfiguration::fromEnvironment();
$result = ['jobPort'=>$config->port(),'enabled'=>$config->legacyChecklistSyncEnabled()];
if ($result['enabled'] && $argv[2]==='worker') {
    $source = $config->legacyChecklistSource();
    $result['passwordMatches'] = $source['password']===trim(file_get_contents($argv[1]));
    unset($source['password']);
    ksort($source);
    $result['source'] = $source;
}
echo json_encode($result,JSON_THROW_ON_ERROR);
PHP);
        $env = [
            'FMONITOR_DB_HOST'=>'127.0.0.1',
            'FMONITOR_DB_PORT'=>'3306',
            'FMONITOR_DB_NAME'=>'jobs',
            'FMONITOR_DB_USER'=>'worker',
            'FMONITOR_DB_PASSWORD'=>'synthetic-runtime-password',
            'FMONITOR_PROCESS_TABLE_PREFIX'=>'jp_',
            'FMONITOR_LEGACY_CHECKLIST_RUNTIME_CONFIG_FILE'=>$config,
        ];
        $inspect = static function (array $env, string $mode='worker') use ($probe,$secretFile,$secret,$root): array {
            [$exit,$out,$err] = jcliRun($probe,[$secretFile,$mode],$env,$root);
            assertSameValue(false,str_contains($out.$err,$secret),'checklist source credentials stay out of process diagnostics');
            assertSameValue([0,''],[$exit,$err],'invalid optional checklist configuration must leave the jobs runtime available');
            return json_decode($out,true,flags:JSON_THROW_ON_ERROR);
        };
        $disabled = ['jobPort'=>3306,'enabled'=>false];
        assertSameValue($disabled,$inspect($env),'missing optional checklist file leaves sync disabled');

        $document = [
            'enabled'=>true,'host'=>'source.example','port'=>3306,'database'=>'legacy',
            'user'=>'reader','prefix'=>'fm_','passwordFile'=>$secretFile,
        ];
        file_put_contents($config,json_encode($document,JSON_THROW_ON_ERROR));
        chmod($config,0600);
        $enabled = ['jobPort'=>3306,'enabled'=>true,'passwordMatches'=>true,'source'=>[
            'database'=>'legacy','host'=>'source.example','port'=>3306,'prefix'=>'fm_','user'=>'reader',
        ]];
        assertSameValue($enabled,$inspect($env),'INTENDED_RED private checklist config enables scheduler and provides the worker source');

        $missingPassword = array_replace($document,['passwordFile'=>$dir.'/unprovisioned-password']);
        file_put_contents($config,json_encode($missingPassword,JSON_THROW_ON_ERROR));
        assertSameValue(['jobPort'=>3306,'enabled'=>true],$inspect($env,'scheduler'),
            'scheduler enablement validates config without opening the password file');

        $invalidDocuments = [
            'missing database'=>array_diff_key($document,['database'=>true]),
            'out of range port'=>array_replace($document,['port'=>65536]),
            'string port'=>array_replace($document,['port'=>'3306']),
            'invalid prefix'=>array_replace($document,['prefix'=>'fm.invalid']),
            'relative password path'=>array_replace($document,['passwordFile'=>'password']),
        ];
        foreach ($invalidDocuments as $name=>$invalid) {
            file_put_contents($config,json_encode($invalid,JSON_THROW_ON_ERROR));
            assertSameValue($disabled,$inspect($env,'scheduler'),'enabled JSON fails closed with '.$name);
        }
        file_put_contents($config,json_encode($document,JSON_THROW_ON_ERROR));

        $explicit = $env + [
            'FMONITOR_LEGACY_CHECKLIST_SYNC_ENABLED'=>'1',
            'FMONITOR_LEGACY_CHECKLIST_SOURCE_HOST'=>'source.example',
            'FMONITOR_LEGACY_CHECKLIST_SOURCE_PORT'=>'3306',
            'FMONITOR_LEGACY_CHECKLIST_SOURCE_NAME'=>'legacy',
            'FMONITOR_LEGACY_CHECKLIST_SOURCE_USER'=>'reader',
            'FMONITOR_LEGACY_CHECKLIST_SOURCE_TABLE_PREFIX'=>'fm_',
            'FMONITOR_LEGACY_CHECKLIST_SOURCE_PASSWORD_FILE'=>$secretFile,
        ];
        unset($explicit['FMONITOR_LEGACY_CHECKLIST_RUNTIME_CONFIG_FILE']);
        assertSameValue($enabled,$inspect($explicit),'explicit checklist environment remains supported');

        symlink($config,$link);
        assertSameValue($disabled,$inspect(array_replace($env,['FMONITOR_LEGACY_CHECKLIST_RUNTIME_CONFIG_FILE'=>$link])),
            'checklist config symlink fails closed');
        file_put_contents($config,json_encode(array_replace($document,['enabled'=>false]),JSON_THROW_ON_ERROR));
        assertSameValue($disabled,$inspect($env),'disabled checklist file leaves sync off');
        file_put_contents($config,'{"password":"'.$secret.'",BROKEN');
        assertSameValue($disabled,$inspect($env),'malformed checklist file fails closed without disabling other jobs');

        $compose = file($root.'/deploy/production/compose.yaml',FILE_IGNORE_NEW_LINES);
        $service = null;
        $wiring = [];
        $mount = false;
        $appMerge = [];
        $volumeOverride = [];
        $block = null;
        foreach ($compose as $line) {
            if (preg_match('/^\S/',$line)===1) {
                $block = $line;
                $service = null;
            }
            if ($block==='x-app: &app' && $line==='    - secrets:/run/fmonitor-secrets') {
                $mount = true;
            }
            if ($line==='    <<: *app') {
                $appMerge[$service] = true;
            }
            if ($line==='    volumes:') {
                $volumeOverride[$service] = true;
            }
            if (preg_match('/^  ([a-z0-9-]+):\s*$/D',$line,$match)===1) {
                $service = $match[1];
            }
            if (preg_match('/^\s*FMONITOR_LEGACY_CHECKLIST_RUNTIME_CONFIG_FILE:\s*(\S+)\s*$/D',$line,$match)===1) {
                $wiring[$service] = trim($match[1],"'\"");
            }
        }
        ksort($wiring);
        assertSameValue([
            'jobs-scheduler'=>'/run/fmonitor-secrets/legacy-checklist.json',
            'jobs-worker'=>'/run/fmonitor-secrets/legacy-checklist.json',
        ],$wiring,'production routes the private checklist config to the two jobs services');
        assertSameValue(true,$mount,'shared application volumes mount the existing runtime secrets store');
        foreach (array_keys($wiring) as $service) {
            assertSameValue([true,false],[isset($appMerge[$service]),isset($volumeOverride[$service])],
                $service.' inherits the application volumes without replacing them');
        }
    } finally {
        foreach ([$probe,$link,$config,$secretFile] as $path) {
            if (is_file($path) || is_link($path)) {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}

checkLegacyChecklistRuntimeFile(dirname(__DIR__,2));

$root=dirname(__DIR__,2);$cli=$root.'/bin/fmonitor2-jobs.php';assertSameValue(true,is_file($cli),'INTENTIONAL_RED: public Jobs CLI exists');$host=getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1';$port=(int)(getenv('FMONITOR_TEST_DB_PORT')?:23306);$user=getenv('FMONITOR_TEST_DB_ADMIN_USER')?:'root';$password=getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local';$name='t_jobs_runtime_'.bin2hex(random_bytes(5));$runtime='runtime_'.bin2hex(random_bytes(4));$runtimePassword='Runtime-Cli-2026!';$p='runtime_';$admin=new mysqli($host,$user,$password,'',$port);$admin->query("CREATE DATABASE `{$name}` DEFAULT CHARSET=utf8mb4");$db=new mysqli($host,$user,$password,$name,$port);
try{JobsSchemaMigration::apply($db,$p);$escaped=$admin->real_escape_string($runtimePassword);$admin->query("CREATE USER `{$runtime}`@'%' IDENTIFIED BY '{$escaped}'");$admin->query("GRANT SELECT,INSERT,UPDATE,DELETE ON `{$name}`.* TO `{$runtime}`@'%'");$env=array_replace(getenv(),['FMONITOR_DB_HOST'=>$host,'FMONITOR_DB_PORT'=>(string)$port,'FMONITOR_DB_NAME'=>$name,'FMONITOR_DB_USER'=>$runtime,'FMONITOR_DB_PASSWORD'=>$runtimePassword,'FMONITOR_PROCESS_TABLE_PREFIX'=>$p,'FMONITOR_SESSION_INSTANCE'=>'runtime-test','FMONITOR_ERP_HOST'=>'erp.example.invalid','FMONITOR_ERP_SERVER_CERTIFICATE_FILE'=>dirname(__DIR__).'/fixtures/erp-server-certificate.pem','FMONITOR_ERP_DATABASE'=>'1c-erp','FMONITOR_ERP_USER'=>'reader','FMONITOR_ERP_PASSWORD'=>'synthetic-password','FMONITOR_ERP_EQUIPMENT_FACTS_HMAC_KEY'=>str_repeat('h',40),'FMONITOR_ERP_EQUIPMENT_FACTS_TIMEOUT_SECONDS'=>'7','FMONITOR_ERP_EQUIPMENT_FACTS_MAX_ROWS'=>'500','FMONITOR_ERP_EQUIPMENT_FACTS_CHUNK_SIZE'=>'100']);
[$x,$out,$err]=jcliRun($cli,['schedule-once','--now-utc','2026-09-09T07:07:00.000000Z'],$env,$root);$scheduled=json_decode($out,true,512,JSON_THROW_ON_ERROR);assertSameValue([0,'',['slot','dueAt','created','jobId','skippedSlots']],[$x,$err,array_keys($scheduled)],'schedule-once exact public JSON');
$scheduledLease=(new MariaDbJobQueue($db,$p,static fn():string=>'2026-09-09T07:07:00.000000Z',static fn():string=>str_repeat('c',64),['workforce.sync'=>[1]]))->claim(['workerId'=>'setup','batch'=>1])[0];(new MariaDbJobQueue($db,$p,static fn():string=>'2026-09-09T07:07:00.000000Z',static fn():string=>str_repeat('c',64),['workforce.sync'=>[1]]))->complete(['jobId'=>$scheduledLease['jobId'],'leaseToken'=>$scheduledLease['leaseToken'],'result'=>['fixture'=>true]]);$liveNow=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');$db->query("INSERT INTO `{$p}fm2_worker_heartbeats` VALUES('worker:runtime-test','{$liveNow}'),('scheduler:runtime-test','{$liveNow}')");[$x,$out,$err]=jcliRun($cli,['health'],$env,$root);assertSameValue([0,true,''],[$x,json_decode($out,true,512,JSON_THROW_ON_ERROR)['ok'],$err],'healthy CLI exit0');$db->query("UPDATE `{$p}fm2_worker_heartbeats` SET observed_at_utc='2026-09-09T06:00:00.000000Z'");[$x,$out,$err]=jcliRun($cli,['health'],$env,$root);assertSameValue([70,'',['ok','reasons','counters','oldestReadyAtUtc','workerHeartbeatAtUtc','schedulerHeartbeatAtUtc'],false],[$x,$err,array_keys(json_decode($out,true,512,JSON_THROW_ON_ERROR)),json_decode($out,true,512,JSON_THROW_ON_ERROR)['ok']],'unhealthy CLI closed JSON exit70');
$queue=new MariaDbJobQueue($db,$p,static fn():string=>'2026-09-09T08:00:00.000000Z',static fn():string=>str_repeat('a',64),['test.dead'=>[1]]);$job=$queue->enqueue(['jobType'=>'test.dead','payloadVersion'=>1,'payload'=>['private'=>'hidden'],'availableAtUtc'=>'2026-09-09T08:00:00.000000Z','idempotencyKey'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','actor'=>['type'=>'system','id'=>'test']]);$lease=$queue->claim(['workerId'=>'fixture','batch'=>1])[0];$queue->fail(['jobId'=>$job['jobId'],'leaseToken'=>$lease['leaseToken'],'failureCode'=>'FIXTURE','retryable'=>false]);[$x,$out,$err]=jcliRun($cli,['list-failed','--page','1','--limit','1'],$env,$root);assertSameValue([0,'',['items','total','page','pages','limit'],1],[$x,$err,array_keys(json_decode($out,true,512,JSON_THROW_ON_ERROR)),json_decode($out,true,512,JSON_THROW_ON_ERROR)['total']],'fixed-authority list closed CLI');[$x,$out,$err]=jcliRun($cli,['retry','--job-id',(string)$job['jobId'],'--operation-id','bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb','--now-utc','2026-09-09T08:01:00.000000Z'],$env,$root);assertSameValue([0,'',['status','jobId'],'created'],[$x,$err,array_keys(json_decode($out,true,512,JSON_THROW_ON_ERROR)),json_decode($out,true,512,JSON_THROW_ON_ERROR)['status']],'fixed-authority retry closed CLI');
$before=$db->query("SELECT * FROM `{$p}fm2_jobs` ORDER BY job_id")->fetch_all(MYSQLI_ASSOC);foreach([['unknown'],['retry','--authority','admin'],['health','--extra','x']]as$args){[$x,$out,$err]=jcliRun($cli,$args,$env,$root);assertSameValue([64,'',['ok'=>false,'error'=>'CONFIGURATION_INVALID']],[$x,$err,json_decode($out,true,512,JSON_THROW_ON_ERROR)],'invalid invocation closed failure');} $missing=$env;unset($missing['FMONITOR_DB_PASSWORD']);putenv('FMONITOR_DB_PASSWORD=PARENT_POISON_MUST_NOT_BE_INHERITED');[$x,$out,$err]=jcliRun($cli,['health'],$missing,$root);putenv('FMONITOR_DB_PASSWORD');assertSameValue([64,'',['ok'=>false,'error'=>'CONFIGURATION_INVALID']],[$x,$err,json_decode($out,true,512,JSON_THROW_ON_ERROR)],'missing config closed failure despite parent poison');assertSameValue($before,$db->query("SELECT * FROM `{$p}fm2_jobs` ORDER BY job_id")->fetch_all(MYSQLI_ASSOC),'invalid invocations do not mutate jobs');echo "PASS: JOBS-RUNTIME-WIRING-001 public CLI matrix\n";
}finally{$db->close();try{$admin->query("DROP USER IF EXISTS `{$runtime}`@'%'");}catch(Throwable){}$admin->query("DROP DATABASE IF EXISTS `{$name}`");$admin->close();}
