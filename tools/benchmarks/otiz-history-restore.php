<?php
declare(strict_types=1);

// Standalone physical restore rehearsal. Owns both disposable containers and one
// random volume; never mounts an existing database or uses a configured host.
require dirname(__DIR__,2).'/tests/bootstrap.php';
require dirname(__DIR__,2).'/tests/Yii2/InspectionFixture.php';
use FMonitor2\Otiz\MariaDbOtizSettlementV2Access;

function historyRun(array $command, array $environment=[], bool $cleanup=false): string
{
    $proc=proc_open($command,[['file','/dev/null','r'],['pipe','w'],['file','/dev/null','w']],$pipes,null,$environment+getenv());
    $out=stream_get_contents($pipes[1]);fclose($pipes[1]);
    if (proc_close($proc)!==0 && !$cleanup) throw new RuntimeException('Failed '.$command[0].' '.$command[1]);
    return trim($out);
}
function historyWait(int $port,string $password): void
{
    $end=microtime(true)+55;
    do {
        usleep(1000000);
        $db=mysqli_init();$db->options(MYSQLI_OPT_CONNECT_TIMEOUT,2);$db->options(MYSQLI_OPT_READ_TIMEOUT,3);
        try {
            if (@$db->real_connect('127.0.0.1','root',$password,'',$port) && $db->query('SELECT 1')->fetch_column()==='1') {
                $db->close();return;
            }
        } catch (mysqli_sql_exception $e) { $code=$e->getCode(); }
    } while (microtime(true)<$end);
    throw new RuntimeException('stand DB timeout: '.($code??0));
}

$root=dirname(__DIR__,2);
$id='history-'.bin2hex(random_bytes(6));
$dir=realpath(sys_get_temp_dir()).'/'.$id;
$volume=$id.'-copy';$original=$id.'-source';$restored=$id.'-restored';
$admin=bin2hex(random_bytes(20));$runtime=bin2hex(random_bytes(20));$import=bin2hex(random_bytes(20));$repair=bin2hex(random_bytes(20));
$image='mariadb:11.4.7-noble';
$run=['docker','run','--rm','--pull=never','-d','-e','MARIADB_ROOT_PASSWORD'];
$dockerEnv=['MARIADB_ROOT_PASSWORD'=>$admin];
$fixture=$yii=null;
mkdir($dir,0700);mkdir($dir.'/v2',0700);mkdir($dir.'/v3',0700);
try {
    historyRun(['docker','volume','create',$volume]);
    historyRun([...$run,'--name',$original,'-p','127.0.0.1::3306','-v',$volume.':/copy',$image],$dockerEnv);
    $port=(int)explode(':',historyRun(['docker','port',$original,'3306/tcp']))[1];
    if ($port<=0) throw new RuntimeException('no private listener');
    historyWait($port,$admin);
    putenv('FMONITOR_TEST_DB_HOST=127.0.0.1');putenv('FMONITOR_TEST_DB_PORT='.$port);putenv('FMONITOR_TEST_DB_ADMIN_PASSWORD='.$admin);
    $fixture=new InspectionFixture($root);$fixture->open();$h=$fixture->http;$db=$h->db;$p=$h->p;$schema=$h->database;
    $csrf=InspectionFixture::csrf($fixture->page());
    foreach (range(28,36) as $item) {
        $op=InspectionFixture::operation(100+$item,$item-28,$item);
        $op['deviceTime']='2026-09-03T10:00:00+03:00';
        InspectionFixture::result($fixture->send($op,$csrf),200,'accepted');
    }
    $op=InspectionFixture::operation(200,9,28);$op['type']='item_installers_changed';$op['installerTabIds']=[7001];
    InspectionFixture::result($fixture->send($op,$csrf),200,'accepted');
    $uuid=$op['clientOperationId'];
    $db->query("REVOKE ALL PRIVILEGES, GRANT OPTION FROM '{$h->dmlUser}'@'%'");
    foreach (['runtime'=>$runtime,'import'=>$import,'repair'=>$repair] as $name=>$value) {
        file_put_contents($dir.'/'.$name,$value);chmod($dir.'/'.$name,0600);
    }
    $env=['FMONITOR_DB_USER'=>'root','FMONITOR_DB_PASSWORD'=>$admin,'FMONITOR_INSPECTION_RUNTIME_USER'=>'web',
        'FMONITOR_INSPECTION_IMPORT_USER'=>'importer','FMONITOR_INSPECTION_OWNER'=>'writer_owner',
        'FMONITOR_INSPECTION_OPERATOR'=>'stand','FMONITOR_INSPECTION_REPAIR_USER'=>'repair',
        'FMONITOR_INSPECTION_AUTHORITY'=>$dir.'/control','FMONITOR_INSPECTION_RUNTIME_PASSWORD_FILE'=>$dir.'/runtime',
        'FMONITOR_INSPECTION_IMPORT_PASSWORD_FILE'=>$dir.'/import','FMONITOR_INSPECTION_REPAIR_PASSWORD_FILE'=>$dir.'/repair',
        'FMONITOR_OTIZ_DISPLAY_DIR'=>$dir.'/v2',
        'FMONITOR_OTIZ_DISPLAY_KEY'=>bin2hex(random_bytes(32)),'FMONITOR_OTIZ_HISTORY_CONTROL'=>$dir.'/control/gate',
        'FMONITOR_OTIZ_HISTORY_DIR'=>$dir.'/v3','FMONITOR_OTIZ_HISTORY_SOURCE'=>'authoritative',
        'FMONITOR_INSPECTION_WRITE_MODE'=>'atomic']+$h->environment();
    $gate=$env['FMONITOR_OTIZ_HISTORY_CONTROL'];
    $manage=static function(string $action,?string $arg=null)use($root,$env,$gate):string {
        if (is_dir($gate)) chmod($gate,0750);
        $args=[PHP_BINARY,$root.'/bin/yii','inspection-history/manage',$action,'#360'];
        if ($arg!==null) $args[]=$arg;
        try { return historyRun([...$args,'--interactive=0'],$env); }
        catch (Throwable $e) { throw new RuntimeException('control '.$action,0,$e); }
        finally { if (is_dir($gate)) chmod($gate,0550); }
    };
    $publish=static fn()=>historyRun([PHP_BINARY,$root.'/bin/yii','otiz-display/prepare','--interactive=0'],$env);
    foreach (['initialize','expand','install','install'] as $action) $manage($action);
    $start=hrtime(true);
    $first=$manage('prepare');
    assertSameValue('1',$publish(),'initial publication');
    $manage('activate',$first);
    echo 'initial prepare + publish + verify ms='.round((hrtime(true)-$start)/1e6,2)."\n";
    date_default_timezone_set('Europe/Moscow');
    foreach ($env as $key=>$value) if (str_starts_with($key,'FMONITOR_OTIZ_') || $key==='FMONITOR_INSPECTION_WRITE_MODE') putenv($key.'='.$value);
    $read=static function(string $expected)use($port,$schema,$runtime,$p):void {
        $yii=new yii\db\Connection(['charset'=>'utf8mb4','dsn'=>"mysql:host=127.0.0.1;port=$port;dbname=$schema",'username'=>'web','password'=>$runtime]);
        try { assertSameValue($expected,(new MariaDbOtizSettlementV2Access($yii,$p))->displayAdmissions([4512])[4512]['decision'],'display'); }
        finally { $yii->close(); }
    };
    $read('allow');
    $file=$dir.'/v3/otiz-display-v3.idx';$old=file_get_contents($file);
    // Capture a physical backup while the original outside-roster correction
    // is committed but the derived version is intentionally unchanged.
    $start=hrtime(true);
    $manage('repair','installers:update');
    $fix=new mysqli('127.0.0.1','repair',$repair,$schema,$port);
    $fix->query("UPDATE {$p}fm2_checklist_operation_installers SET installer_tab_id=7010 WHERE client_operation_id='$uuid'");
    assertSameValue(1,$fix->affected_rows,'changed synthetic attribution');$fix->close();
    $manage('repair','operations:update');
    $fix=new mysqli('127.0.0.1','repair',$repair,$schema,$port);
    $change=$fix->prepare("UPDATE {$p}fm2_checklist_operations SET payload_json=? WHERE client_operation_id=?");
    $change->execute(['{"installerTabIds":[7010]}',$uuid]);
    assertSameValue(1,$change->affected_rows,'consistent synthetic payload');$change->close();$fix->close();
    echo 'two repair windows ms='.round((hrtime(true)-$start)/1e6,2)."\n";
    $start=hrtime(true);
    $manage('restore');
    echo 'close repair + stop for restore ms='.round((hrtime(true)-$start)/1e6,2)."\n";
    historyRun(['docker','exec',$original,'sh','-ec','export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"; mariadb-backup --backup --user=root --target-dir=/copy && mariadb-backup --prepare --target-dir=/copy && chown -R mysql:mysql /copy']);
    $fixture->close();$fixture=null;
    historyRun(['docker','stop',$original]);
    historyRun([...$run,'--name',$restored,'-p',"127.0.0.1:$port:3306",'-v',$volume.':/var/lib/mysql',$image],$dockerEnv);
    historyWait($port,$admin);
    $restoredDb=new mysqli('127.0.0.1','root',$admin,$schema,$port);
    assertSameValue([$first,'0'],$restoredDb->query("SELECT LOWER(HEX(generation)),history_version FROM {$p}fm2_checklist_generation CROSS JOIN {$p}fm2_checklist_revisions")->fetch_row(),'old marker and counter physically restored');
    $manage('resume');$read('blocked');
    $next=$manage('prepare');assertSameValue(false,$next===$first,'new external cycle');
    assertSameValue('1',$publish(),'new publication');
    file_put_contents($file,$old);
    $rejected=false;
    try { $manage('activate',$next); } catch (RuntimeException) { $rejected=true; }
    assertSameValue(true,$rejected,'old file cannot pass activation');
    assertSameValue('off',json_decode(file_get_contents($gate.'/state.json'),true,flags:JSON_THROW_ON_ERROR)['phase'],'failed activation closed');
    $manage('resume');$read('blocked');
    $last=$manage('prepare');
    assertSameValue('1',$publish(),'rebuild after refusal');$manage('activate',$last);
    $read('blocked');file_put_contents($file,$old);$read('blocked');
    $manage('resume');putenv('FMONITOR_OTIZ_HISTORY_CONTROL');$read('blocked');
    unset($env['FMONITOR_OTIZ_HISTORY_CONTROL']);
    historyRun([PHP_BINARY,$root.'/bin/yii','otiz-display/prepare','--interactive=0'],$env);
    $read('blocked');
    $manage('rollback');
    assertSameValue(10,(int)$restoredDb->query("SELECT COUNT(*) FROM {$p}fm2_checklist_operations")->fetch_column(),'all operations preserved');
    echo "PASS physical backup, old allow with matching source and version, fresh activation, fallback and downgrade\n";
} finally {
    try { $fixture?->close(); } catch (Throwable) {}
    foreach ([$original,$restored] as $container) historyRun(['docker','rm','-f',$container],[],true);
    historyRun(['docker','volume','rm',$volume],[],true);
    foreach ([$dir.'/control/gate',$dir.'/control',$dir.'/v3',$dir.'/v2',$dir] as $path) {
        if (!is_dir($path)) continue;
        chmod($path,0700);foreach (glob($path.'/*') as $file) unlink($file);rmdir($path);
    }
}
