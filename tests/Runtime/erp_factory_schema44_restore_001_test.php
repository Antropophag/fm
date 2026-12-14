<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/RecoveryContainerNetwork.php';
assertSameValue(true,class_exists(FMonitor2\InstallationProcess\AddressRegisterImportSchemaMigration::class),'INTENDED_RED ERP-FACTORY-NUMBER-CANDIDATES-001 current44 recovery owner');
// The legacy runtime_recovery entrypoint defaults to an exact historical-v22 oracle.
// This entrypoint explicitly exercises its CURRENT-source body with all populated44 sentinels.
if(getenv('FMONITOR_ERP_CURRENT_RESTORE')==='1'){
    putenv('FMONITOR_RECOVERY_CONTAINER_TEST=1');
    putenv('FMONITOR_OBJECT_DETAILS_RESTORE_ONLY=1'); // Existing current-source body mode (no historicalv22 deferred inventory).
    require __DIR__.'/runtime_recovery_001_test.php';
    exit(0);
}
$root=dirname(__DIR__,2);$image='fmonitor2-erp44-recovery:'.bin2hex(random_bytes(6));
$network=FMonitor2\Tests\Support\RecoveryContainerNetwork::forHost(getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1');
$run=static function(array $argv)use($root):int{$p=proc_open($argv,[0=>['file','/dev/null','r'],1=>STDOUT,2=>STDERR],$pipes,$root);return is_resource($p)?proc_close($p):70;};
try{
    assertSameValue(0,$run(['python3','tools/delivery/docker-storage-guard','build','--lock-path',sys_get_temp_dir().'/fmonitor-erp44-recovery-build.lock','--','docker','build','--label','org.fmonitor.owner=focused-checks','--file','deploy/runtime/Dockerfile','--tag',$image,'.']),'current-source recovery image builds');
    $exit=$run(['docker','run','--rm',...$network['arguments'],'--volume',$root.'/tests:/workspace/fmonitor-2/tests:ro','--env','FMONITOR_ERP_CURRENT_RESTORE=1','--env','FMONITOR_TEST_DB_HOST='.$network['databaseHost'],'--env','FMONITOR_TEST_DB_PORT='.(getenv('FMONITOR_TEST_DB_PORT')?:'23306'),'--env','FMONITOR_TEST_DB_ADMIN_USER='.(getenv('FMONITOR_TEST_DB_ADMIN_USER')?:'root'),'--env','FMONITOR_TEST_DB_ADMIN_PASSWORD='.(getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local'),'--entrypoint','php',$image,'tests/Runtime/erp_factory_schema44_restore_001_test.php']);
    assertSameValue(0,$exit,'current-source backup/restore preserves populated44 data');
}finally{$run(['docker','image','rm',$image]);}
