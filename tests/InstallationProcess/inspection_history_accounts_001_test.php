<?php
declare(strict_types=1);

use FMonitor2\InstallationProcess\InspectionHistoryAccountSchemaMigration as Accounts;
use FMonitor2\InstallationProcess\InspectionHistoryVersionSchemaMigration as History;
use FMonitor2\InstallationProcess\InspectionHistoryControl;
use FMonitor2\InstallationProcess\InspectionHistoryMaintenanceSchemaMigration as Maintenance;

require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';

if (!class_exists(Accounts::class)) throw new TestFailure('Atomic profiles missing');
// The direct fixture has the same literal schema-wide grant as provision-database.
$f=new InspectionFixture(dirname(__DIR__,2));
$h=$f->http;
$db=$h->db;
$p=$h->p;
$schema=$h->database;
$env=$h->environment();
$tag=bin2hex(random_bytes(6));
$names=['runtime'=>$h->dmlUser,'import'=>'import_'.$tag,'owner'=>'owner_'.$tag];
$repair='repair_'.$tag;
$role='role_'.$tag;
$web="'{$h->dmlUser}'@'%'";
$dir=dirname($env['FMONITOR_ORIGINAL_DB_PASSWORD_FILE']);
$secrets=['runtime'=>$h->dmlPassword,'import'=>bin2hex(random_bytes(24)),'repair'=>bin2hex(random_bytes(24))];
$admin=getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local';
$cli=['FMONITOR_DB_USER'=>'root','FMONITOR_DB_PASSWORD'=>$admin,'FMONITOR_INSPECTION_WRITE_MODE'=>'direct',
    'FMONITOR_INSPECTION_RUNTIME_USER'=>$names['runtime'],'FMONITOR_INSPECTION_IMPORT_USER'=>$names['import'],
    'FMONITOR_INSPECTION_OWNER'=>$names['owner'],'FMONITOR_INSPECTION_REPAIR_USER'=>$repair,
    'FMONITOR_INSPECTION_AUTHORITY'=>$dir.'/authority','FMONITOR_INSPECTION_OPERATOR'=>'operator',
    'FMONITOR_OTIZ_HISTORY_SOURCE'=>'authoritative']+$env;
foreach ($secrets as $profile=>$secret) {
    $cli['FMONITOR_INSPECTION_'.strtoupper($profile).'_PASSWORD_FILE']=$file="$dir/$profile-password";
    file_put_contents($file,$secret);chmod($file,0600);
}
$manage=static function(string $action,array $extra=[])use($h,$cli,$secrets,$admin):int {
    $proc=proc_open([PHP_BINARY,$h->root.'/bin/yii','inspection-history/manage',$action,'#378','--interactive=0'],
        [1=>['pipe','w'],2=>['pipe','w']],$pipes,$h->root,$extra+$cli);
    foreach ($pipes as $pipe) {
        $output=stream_get_contents($pipe);fclose($pipe);
        foreach ([...$secrets,$admin] as $secret) if (str_contains($output,$secret)) throw new TestFailure('credential in output');
    }
    return proc_close($proc);
};
$grants=static fn()=>$db->query("SHOW GRANTS FOR $web")->fetch_all();
$original=$grants();
$connect=static fn()=>new mysqli($env['FMONITOR_DB_HOST'],$h->dmlUser,$h->dmlPassword,$schema,(int)$env['FMONITOR_DB_PORT']);
try {
    assertSameValue(64,$manage('check-direct',['FMONITOR_INSPECTION_WRITE_MODE'=>'atomic']),'explicit direct mode only');
    assertSameValue(0,$manage('check-direct'),'direct profile before expansion');
    assertSameValue(false,is_dir($dir.'/authority'),'no admission or audit effects');
    $db->query("ALTER USER $web REQUIRE SSL");
    assertSameValue(69,$manage('check-direct'),'unsupported login restrictions');
    $db->query("ALTER USER $web REQUIRE NONE");
    $session=$connect();
    assertSameValue(69,$manage('check-direct'),'surviving direct session');
    $session->close();
    $db->query("CREATE ROLE $role");
    $db->query("GRANT $role TO $web");
    assertSameValue(69,$manage('check-direct'),'inactive role');
    $db->query("DROP ROLE $role");
    $db->query("CREATE USER '{$h->dmlUser}'@'localhost' ACCOUNT LOCK");
    assertSameValue(69,$manage('check-direct'),'ambiguous runtime hosts');
    $db->query("DROP USER '{$h->dmlUser}'@'localhost'");
    $db->query("CREATE EVENT `event_$tag` ON SCHEDULE EVERY 1 DAY DISABLE DO SELECT 1");
    assertSameValue(69,$manage('check-direct'),'unmanaged scheduled event');
    $db->query("DROP EVENT `event_$tag`");
    $db->query("GRANT CREATE ON `$schema`.* TO $web");
    assertSameValue(69,$manage('check-direct'),'unexpected direct grant');
    $db->query("REVOKE CREATE ON `$schema`.* FROM $web");
    $db->query("CREATE USER '$repair'@'localhost' ACCOUNT LOCK");
    assertSameValue(69,$manage('check-direct'),'reserved name on a different host');
    $db->query("DROP USER '$repair'@'localhost'");
    $db->query("CREATE USER 'other_$tag'@'%' IDENTIFIED BY '{$secrets['repair']}' ACCOUNT LOCK");
    assertSameValue(69,$manage('check-direct'),'credential reused by an unrelated account');
    $db->query("ALTER USER 'other_$tag'@'%' IDENTIFIED BY 'other-test-only-secret'");
    $db->query("GRANT UPDATE ON `$schema`.* TO 'other_$tag'@'%'");
    assertSameValue(69,$manage('check-direct'),'unmanaged writer');
    $db->query("DROP USER 'other_$tag'@'%'");
    file_put_contents("$dir/runtime-password",bin2hex(random_bytes(24)));
    assertSameValue(69,$manage('check-direct'),'runtime password does not match');
    file_put_contents("$dir/runtime-password",$h->dmlPassword);
    file_put_contents("$dir/import-password",$admin);
    assertSameValue(69,$manage('check-direct'),'admin credential reuse');
    file_put_contents("$dir/import-password",$secrets['repair']);
    assertSameValue(69,$manage('check-direct'),'repair credential reuse');
    file_put_contents("$dir/import-password",$secrets['import']);
    assertSameValue(0,$manage('initialize'),'fresh control');
    assertSameValue(69,$manage('convert'),'no conversion before expansion');
    assertSameValue(0,$manage('expand'),'expand');
    assertSameValue(69,$manage('check-direct'),'not an unexpanded direct database');
    assertSameValue(69,$manage('install'),'install never takes over a direct login');
    $db->query("GRANT UPDATE ON `$schema`.`{$p}fm2_checklist_operations` TO $web");
    assertSameValue(69,$manage('convert'),'recheck after expansion');
    $db->query("REVOKE UPDATE ON `$schema`.`{$p}fm2_checklist_operations` FROM $web");
    assertSameValue(true,$original===$grants(),'failed preflight leaves direct access intact');
    assertSameValue(0,$manage('convert'),'restrict in place');
    assertSameValue(true,Accounts::ready($db,$p,$p,$names),'exact unlocked profiles');
    assertSameValue(0,$manage('convert'),'verified repeat');
    file_put_contents("$dir/repair-password",bin2hex(random_bytes(24)));
    assertSameValue(69,$manage('convert'),'repeat verifies repair password');
    $session=$connect();
    assertSameValue($h->dmlUser.'@%',$session->query('SELECT CURRENT_USER()')->fetch_column(),'same runtime identity and password');
    try {
        $session->query("DELETE FROM `{$p}fm2_checklist_operations` WHERE 0");
        throw new TestFailure('direct DML retained');
    } catch (mysqli_sql_exception $e) { assertSameValue(1142,$e->getCode(),'direct history delete denied'); }
    $session->close();
    $audit=file_get_contents($dir.'/authority/audit.jsonl');
    foreach ($secrets as $secret) if (str_contains($audit,$secret)) throw new TestFailure('credential in audit');
    assertSameValue(2,substr_count($audit,'"outcome":"completed"'),'only successful conversions audited complete');
    assertSameValue('off',json_decode(file_get_contents($dir.'/authority/gate/state.json'),true)['phase'],'no activation');
} finally {
    $db->query("DROP ROLE IF EXISTS $role");
    $db->query("DROP USER IF EXISTS '{$h->dmlUser}'@'localhost','other_$tag'@'%','$repair'@'localhost','$repair'@'%','{$names['import']}'@'%','{$names['owner']}'@'localhost'");
    $f->close();
}

// Fail the external audit only after the actual runtime unlock. Compensation
// may close the new profiles, but must never restore the old schema grant.
$f=new InspectionFixture(dirname(__DIR__,2));
$h=$f->http;
$env=$h->environment();
$names['runtime']=$h->dmlUser;
$secrets['runtime']=$h->dmlPassword;
$root=dirname($env['FMONITOR_ORIGINAL_DB_PASSWORD_FILE']).'/authority';
$control=new InspectionHistoryControl($root,'authoritative','operator');
$db=new class($env['FMONITOR_DB_HOST'],'root',$admin,$h->database,(int)$env['FMONITOR_DB_PORT']) extends mysqli {
    public string $unlock;
    public string $audit;
    public function query(string $query,int $result_mode=MYSQLI_STORE_RESULT):mysqli_result|bool {
        $result=parent::query($query,$result_mode);
        if ($query===$this->unlock) rename($this->audit,$this->audit.'.lost');
        return $result;
    }
};
$db->set_charset('utf8mb4');
$db->unlock="ALTER USER '{$h->dmlUser}'@'%' ACCOUNT UNLOCK";
$db->audit=$root.'/audit.jsonl';
try {
    $control->initialize();
    History::apply($db,$h->p);
    $maintenance=new Maintenance($db,$h->p,$h->p,$names,$repair,$control);
    try {
        $maintenance->direct('convert','#378',$secrets);
        throw new TestFailure('audit loss accepted');
    } catch (RuntimeException $error) { assertSameValue('OTIZ_CONTROL_UNTRUSTED',$error->getMessage(),'audit loss'); }
    assertSameValue(true,Accounts::ready($db,$h->p,$h->p,$names,true),'audit failure locks restricted profiles');
    assertSameValue('off',json_decode(file_get_contents($root.'/gate/state.json'),true)['phase'],'failed admission closed');
    rename($db->audit.'.lost',$db->audit);
    try {
        $maintenance->direct('convert','#378',$secrets);
        throw new TestFailure('locked profile adopted');
    } catch (RuntimeException $error) { assertSameValue('OTIZ_PROFILE_MISMATCH',$error->getMessage(),'locked profile requires DBA'); }
} finally {
    $db->query("DROP USER IF EXISTS '$repair'@'%','{$names['import']}'@'%','{$names['owner']}'@'localhost'");
    $db->close();
    $f->close();
}

$f=new InspectionFixture(dirname(__DIR__,2));
$h=$f->http;
$db=$h->db;
$p=$h->p;
$schema=$h->database;
$tag=bin2hex(random_bytes(6));
$names=['runtime'=>'web_'.$tag,'import'=>'import_'.$tag,'owner'=>'owner_'.$tag];
$passwords=['runtime'=>bin2hex(random_bytes(20)),'import'=>bin2hex(random_bytes(20))];
$web="'{$names['runtime']}'@'%'";
$import="'{$names['import']}'@'%'";
$owner="'{$names['owner']}'@'localhost'";
$role='inherited_'.$tag;
$operations="`$schema`.`{$p}fm2_checklist_operations`";
$procedure="`$schema`.`{$p}fm2_append_inspection`";
$install=static fn()=>Accounts::install($db,$p,$p,$names,$passwords);
$ready=static fn()=>Accounts::ready($db,$p,$p,$names);
try {
    assertSameValue(false,$install(),'no implicit schema expansion');
    History::apply($db,$p);
    $provision=static function(bool $upgrade=false)use($names,$passwords,$h):int {
        $env=['FMONITOR_RSKR_BINDING_UPGRADE'=>$upgrade?'1':'0','FMONITOR_INSPECTION_WRITE_MODE'=>'atomic','FMONITOR_INSPECTION_IMPORT_USER'=>$names['import'],
            'FMONITOR_INSPECTION_OWNER'=>$names['owner'],'FMONITOR_DB_USER'=>$names['runtime'],
            'FMONITOR_DB_PASSWORD'=>$passwords['runtime'],'FMONITOR_MIGRATION_DB_USER'=>'root',
            'FMONITOR_MIGRATION_DB_PASSWORD'=>getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local']+$h->environment();
        $proc=proc_open([PHP_BINARY,$h->root.'/bin/yii','local-runtime/provision-database','--interactive=0'],
            [1=>['pipe','w'],2=>['pipe','w']],$pipes,$h->root,$env);
        foreach ($pipes as $pipe) { stream_get_contents($pipe); fclose($pipe); }
        return proc_close($proc);
    };
    assertSameValue(65,$provision(),'startup never grants broad rights');
    assertSameValue(true,$install(),'clean installation');
    assertSameValue(0,$provision(),'startup validates exact profiles');
    assertSameValue(true,$install(),'idempotent');
    assertSameValue(true,$ready(),'exact grants');
    $bindings="`$schema`.`{$p}fm2_rskr_binding_events`";
    $db->query("REVOKE INSERT ON $bindings FROM $web");
    assertSameValue(65,$provision(),'startup does not add binding insert');
    $db->query("GRANT UPDATE ON $bindings TO $web");
    assertSameValue(65,$provision(true),'unexpected rights block binding upgrade');
    $db->query("REVOKE UPDATE ON $bindings FROM $web");
    assertSameValue(false,$ready(),'unexpected rights did not trigger a grant');
    assertSameValue(0,$provision(true),'upgrade from exact previous profile');
    assertSameValue(0,$provision(true),'binding upgrade is idempotent');
    assertSameValue(0,$provision(),'normal startup checks updated profile');
    $repair='repair_'.$tag;
    $secret=bin2hex(random_bytes(24));
    assertSameValue(true,Accounts::installRepair($db,$repair,$secret),'locked repair account');
    assertSameValue(true,Accounts::installRepair($db,$repair,$secret),'same repair credentials');
    $drift=['wrong repair secret'=>Accounts::installRepair($db,$repair,$secret.'x')];
    $db->query("CREATE TRIGGER `{$p}unexpected` BEFORE INSERT ON `{$p}fm2_checklist_operation_installers` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='STOP'");
    $drift['foreign trigger']=$ready();
    $db->query("DROP TRIGGER `{$p}unexpected`");
    $db->query("GRANT INSERT ON $operations TO $web");
    assertSameValue(false,$install(),'extra grant');
    assertSameValue(65,$provision(),'startup rejects drift');
    $db->query("REVOKE INSERT ON $operations FROM $web");
    $db->query("REVOKE EXECUTE ON PROCEDURE $procedure FROM $web");
    assertSameValue(false,$install(),'missing grant');
    assertSameValue(false,$ready(),'installer did not widen rights');
    $db->query("GRANT EXECUTE ON PROCEDURE $procedure TO $web");
    $db->query("CREATE ROLE $role");
    $db->query("GRANT DELETE ON $operations TO $role");
    $db->query("GRANT $role TO $import");
    assertSameValue(false,$ready(),'optional role is a bypass even when not active');
    $db->query("DROP ROLE $role");
    $db->query("ALTER USER $owner ACCOUNT UNLOCK");
    assertSameValue(false,$ready(),'definer login');
    $db->query("ALTER USER $owner ACCOUNT LOCK");
    assertSameValue(true,$ready(),'restored');
    $db->query("ALTER USER $import PASSWORD EXPIRE");
    assertSameValue(false,$ready(),'expired importer');
    $db->query("ALTER USER $import IDENTIFIED BY '{$passwords['import']}' PASSWORD EXPIRE INTERVAL 30 DAY");
    assertSameValue(true,$ready(),'import credential restored');
    $env=$h->environment();
    $old=new mysqli($env['FMONITOR_DB_HOST'],$names['runtime'],$passwords['runtime'],$schema,(int)$env['FMONITOR_DB_PORT']);
    assertSameValue(false,$ready(),'offline inspection rejects surviving sessions');
    assertSameValue(65,$provision(true),'upgrade rejects active runtime sessions');
    $old->query("INSERT INTO $bindings SELECT * FROM $bindings WHERE 0");
    foreach (["UPDATE $bindings SET revision=revision WHERE 0", "DELETE FROM $bindings WHERE 0"] as $sql) {
        try { $old->query($sql); throw new TestFailure('binding history must be append-only'); }
        catch (mysqli_sql_exception $e) { assertSameValue(1142,$e->getCode(),'binding mutation denied'); }
    }
    assertSameValue(false,Accounts::ready($old,$p,$p,$names),'no partial process list');
    foreach (['revision insert'=>"INSERT INTO {$p}fm2_checklist_revisions(installation_case_id,revision_no,updated_at) VALUES(999999,77,'2026-09-10T10:00:00Z')",
        'photo mutation'=>"UPDATE {$p}fm2_checklist_photos SET sha256=sha256,actor_user_id=actor_user_id WHERE 0"] as $label=>$sql) {
        $old->begin_transaction();
        try { $old->query($sql); $drift[$label]=true; }
        catch (mysqli_sql_exception $e) { $drift[$label]=!in_array($e->getCode(),[1142,1143],true); }
        finally { $old->rollback(); }
    }
    assertSameValue([],array_keys(array_filter($drift)),'unexpected profile permissions');
    foreach (['id','legacy_installation_object_id'] as $column) {
        try {
            $old->query("UPDATE {$p}fm2_installation_cases SET $column=$column WHERE 0");
            throw new TestFailure('case identity mutable');
        } catch (mysqli_sql_exception $e) { assertSameValue(1143,$e->getCode(),'protected case linkage'); }
    }
    foreach (['REFERENTIAL_CONSTRAINTS'=>'CONSTRAINT_SCHEMA','CHECK_CONSTRAINTS'=>'CONSTRAINT_SCHEMA','TABLE_CONSTRAINTS'=>'CONSTRAINT_SCHEMA','STATISTICS'=>'TABLE_SCHEMA'] as $view=>$column) {
        $query="SELECT DISTINCT TABLE_NAME FROM information_schema.$view WHERE $column=DATABASE()";
        $missing=array_diff(array_column($db->query($query)->fetch_all(),0),array_column($old->query($query)->fetch_all(),0));
        assertSameValue([],array_values(array_diff($missing,['other_prefix_marker'])),"metadata $view");
    }
    $old->close();
    file_put_contents($env['FMONITOR_ORIGINAL_DB_PASSWORD_FILE'],$passwords['runtime']);
    $h->start(['FMONITOR_DB_USER'=>$names['runtime'],'FMONITOR_DB_PASSWORD'=>$passwords['runtime'],
        'FMONITOR_INSPECTION_WRITE_MODE'=>'atomic']);
    $cookies=[];
    assertSameValue(303,$h->login($cookies)['status'],'restricted login');
    assertSameValue(303,$h->selection($cookies,ids:[7001,7002])['status'],'crew');
    $meta=$h->metadata($cookies);$meta['appendixStartDate']='2026-09-02';
    $upload=$h->upload($cookies,$meta);
    assertSameValue(201,$upload['status'],'original and opening: '.($upload['status']===201?'ok':$upload['body']));
    assertSameValue(303,$h->login($f->cookies,73)['status'],'engineer');
    $csrf=InspectionFixture::csrf($f->page());
    InspectionFixture::result($f->send(InspectionFixture::operation(),$csrf),200,'accepted');
    $db->query("DROP PROCEDURE $procedure");
    $db->query("CREATE DEFINER=$owner PROCEDURE $procedure() SELECT 1");
    $db->query("GRANT EXECUTE ON PROCEDURE $procedure TO $web,$owner");
    assertSameValue(false,$ready(),'wrong routine body');
    echo "PASS inspection profiles: offline conversion, audit compensation, installation, drift, roles, definer, sessions, login, opening and evidence\n";
} finally {
    $db->query("DROP ROLE IF EXISTS $role");
    if (isset($repair)) $db->query("DROP USER IF EXISTS '$repair'@'%'");
    $db->query("DROP USER IF EXISTS $web,$import,$owner");
    $f->close();
}
