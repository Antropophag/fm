<?php
declare(strict_types=1);

use FMonitor2\InstallationProcess\InspectionHistoryAccountSchemaMigration as Accounts;
use FMonitor2\InstallationProcess\InspectionHistoryVersionSchemaMigration as History;

require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';

if (!class_exists(Accounts::class)) throw new TestFailure('Atomic profiles missing');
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
    $provision=static function()use($names,$passwords,$h):int {
        $env=['FMONITOR_INSPECTION_WRITE_MODE'=>'atomic','FMONITOR_INSPECTION_IMPORT_USER'=>$names['import'],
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
    echo "PASS inspection profiles: installation, drift, roles, definer, sessions, login, opening and evidence\n";
} finally {
    $db->query("DROP ROLE IF EXISTS $role");
    if (isset($repair)) $db->query("DROP USER IF EXISTS '$repair'@'%'");
    $db->query("DROP USER IF EXISTS $web,$import,$owner");
    $f->close();
}
