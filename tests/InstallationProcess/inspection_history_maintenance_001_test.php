<?php
declare(strict_types=1);

use FMonitor2\InstallationProcess\{InspectionHistoryAccountSchemaMigration as Accounts,InspectionHistoryControl,
    InspectionHistoryMaintenanceSchemaMigration as Maintenance,InspectionHistoryVersionSchemaMigration as History};
use FMonitor2\Otiz\{MariaDbOtizDisplayPreparation,MariaDbOtizSettlementV2Access,OtizDisplayProjection,OtizHistoryEpoch,OtizHistoryLease};

require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';

/** Break only the external audit after a real MariaDB unlock, never alter SQL or its result. */
final class LostInspectionAudit extends mysqli
{
    public string $afterUnlock;
    public string $audit;
    public function query(string $query, int $result_mode=MYSQLI_STORE_RESULT):mysqli_result|bool
    {
        $result=parent::query($query,$result_mode);
        if ($query===$this->afterUnlock) rename($this->audit,$this->audit.'.lost');
        return $result;
    }
}
// Separate process: deliver SIGKILL after the selected real database boundary.
// No finally block, connection cleanup or controller compensation runs in it.
if (($argv[1]??null)==='interrupt') {
    $settings=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
    $child=new class($settings['host'],'root',getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local',
        $settings['schema'],$settings['port']) extends mysqli {
        public string $boundary;
        public function query(string $query,int $result_mode=MYSQLI_STORE_RESULT):mysqli_result|bool {
            $result=parent::query($query,$result_mode);
            if (str_starts_with($query,$this->boundary)) posix_kill(getmypid(),SIGKILL);
            return $result;
        }
    };
    $child->set_charset('utf8mb4');$child->boundary=$settings['boundary'];
    $authority=new InspectionHistoryControl($settings['root'],'authoritative','operator');
    $command=new Maintenance($child,$settings['p'],$settings['p'],$settings['names'],$settings['repair'],$authority);
    $reader=new yii\db\Connection(['charset'=>'utf8mb4','dsn'=>"mysql:host={$settings['host']};port={$settings['port']};dbname={$settings['schema']}",
        'username'=>'root','password'=>getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local']);
    $command->run($settings['action'],'#360',$settings['token'],verification:new MariaDbOtizDisplayPreparation($reader,$settings['p']),permission:'installers:delete');
    throw new TestFailure('interruption boundary not reached');
}
$f=new InspectionFixture(dirname(__DIR__,2));
$h=$f->http;$db=$h->db;$p=$h->p;$schema=$h->database;
$env=$h->environment();
$tag=bin2hex(random_bytes(6));
$names=['runtime'=>'web_'.$tag,'import'=>'import_'.$tag,'owner'=>'owner_'.$tag];
$passwords=['runtime'=>bin2hex(random_bytes(20)),'import'=>bin2hex(random_bytes(20))];
$repair='repair_'.$tag;$secret=bin2hex(random_bytes(20));
$dir=realpath(sys_get_temp_dir()).'/history-maintenance-'.$tag;
mkdir($dir,0700);mkdir($dir.'/index',0700);
$root=$dir.'/authority';
$gate=$root.'/gate';
$control=new InspectionHistoryControl($root,'authoritative','operator');
$connect=static fn(string $user,string $pass)=>new mysqli($env['FMONITOR_DB_HOST'],$user,$pass,$schema,(int)$env['FMONITOR_DB_PORT']);
$denied=static function(string $message,Closure $operation):void {
    try { $operation(); } catch (RuntimeException $error) { assertSameValue($message,$error->getMessage(),'denial');return; }
    throw new TestFailure('allowed: '.$message);
};
$phase=static fn()=>json_decode(file_get_contents($gate.'/state.json'),true,flags:JSON_THROW_ON_ERROR)['phase'];
$connection=null;
try {
    $f->open();$csrf=InspectionFixture::csrf($f->page());
    foreach (range(28,36) as $item) {
        $operation=InspectionFixture::operation($item,$item-28,$item);
        $operation['deviceTime']='2026-09-03T10:00:00+03:00';
        InspectionFixture::result($f->send($operation,$csrf),200,'accepted');
    }
    $control->initialize();
    $denied('OTIZ_CONTROL_EXISTS',fn()=>$control->initialize());
    putenv('FMONITOR_OTIZ_DISPLAY_KEY='.bin2hex(random_bytes(32)));
    putenv('FMONITOR_OTIZ_HISTORY_CONTROL='.$gate);
    putenv('FMONITOR_OTIZ_HISTORY_DIR='.$dir.'/index');
    putenv('FMONITOR_OTIZ_HISTORY_SOURCE=authoritative');
    putenv('FMONITOR_INSPECTION_WRITE_MODE=atomic');
    History::apply($db,$p);
    $direct=static function()use($env,$h,$names,$repair,$root):int {
        $process=proc_open([PHP_BINARY,dirname(__DIR__,2).'/bin/yii','inspection-history/manage','rollback','#360','--interactive=0'],
            [0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$pipes,null,[
                'FMONITOR_INSPECTION_WRITE_MODE'=>'direct','FMONITOR_DB_USER'=>'root',
                'FMONITOR_DB_PASSWORD'=>getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local',
                'FMONITOR_INSPECTION_RUNTIME_USER'=>$h->dmlUser,'FMONITOR_INSPECTION_IMPORT_USER'=>$names['import'],
                'FMONITOR_INSPECTION_OWNER'=>$names['owner'],'FMONITOR_INSPECTION_REPAIR_USER'=>$repair,
                'FMONITOR_INSPECTION_AUTHORITY'=>$root,'FMONITOR_INSPECTION_OPERATOR'=>'operator',
                'FMONITOR_OTIZ_HISTORY_SOURCE'=>'authoritative',
            ]+$env);
        return proc_close($process);
    };
    $beforeExpandRollback=$h->rows('fm2_checklist_operations');
    $oldGrants=static fn()=>$db->query("SHOW GRANTS FOR '{$h->dmlUser}'@'%'")->fetch_all();
    $oldProfile=$oldGrants();
    assertSameValue(0,$direct(),'direct rollback after expand without new logins');
    assertSameValue(0,$direct(),'repeat completed direct rollback');
    assertSameValue([$beforeExpandRollback,$oldProfile,'off'],[$h->rows('fm2_checklist_operations'),$oldGrants(),$phase()],'direct rollback preserves original access and history');
    assertSameValue(false,array_key_exists('history_version',$h->rows('fm2_checklist_revisions')[0]),'direct rollback restores old form');
    assertSameValue(['applied'=>true],History::apply($db,$p),'fresh expansion');
    $beforeInstall=new Maintenance($db,$p,$p,['runtime'=>$h->dmlUser]+$names,$repair,$control);
    $rollbackDirect=static fn()=>$beforeInstall->run('rollback','#360',directRollback:true);
    $client=$connect($h->dmlUser,$h->dmlPassword);
    $denied('OTIZ_PROFILE_MISMATCH',$rollbackDirect);
    $client->close();
    $db->query("CREATE USER '$repair'@'%' ACCOUNT LOCK");
    $denied('OTIZ_PROFILE_MISMATCH',$rollbackDirect);
    $db->query("DROP USER '$repair'@'%'");
    assertSameValue($oldProfile,$oldGrants(),'partial install cannot change old login');
    $db->query("DROP TABLE `{$p}fm2_checklist_generation`");
    assertSameValue(0,$direct(),'direct rollback resumes after dropping marker');
    assertSameValue(['applied'=>true],History::apply($db,$p),'expand after interrupted downgrade');
    assertSameValue(true,Accounts::install($db,$p,$p,$names,$passwords),'profiles');
    $db->query("CREATE USER '$repair'@'%' IDENTIFIED BY '$secret' ACCOUNT LOCK");
    $maintenance=new Maintenance($db,$p,$p,$names,$repair,$control);
    $web=$connect($names['runtime'],$passwords['runtime']);
    $denied('OTIZ_MAINTENANCE_UNAUTHORIZED',fn()=>new Maintenance($web,$p,$p,$names,$repair,$control));
    $web->begin_transaction();
    $web->query("UPDATE {$p}fm2_installation_cases SET lock_version=999 WHERE id=6101");
    $denied('OTIZ_PROFILE_MISMATCH',fn()=>$maintenance->run('prepare','#360'));
    assertSameValue('off',$phase(),'unmanaged old profile');
    assertSameValue(false,(int)$db->query("SELECT lock_version FROM {$p}fm2_installation_cases WHERE id=6101")->fetch_column()===999,'old transaction rolled back');
    $oldSession=new mysqli($env['FMONITOR_DB_HOST'],$h->dmlUser,$h->dmlPassword,'',(int)$env['FMONITOR_DB_PORT']);
    $db->query("REVOKE ALL PRIVILEGES, GRANT OPTION FROM '{$h->dmlUser}'@'%'");
    $denied('OTIZ_PROFILE_MISMATCH',fn()=>$maintenance->run('prepare','#360'));
    assertSameValue('off',$phase(),'unmanaged session without selected database still blocks preparation');
    $oldSession->close();
    $connection=new yii\db\Connection(['charset'=>'utf8mb4','dsn'=>"mysql:host={$env['FMONITOR_DB_HOST']};port={$env['FMONITOR_DB_PORT']};dbname=$schema",
        'username'=>'root','password'=>getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local']);
    $build=new MariaDbOtizDisplayPreparation($connection,$p);
    $access=new MariaDbOtizSettlementV2Access($connection,$p);
    $prepare=static function()use($maintenance,$build):array {
        $generation=$maintenance->run('prepare','#360');
        $projection=OtizDisplayProjection::configured(new OtizHistoryEpoch('authoritative',$generation));
        $build->run($projection);
        return [$generation,$projection];
    };
    $activate=static fn(string $id)=>$maintenance->run('activate','#360',$id,verification:$build);
    [$first,$projection]=$prepare();
    assertSameValue('preparing',$phase(),'publisher only');
    $entries=$projection->read([4512]);
    assertSameValue('allow',$entries[4512]['result']['decision'],'known original');
    $original=file_get_contents($dir.'/index/otiz-display-v3.idx');
    $activate($first);
    $denied('OTIZ_STALE_ACTIVATION',fn()=>$activate($first));
    $openRepair=static fn(int $timeout=5000)=>$maintenance->run('repair','#360',timeoutMs:$timeout,permission:'installers:delete');
    foreach ([false,true] as $publisher) {
        chmod($gate,0550); // emulate read-only runtime mount, not the controller mount
        $lease=OtizHistoryLease::acquire($publisher);
        assertSameValue($first,$lease?->epoch->generation,'lease before snapshot or replacement');
        chmod($gate,0750);
        $denied('OTIZ_DRAIN_TIMEOUT',fn()=>$openRepair(25));
        assertSameValue('off',$phase(),'timeout closes admission');
        $lease->release();
        try { $connect($repair,$secret);throw new TestFailure('repair exposed before drain'); }
        catch (mysqli_sql_exception $e) { assertSameValue(4151,$e->getCode(),'locked repair'); }
        [$first,$projection]=$prepare();$activate($first);
    }
    $denied('OTIZ_DRAIN_TIMEOUT',fn()=>$openRepair(0));
    $maintenance->run('recover','#360');
    $fault=new LostInspectionAudit($env['FMONITOR_DB_HOST'],'root',getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local',$schema,(int)$env['FMONITOR_DB_PORT']);
    $fault->set_charset('utf8mb4');
    $fault->afterUnlock="ALTER USER '$repair'@'%' ACCOUNT UNLOCK";
    $fault->audit=$root.'/audit.jsonl';
    $failing=new Maintenance($fault,$p,$p,$names,$repair,$control);
    $denied('OTIZ_CONTROL_UNTRUSTED',fn()=>$failing->run('repair','#360',permission:'installers:delete'));
    assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM mysql.tables_priv WHERE User='$repair'")->fetch_column(),'compensate after unlock');
    assertSameValue(1,(int)$db->query("SELECT JSON_VALUE(Priv,'$.account_locked') FROM mysql.global_priv WHERE User='$repair'")->fetch_column(),'relock after unlock');
    rename($fault->audit.'.lost',$fault->audit);$fault->close();
    $interrupt=static function(string $action,string $boundary,?string $token=null)use($schema,$root,$p,$names,$repair,$env,$phase):void {
        $child=proc_open([PHP_BINARY,__FILE__,'interrupt'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
        fwrite($pipes[0],json_encode(compact('schema','root','p','names','repair','action','boundary','token')+
            ['host'=>$env['FMONITOR_DB_HOST'],'port'=>(int)$env['FMONITOR_DB_PORT']],JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        do { $status=proc_get_status($child);if ($status['running']) usleep(10000); } while ($status['running']);
        proc_close($child);
        assertSameValue(SIGKILL,$status['termsig'],'interrupted '.$action.': '.$out.$err);
        assertSameValue('off',$phase(),'interrupted controller cannot reopen trust');
    };
    foreach ([['suspend',"ALTER USER '$repair'@'%' ACCOUNT LOCK"],
        ['repair',"GRANT delete, SELECT"],['repair',"ALTER USER '$repair'@'%' ACCOUNT UNLOCK"],
        ['recover','REVOKE delete, SELECT'],['prepare','UPDATE `'.$p.'fm2_checklist_revisions` SET history_version'],
        ['activate',"ALTER USER '{$names['runtime']}'@'%' ACCOUNT UNLOCK"],
        ['resume',"ALTER USER '{$names['runtime']}'@'%' ACCOUNT UNLOCK"],['restore',"ALTER USER '{$names['import']}'@'%' ACCOUNT LOCK"]] as [$action,$boundary]) {
        $token=null;
        if ($action==='activate') [$token]=$prepare();
        if ($action==='recover') $openRepair();
        $interrupt($action,$boundary,$token);
        $maintenance->run('recover','#360');
        assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM mysql.tables_priv WHERE User='$repair'")->fetch_column(),'recovery checks grants');
    }
    $db->query("GRANT DELETE, SELECT(client_operation_id) ON `$schema`.`{$p}fm2_checklist_operation_installers` TO '$repair'@'%'");
    $denied('OTIZ_REPAIR_PROFILE_MISMATCH',fn()=>$maintenance->run('recover','#360'));
    assertSameValue('Delete',$db->query("SELECT Table_priv FROM mysql.tables_priv WHERE User='$repair'")->fetch_column(),'do not revoke partial grant');
    $db->query("REVOKE ALL PRIVILEGES, GRANT OPTION FROM '$repair'@'%'");
    foreach (['operations:insert','operations:update','operations:delete','installers:insert','installers:update'] as $permission) {
        $maintenance->run('repair','#360',permission:$permission);
        $maintenance->run('recover','#360');
        assertSameValue(0,$db->query("SELECT 1 FROM mysql.tables_priv WHERE User='$repair'")->num_rows,'revoke '.$permission);
    }
    $openRepair();
    $operator=$connect($repair,$secret);
    $operator->query("DELETE FROM {$p}fm2_checklist_operation_installers WHERE client_operation_id='{$operation['clientOperationId']}' AND installer_tab_id=7001");
    assertSameValue(1,$operator->affected_rows,'targeted repair');
    assertSameValue('unknown',$access->displayAdmissions([4512])[4512]['decision'],'immediate full read after repair');
    $operator->begin_transaction();
    $operator->query("DELETE FROM {$p}fm2_checklist_operation_installers");
    $maintenance->run('recover','#360');
    assertSameValue('off',$phase(),'no automatic reactivation');
    assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM mysql.tables_priv WHERE User='$repair'")->fetch_column(),'temporary grants removed');
    [$second,$projection]=$prepare();
    $openRepair();
    $denied('OTIZ_STALE_ACTIVATION',fn()=>$activate($second));
    [$third,$projection]=$prepare();
    assertSameValue(false,$third===$second,'repair discards prepared cycle');
    file_put_contents($dir.'/index/otiz-display-v3.idx',$original);
    $denied('OTIZ_VERIFICATION_FAILED',fn()=>$activate($third));
    $maintenance->run('resume','#360');
    assertSameValue('off',$phase(),'explicit fallback without trusting failed build');
    $runtime=$connect($names['runtime'],$passwords['runtime']);$runtime->close();
    $facts=static fn()=>[$h->rows('fm2_checklist_operations'),$h->rows('fm2_checklist_operation_installers')];
    $before=$facts();
    foreach (["DROP PROCEDURE `{$p}fm2_append_inspection`","DROP PROCEDURE `{$p}fm2_import_inspection`",
        "DROP TABLE `{$p}fm2_checklist_generation`","ALTER TABLE `{$p}fm2_checklist_revisions` DROP COLUMN history_version"] as $boundary) {
        $interrupt('rollback',$boundary);
        if (str_contains($boundary,'append_inspection')) {
            $db->query("GRANT DELETE ON `$schema`.`{$p}fm2_checklist_operations` TO '{$names['runtime']}'@'%'");
            $denied('OTIZ_PROFILE_MISMATCH',fn()=>$maintenance->run('rollback','#360'));
            $db->query("REVOKE DELETE ON `$schema`.`{$p}fm2_checklist_operations` FROM '{$names['runtime']}'@'%'");
        }
        $maintenance->run('recover','#360');
        $denied('OTIZ_PROFILE_MISMATCH',fn()=>$maintenance->run('resume','#360'));
        assertSameValue($before,$facts(),'interrupted downgrade preserves all facts');
        assertSameValue('1',$db->query("SELECT JSON_VALUE(Priv,'$.account_locked') FROM mysql.global_priv WHERE User='{$names['runtime']}'")->fetch_column(),'runtime stays locked');
    }
    $maintenance->run('rollback','#360');
    assertSameValue($before,$facts(),'schema downgrade preserves all facts');
    assertSameValue(false,array_key_exists('history_version',$h->rows('fm2_checklist_revisions')[0]),'exact old revisions');
    $log=file($root.'/audit.jsonl',FILE_IGNORE_NEW_LINES);
    assertSameValue(true,count($log)>12 && !str_contains(implode('',$log),$secret),'durable secret-free audit');
    echo "PASS inspection maintenance: authority, drain, source, revocation, aborted work, replay and resumable rollback\n";
} finally {
    $connection?->close();
    $db->query("DROP USER IF EXISTS '{$names['runtime']}'@'%','{$names['import']}'@'%','{$names['owner']}'@'localhost','$repair'@'%'");
    $f->close();
    foreach ([$gate,$root,$dir.'/index',$dir] as $path) {
        if (!is_dir($path)) continue;
        chmod($path,0700);foreach (glob($path.'/*') as $file) unlink($file);rmdir($path);
    }
}
