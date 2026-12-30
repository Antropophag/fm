<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';

use FMonitor2\InstallationProcess\InspectionHistoryVersionSchemaMigration;
use FMonitor2\Otiz\{MariaDbNativeOtizAdmission,MariaDbOtizCalculationRegister,MariaDbOtizDisplayPreparation,MariaDbOtizReadCapture,
    MariaDbOtizSettlementV2Access,OtizDisplayProjection,OtizHistoryEpoch};
use yii\db\Connection;

final class VersionedHistoryCommand extends yii\db\Command
{
    public static int $historyReads=0;
    public static ?Closure $beforeHistory=null;
    public static ?Closure $afterRegisterCount=null;
    protected function queryInternal($method,$fetchMode=null)
    {
        if (str_contains($this->getSql(),'fm2_checklist_operations`')) {
            ++self::$historyReads;
            $hook=self::$beforeHistory;self::$beforeHistory=null;
            if ($hook) $hook();
        }
        $result=parent::queryInternal($method,$fetchMode);
        if (str_contains($this->getSql(),'SELECT COUNT(*)') && str_contains($this->getSql(),'fm2_otiz_calculation_revisions')) {
            $hook=self::$afterRegisterCount;self::$afterRegisterCount=null;
            if ($hook) $hook();
        }
        return $result;
    }
}
if (!class_exists(OtizHistoryEpoch::class)) throw new TestFailure('Missing versioned evidence');
$f=new InspectionFixture(dirname(__DIR__,2));
$h=$f->http;$db=$h->db;$p=$h->p;
$dir=realpath(sys_get_temp_dir()).'/history-'.bin2hex(random_bytes(6));
mkdir($dir,0700);mkdir($dir.'/v2',0700);mkdir($dir.'/v3',0700);
$yii=null;
try {
    $f->open();
    $csrf=InspectionFixture::csrf($f->page());
    foreach (range(28,36) as $i) {
        $operation=InspectionFixture::operation(200+$i,$i-28,$i);
        $operation['deviceTime']='2026-09-03T10:00:00+03:00';
        InspectionFixture::result($f->send($operation,$csrf),200,'accepted');
    }
    $e=$h->environment();
    $yii=new Connection(['commandClass'=>VersionedHistoryCommand::class,'charset'=>'utf8mb4',
        'dsn'=>"mysql:host={$e['FMONITOR_DB_HOST']};port={$e['FMONITOR_DB_PORT']};dbname={$h->database}",
        'username'=>$e['FMONITOR_DB_USER'],'password'=>$e['FMONITOR_DB_PASSWORD']]);
    $access=new MariaDbOtizSettlementV2Access($yii,$p);
    $full=$access->displayAdmissions([4512]);
    assertSameValue('allow',$full[4512]['decision'],'baseline');
    InspectionHistoryVersionSchemaMigration::apply($db,$p);
    $generation=bin2hex(random_bytes(16));
    $epoch=new OtizHistoryEpoch('authoritative',$generation);
    $db->query("INSERT INTO {$p}fm2_checklist_generation VALUES (1,UNHEX('$generation'))");
    $db->query("UPDATE {$p}fm2_checklist_revisions SET history_version=17");
    putenv('FMONITOR_OTIZ_DISPLAY_DIR='.$dir.'/v2');
    putenv('FMONITOR_OTIZ_HISTORY_DIR='.$dir.'/v3');
    putenv('FMONITOR_OTIZ_DISPLAY_KEY='.bin2hex(random_bytes(32)));
    $build=new MariaDbOtizDisplayPreparation($yii,$p);
    $v2=OtizDisplayProjection::configured();
    $v3=OtizDisplayProjection::configured($epoch);
    assertSameValue(1,$build->run($v3),'versioned publication');
    assertSameValue(true,$build->verify($v3),'initial publication verified');
    $index=$v3->read([4512]);
    assertSameValue($full[4512],$index[4512]['result'],'full result retained');
    assertSameValue([],OtizDisplayProjection::configured(new OtizHistoryEpoch('another',$generation))->read([4512]),'source separation');
    assertSameValue([],OtizDisplayProjection::configured(new OtizHistoryEpoch('authoritative',bin2hex(random_bytes(16))))->read([4512]),'generation separation');
    $file=$dir.'/v3/otiz-display-v3.idx';
    copy($file,$dir.'/v2/otiz-display-v2.idx');chmod($dir.'/v2/otiz-display-v2.idx',0600);
    assertSameValue([],$v2->read([4512]),'format separation');
    $shadow=static function(bool $hit)use($yii,$p,$v3,$epoch):void {
        MariaDbOtizReadCapture::run($yii,static function(Connection $capture)use($p,$v3,$epoch,$hit):void {
            $native=new MariaDbNativeOtizAdmission($capture,$p);
            $expected=$native->display([4512]);
            VersionedHistoryCommand::$historyReads=0;
            $actual=$native->display([4512],$v3->read([4512]),null,$epoch);
            assertSameValue($expected,$actual,'all fields in one snapshot');
            assertSameValue($hit,VersionedHistoryCommand::$historyReads===0 && $actual[4512]['decision']!=='unknown','selective read');
        });
    };
    $shadow(true);
    $control=$dir.'/control';mkdir($control,0700);
    $gate=fopen($control.'/gate.lock','xb');chmod($control.'/gate.lock',0440);
    $phase=static function(string $phase)use($control,$generation):void {
        chmod($control,0700);
        file_put_contents($control.'/next',json_encode(['phase'=>$phase,'source'=>'authoritative','generation'=>$generation],JSON_THROW_ON_ERROR));
        chmod($control.'/next',0440);rename($control.'/next',$control.'/state.json');chmod($control,0550);
    };
    putenv('FMONITOR_INSPECTION_WRITE_MODE=atomic');
    putenv('FMONITOR_OTIZ_HISTORY_CONTROL='.$control);
    putenv('FMONITOR_OTIZ_HISTORY_SOURCE=authoritative');
    $phase('preparing');
    $cli=static function()use($e):int {
        $proc=proc_open([PHP_BINARY,dirname(__DIR__,2).'/bin/yii','otiz-display/prepare','--interactive=0'],
            [1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$e+getenv());
        foreach ($pipes as $pipe) { stream_get_contents($pipe);fclose($pipe); }
        return proc_close($proc);
    };
    $reads=static function(bool $hit)use($access,$full):void {
        VersionedHistoryCommand::$historyReads=0;
        assertSameValue($full,$access->displayAdmissions([4512]),'fenced display');
        assertSameValue($hit,VersionedHistoryCommand::$historyReads===0,'history read count');
    };
    $reads(false);
    assertSameValue(0,$cli(),'publisher before activation');
    $build->run($v3); // CLI and fixture may have different default time zones.
    $reads(false);
    $phase('active');$reads(true);
    assertSameValue(true,flock($gate,LOCK_EX|LOCK_NB),'no outstanding reader');
    $reads(false);
    assertSameValue(false,$cli()===0,'publisher fenced');
    flock($gate,LOCK_UN);
    putenv('FMONITOR_OTIZ_HISTORY_SOURCE=another');$reads(false);
    putenv('FMONITOR_OTIZ_HISTORY_SOURCE=authoritative');
    $phase('preparing');
    assertSameValue(true,$access->compareDisplay([4512,999999],$v3),'same fields including missing object');
    $wrong=$index;
    $wrong[4512]['result']['decision']='blocked';
    $wrong[4512]['result']['reasonCode']='COMPOSITION_MISMATCH';
    $v3->publish(static fn()=>$wrong);
    assertSameValue(false,$access->compareDisplay([4512],$v3),'signed wrong result is detectable');
    assertSameValue(false,$build->verify($v3),'same count, signed wrong decision');
    $v3->publish(static fn()=>[]);
    assertSameValue(false,$build->verify($v3),'omitted object');
    $v3->publish(static fn()=>$index+[999999=>$index[4512]]);
    assertSameValue(false,$build->verify($v3),'extraneous object');
    $v3->publish(static fn()=>$wrong);
    assertSameValue($full,$access->displayAdmissions([4512]),'candidate never authorizes itself');
    $db->query("INSERT INTO {$p}fm2_otiz_admission_inputs(object_id,source_revision,decision,reason_code,observed_at,incident_id)
        VALUES(4512,'external-input','allow',NULL,'2026-09-10T00:00:00+03:00',NULL)");
    assertSameValue(true,$access->compareDisplay([4512],$v3),'external input wins');
    assertSameValue('external-input',$access->displayAdmissions([4512])[4512]['sourceRevision'],'external input');
    $phase('active');
    $register=new MariaDbOtizCalculationRegister($yii,$p);
    $draft=['status'=>'draft','report_date'=>'2026-09-20','actor_user_id'=>96,'input_json'=>'{}',
        'projection_json'=>'{"objects":[{"objectId":4512}]}','created_at'=>'2026-09-20','updated_at'=>'2026-09-20'];
    $h->insert($p.'fm2_otiz_calculation_revisions',$draft);
    $leased=false;
    VersionedHistoryCommand::$afterRegisterCount=static function()use($db,$p,$h,$draft,$gate,&$leased):void {
        $leased=!flock($gate,LOCK_EX|LOCK_NB);
        if (!$leased) flock($gate,LOCK_UN);
        $db->begin_transaction();
        $h->insert($p.'fm2_otiz_calculation_revisions',$draft);
        $db->query("INSERT INTO {$p}fm2_otiz_admission_events(object_id,source_revision,decision,reason_code,observed_at,incident_id)
            VALUES(4512,'event','blocked','COMPOSITION_MISMATCH','2026-09-20T13:00:00+03:00','incident')");
        $db->commit();
    };
    $page=$register->read('drafts','2026',1);
    assertSameValue([1,1,[]],[$page['total'],count($page['rows']),array_column($page['rows'],'blocking_reason')],
        'register count, page and admissions precede concurrent commit');
    assertSameValue(true,$leased,'register holds the lease at the initial count');
    assertSameValue(true,flock($gate,LOCK_EX|LOCK_NB),'register releases the lease after capture');
    flock($gate,LOCK_UN);
    $page=$register->read('drafts','2026',1);
    assertSameValue([2,2,array_fill(0,2,'Несоответствие состава')],
        [$page['total'],count($page['rows']),array_column($page['rows'],'blocking_reason')],'next register sees both changes');
    $phase('preparing');
    assertSameValue(true,$access->compareDisplay([4512],$v3),'event wins over input');
    assertSameValue('event',$access->displayAdmissions([4512])[4512]['sourceRevision'],'external event');
    $v3->publish(static fn()=>$index);
    $db->query("UPDATE {$p}fm2_checklist_revisions SET history_version=NULL");$shadow(false);
    $db->query("UPDATE {$p}fm2_checklist_revisions SET history_version=17");
    $db->query("UPDATE {$p}fm2_checklist_generation SET generation=RANDOM_BYTES(16)");$shadow(false);
    $db->query("UPDATE {$p}fm2_checklist_generation SET generation=UNHEX('$generation')");
    $db->query("UPDATE {$p}fm2_checklist_template_associations SET template_content_sha256=REPEAT('0',64)");$shadow(false);
    $db->query("UPDATE {$p}fm2_checklist_template_associations a JOIN {$p}fm2_checklist_template_snapshots t ON t.id=a.template_snapshot_id SET a.template_content_sha256=t.content_sha256");
    $shadow(true);
    $raw=file_get_contents($file);
    $damaged=$raw;$damaged[21]=chr(ord($damaged[21])^1);file_put_contents($file,$damaged);$shadow(false);
    file_put_contents($file,$raw);
    $nestedRejected=false;
    VersionedHistoryCommand::$beforeHistory=static function()use($build,$v3,&$nestedRejected):void {
        try { $build->run($v3); } catch (RuntimeException) { $nestedRejected=true; }
        throw new RuntimeException('stop before replacement');
    };
    try { $build->run($v3);throw new TestFailure('interruption ignored'); }
    catch (RuntimeException $error) { assertSameValue('OTIZ_DISPLAY_PUBLICATION_FAILED',$error->getMessage(),'interrupted'); }
    assertSameValue(true,$nestedRejected,'second publisher excluded');
    assertSameValue($raw,file_get_contents($file),'interrupted build leaves original');
    VersionedHistoryCommand::$beforeHistory=static function()use($db,$p):void {
        $db->begin_transaction();
        $db->query("UPDATE {$p}fm2_checklist_revisions SET history_version=18");
        $db->query("DELETE FROM {$p}fm2_checklist_operation_installers WHERE installer_tab_id=7001");
        $db->commit();
    };
    assertSameValue(1,$build->run($v3),'commit between version and history');
    assertSameValue($raw,file_get_contents($file),'one coherent pre-commit snapshot');
    assertSameValue(false,$build->verify($v3),'new snapshot rejects previous decision');
    $shadow(false);
    assertSameValue('blocked',$access->displayAdmissions([4512])[4512]['decision'],'external block survives stale file');
    assertSameValue($raw,file_get_contents($file),'GET never publishes');
    echo "PASS versioned shadow: exact decisions, source, generation, NULL, template, corruption, unchanged revision\n";
} finally {
    $yii?->close();$f->close();
    if (isset($gate)) fclose($gate);
    if (isset($control)) { chmod($control,0700);foreach (glob($control.'/*') as $path) unlink($path);rmdir($control); }
    foreach (['v2','v3'] as $sub) { foreach (glob("$dir/$sub/*") as $path) unlink($path);rmdir("$dir/$sub"); }
    rmdir($dir);
}
