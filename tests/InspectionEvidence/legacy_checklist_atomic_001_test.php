<?php
declare(strict_types=1);

use FMonitor2\InstallationProcess\InspectionHistoryAppendSchemaMigration as Append;
use FMonitor2\InstallationProcess\InspectionHistoryVersionSchemaMigration as History;
use FMonitor2\Jobs\JobsRuntimeConfiguration;
use FMonitor2\Jobs\LegacyChecklistSyncJobHandler;

require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';

if (($argv[1]??null)==='worker') {
    echo json_encode(LegacyChecklistSyncJobHandler::handle(JobsRuntimeConfiguration::fromEnvironment()),JSON_THROW_ON_ERROR);
    exit;
}
$fixture=new InspectionFixture(dirname(__DIR__,2));
$http=$fixture->http;
$db=$http->db;
$p=$http->p;
$schema=$http->database;
$env=$http->environment();
$tag=bin2hex(random_bytes(6));
$owner="owner_$tag";
$definer="'$owner'@'localhost'";
$writer="'import_$tag'@'%'";
$source="'source_$tag'@'%'";
$web="'{$http->dmlUser}'@'%'";
$revision=$p.'fm2_checklist_revisions';
$mode=['FMONITOR_INSPECTION_WRITE_MODE'=>'atomic'];
$secret=$http->artifacts.'/import-password';
$readSecret=$http->artifacts.'/source-password';
$start=static function(array $environment):array {
    $proc=proc_open([PHP_BINARY,__FILE__,'worker'],[['file','/dev/null','r'],['pipe','w'],['pipe','w']],$pipes,null,$environment);
    return [$proc,$pipes];
};
$finish=static function(array $worker):array {
    [$proc,$pipes]=$worker;
    $result=stream_get_contents($pipes[1]);
    $errors=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);
    assertSameValue(0,proc_close($proc),'worker exit: '.$errors);
    return json_decode($result,true,flags:JSON_THROW_ON_ERROR);
};
$wait=static function(int $expected)use($db):void {
    $end=microtime(true)+3;
    do {
        usleep(100000);
        $waiting=(int)$db->query('SELECT COUNT(DISTINCT w.requesting_trx_id) FROM information_schema.INNODB_LOCK_WAITS w
            JOIN information_schema.INNODB_TRX b ON b.trx_id=w.blocking_trx_id WHERE b.trx_mysql_thread_id=CONNECTION_ID()')->fetch_column();
    } while ($waiting<$expected && microtime(true)<$end);
    assertSameValue($expected,$waiting,'writers waiting on fixture lock');
};
try {
    $fixture->open();
    $csrf=InspectionFixture::csrf($fixture->page());
    $db->query("CREATE TABLE legacy_maintable AS SELECT 7778 id,regnumber FROM {$p}fm_maintable WHERE id=4512");
    $db->query('CREATE TABLE legacy_install_checklists_values_log(id INT PRIMARY KEY,value_id INT,checklist_id INT,value INT,ctime DATETIME,cuser_id INT)');
    $event=static fn(int $id,int $value)=>$db->query("INSERT INTO legacy_install_checklists_values_log VALUES ($id,7778,36,$value,'2026-09-10 10:0$id:00',555)");
    $event(1,1);
    $password=bin2hex(random_bytes(16));
    $readPassword=bin2hex(random_bytes(16));
    file_put_contents($secret,$password);file_put_contents($readSecret,$readPassword);
    $db->query("CREATE USER $source IDENTIFIED BY '$readPassword', $writer IDENTIFIED BY '$password'");
    foreach (['legacy_maintable','legacy_install_checklists_values_log'] as $table) {
        $db->query("GRANT SELECT ON `$schema`.$table TO $source");
    }
    $job=$mode+$env+['FMONITOR_LEGACY_CHECKLIST_SYNC_ENABLED'=>'1',
        'FMONITOR_LEGACY_CHECKLIST_SOURCE_HOST'=>$env['FMONITOR_DB_HOST'],
        'FMONITOR_LEGACY_CHECKLIST_SOURCE_PORT'=>$env['FMONITOR_DB_PORT'],
        'FMONITOR_LEGACY_CHECKLIST_SOURCE_NAME'=>$schema,'FMONITOR_LEGACY_CHECKLIST_SOURCE_USER'=>"source_$tag",
        'FMONITOR_LEGACY_CHECKLIST_SOURCE_PASSWORD_FILE'=>$readSecret,'FMONITOR_LEGACY_CHECKLIST_SOURCE_TABLE_PREFIX'=>'legacy_'];
    assertSameValue('CONFIGURATION_INVALID',$finish($start($job))['failureCode']??null,'no implicit web credentials');
    $job+=['FMONITOR_INSPECTION_IMPORT_USER'=>"import_$tag",'FMONITOR_INSPECTION_IMPORT_PASSWORD_FILE'=>$secret];
    $sameUser=array_replace($job,['FMONITOR_INSPECTION_IMPORT_USER'=>$http->dmlUser]);
    assertSameValue('CONFIGURATION_INVALID',$finish($start($sameUser))['failureCode']??null,'explicit web identity rejected');
    History::apply($db,$p);
    $db->query("CREATE USER $definer ACCOUNT LOCK");
    $db->query("GRANT SELECT ON `$schema`.{$p}fm2_installation_cases TO $definer");
    $db->query("GRANT SELECT, INSERT(installation_case_id,revision_no,updated_at), UPDATE(revision_no,updated_at,history_version) ON `$schema`.$revision TO $definer");
    foreach (['operations','operation_installers'] as $suffix) $db->query("GRANT INSERT ON `$schema`.{$p}fm2_checklist_$suffix TO $definer");
    $db->query(Append::definition($p,$owner));
    $db->query(Append::importDefinition($p,$owner));
    $db->query("REVOKE INSERT,UPDATE,DELETE ON `$schema`.* FROM $web");
    foreach (['fm_maintable','fm2_installation_cases','fm2_object_detail_edits','fm2_checklist_revisions',
        'fm2_checklist_operations','fm2_checklist_template_associations','fm2_checklist_template_snapshots'] as $table) {
        $db->query("GRANT SELECT ON `$schema`.$p$table TO $writer");
    }
    $db->query("GRANT EXECUTE ON PROCEDURE `$schema`.{$p}fm2_append_inspection TO $definer,$web");
    $db->query("GRANT EXECUTE ON PROCEDURE `$schema`.{$p}fm2_import_inspection TO $definer,$writer");
    $http->start($mode,null,true);
    $client=new mysqli($env['FMONITOR_DB_HOST'],$http->dmlUser,$http->dmlPassword,$schema,(int)$env['FMONITOR_DB_PORT']);
    try {
        $client->query("CALL {$p}fm2_import_inspection(".str_repeat('NULL,',15).'NULL)');
        throw new TestFailure('web cannot execute import');
    } catch (mysqli_sql_exception $e) { assertSameValue(1370,$e->getCode(),'import EXECUTE denied'); }
    $client->close();
    $state=static function()use($http):array {
        $row=$http->rows('fm2_checklist_revisions')[0];
        return [(int)$row['revision_no'],$row['history_version']===null?null:(int)$row['history_version'],
            count($http->rows('fm2_checklist_operations')),count($http->rows('fm2_checklist_operation_installers'))];
    };
    $db->begin_transaction();
    try {
        $db->query("SELECT id FROM {$p}fm2_installation_cases WHERE id=6101 FOR UPDATE");
        $first=$start($job);
        $wait(1);
        assertSameValue('LEGACY_CHECKLIST_SYNC_BUSY',$finish($start($job))['failureCode']??null,'second first import');
    } finally { $db->rollback(); if (isset($first)) $result=$finish($first); }
    assertSameValue(1,$result['result']['completed']??null,'first import');
    assertSameValue([1,null,1,0],$state(),'first revision');
    assertSameValue(0,$finish($start($job))['result']['completed'],'replay');
    $db->query("UPDATE `$revision` SET history_version=10");
    foreach ([0,1] as $importFirst) {
        $event(2+$importFirst,$importFirst);
        [$base,$version,$ops,$crew]=$state();
        $operation=InspectionFixture::operation(20+$importFirst,$base,33+$importFirst);
        $port=$http->server['port'];
        $body=json_encode($operation,JSON_THROW_ON_ERROR);
        $cookies=http_build_query($fixture->cookies,'','; ');
        $request="POST /pilot/objects/4512/checklist/operations HTTP/1.1\r\nHost: 127.0.0.1:$port\r\nOrigin: http://127.0.0.1:$port\r\nCookie: $cookies\r\nX-FM2-CSRF: $csrf\r\nSec-Fetch-Site: same-origin\r\nConnection: close\r\nContent-Type: application/json\r\nContent-Length: ".strlen($body)."\r\n\r\n".$body;
        $worker=$socket=null;
        $db->begin_transaction();
        try {
            $db->query("SELECT revision_no FROM `$revision` WHERE installation_case_id=6101 FOR UPDATE");
            foreach ([0,1] as $n) {
                if ($n===$importFirst) {
                    $socket=fsockopen('127.0.0.1',$port,$errno,$error,3);
                    stream_set_timeout($socket,10);
                    assertSameValue(strlen($request),fwrite($socket,$request),'sent HTTP command');
                } else $worker=$start($job);
                $wait($n+1);
            }
        } finally {
            $db->rollback();
            if ($worker) $result=$finish($worker);
            if ($socket) { $reply=stream_get_contents($socket); fclose($socket); }
        }
        assertSameValue(1,$result['result'][$importFirst?'completed':'retracted']??null,'import accepted once');
        [$headers,$body]=explode("\r\n\r\n",$reply,2);
        $response=['status'=>(int)explode(' ',$headers)[1],'body'=>$body];
        if ($importFirst) {
            InspectionFixture::result($response,409,'conflict');
            assertSameValue([$base+1,$version+1,$ops+1,$crew],$state(),'no stale facts');
            $response=$fixture->send(InspectionFixture::operation(22,$base+1,34),$csrf);
        }
        InspectionFixture::result($response,200,'accepted');
        assertSameValue([$base+2,$version+4,$ops+2,$crew+2],$state(),'both writes retained');
        $actors=$db->query("SELECT actor_user_id FROM {$p}fm2_checklist_operations WHERE accepted_revision>$base ORDER BY accepted_revision")->fetch_all();
        assertSameValue($importFirst?[['0'],['73']]:[['73'],['0']],$actors,'commit order');
    }
    $before=$state();
    $event(4,0);
    $db->query("REVOKE EXECUTE ON PROCEDURE `$schema`.{$p}fm2_import_inspection FROM $writer");
    assertSameValue('LEGACY_CHECKLIST_SYNC_FAILED',$finish($start($job))['failureCode']??null,'denied import');
    assertSameValue($before,$state(),'no fallback after denial');
    $db->query("GRANT EXECUTE ON PROCEDURE `$schema`.{$p}fm2_import_inspection TO $writer");
    assertSameValue(1,$finish($start($job))['result']['retracted'],'retry after denial');
    assertSameValue([6,19,6,4],$state(),'retry increments once');
    $imported=$db->query("SELECT client_operation_id,payload_json FROM {$p}fm2_checklist_operations WHERE actor_user_id=0 ORDER BY accepted_revision")->fetch_all(MYSQLI_ASSOC);
    $audit=json_decode($imported[3]['payload_json'],true,flags:JSON_THROW_ON_ERROR);
    assertSameValue(['legacy_fmonitor',7778,4,$imported[2]['client_operation_id']],
        [$audit['source'],$audit['sourceObjectId'],$audit['sourceEventId'],$audit['originalClientOperationId']],'retraction provenance');
    echo "PASS isolated import, two first imports, HTTP before and after import, denial and retry\n";
} finally {
    $db->query("DROP USER IF EXISTS $definer,$writer,$source");
    @unlink($secret);@unlink($readSecret);
    $fixture->close();
}
