<?php
declare(strict_types=1);

use FMonitor2\Otiz\{MariaDbOtizDisplayPreparation,MariaDbOtizSettlementV2Access,OtizDisplayProjection};
use yii\db\Connection;
require __DIR__.'/otiz-history-matrix.php';

function reportHistory(string $label,array $times):void
{
    $first=array_shift($times);sort($times,SORT_NUMERIC);$n=count($times);
    printf("%s n=%d first=%.2f median=%.2f p95=%.2f ms\n",$label,$n,$first,
        ($times[intdiv($n,2)]+$times[intdiv($n-1,2)])/2,$times[(int)ceil(.95*$n)-1]);
}
function timedHistory(string $label,Closure $operation):mixed
{
    $start=hrtime(true);$result=$operation();printf("%s %.2f ms\n",$label,(hrtime(true)-$start)/1e6);
    return $result;
}
function historySpeed(Connection $db,InspectionFixture $fixture,int $depth,string $root,array $names,OtizDisplayProjection $candidate):void
{
    global $pairs;
    $http=$fixture->http;$p=$http->p;$ids=range(4512,4754);
    $build=new MariaDbOtizDisplayPreparation($db,$p);
    $base=OtizDisplayProjection::configured();
    echo 'depth='.$depth.' PHP='.PHP_VERSION.' DB='.$http->db->server_info."\n";
    foreach (['v2'=>$base,'v3'=>$candidate] as $format=>$projection) {
        assertSameValue(243,timedHistory($format.'.rebuild',fn()=>$build->run($projection)),'complete publication');
    }
    assertSameValue(true,timedHistory('v3.verify',fn()=>$build->verify($candidate)),'full comparison');
    changeInstaller($http,6103);
    $access=new MariaDbOtizSettlementV2Access($db,$p);
    $times=[];$control=getenv('FMONITOR_OTIZ_HISTORY_CONTROL');
    $expected=fullSnapshot($db,$p,$ids);
    for ($i=0;$i<=$pairs;++$i) foreach ($i%2?[3,2]:[2,3] as $v) {
        putenv('FMONITOR_OTIZ_HISTORY_CONTROL'.($v===2?'':'='.$control));
        $start=hrtime(true);$results=$access->displayAdmissions($ids);
        $times['v'.$v.'.admission'][]=(hrtime(true)-$start)/1e6;
        assertSameValue(true,$expected===$results,'all 243 decisions');
    }
    foreach ($times as $label=>$series) reportHistory($label,$series);
    if ($depth===99) return;

    $common=['FMONITOR_OTIZ_DISPLAY_DIR'=>$root.'/v2','FMONITOR_OTIZ_DISPLAY_KEY'=>getenv('FMONITOR_OTIZ_DISPLAY_KEY')];
    $runtime=['FMONITOR_DB_USER'=>$names['runtime'],'FMONITOR_INSPECTION_WRITE_MODE'=>'atomic'];
    // Two ordinary HTTP origins, no mode headers or source rewriting.
    $http->start($common+$runtime,null,true);$v2=$http->server;
    $http->server=null;
    try {
        seedDrafts($http,$ids);
        $http->start($common+$runtime+['FMONITOR_OTIZ_HISTORY_DIR'=>$root.'/v3','FMONITOR_OTIZ_HISTORY_CONTROL'=>$control,
            'FMONITOR_OTIZ_HISTORY_SOURCE'=>'authoritative']);
        $v3=$http->server;
        $proc=proc_open(['node',__DIR__.'/otiz-history-browser.mjs'],[['pipe','r'],['pipe','w'],['redirect',1]],$pipes,null,
            ['HOME'=>getenv('HOME'),'PATH'=>getenv('PATH'),'PROBE_PLAYWRIGHT'=>getenv('PROBE_PLAYWRIGHT')?:dirname($http->root).'/shlz-ui/node_modules/playwright']);
        fwrite($pipes[0],json_encode(['ports'=>[$v2['port'],$v3['port']],'cookies'=>$fixture->cookies,'pairs'=>$pairs],JSON_THROW_ON_ERROR));
        fclose($pipes[0]);$json=stream_get_contents($pipes[1]);fclose($pipes[1]);
        assertSameValue(0,proc_close($proc),'Chromium: '.substr($json,0,500));
        $browser=json_decode($json,true,flags:JSON_THROW_ON_ERROR);
        echo 'Chromium '.$browser['version']."\n";
        foreach ($browser['times'] as $label=>$series) reportHistory($label,$series);
        $log=file_get_contents($http->artifacts.'/server.log');
        assertSameValue(2*($pairs+1),substr_count($log,'requested=225 external=0 skipped=0 index_readable=1 hits=224 misses=1'),'verified browser hits');
    } finally {
        proc_terminate($v2['process']);proc_close($v2['process']);
    }
    // End the read experiment before using the old direct writer on this disposable DB.
    $http->start($runtime,null,true);$atomic=$http->server;$http->server=null;
    try {
        $http->start();$direct=$http->server;
        $csrf=InspectionFixture::csrf($fixture->page());$revision=9;$times=[];
        for ($i=0;$i<=$pairs;++$i) foreach ($i%2?['atomic','direct']:['direct','atomic'] as $mode) {
            $http->server=$mode==='direct'?$direct:$atomic;
            $op=InspectionFixture::operation(50000+$revision,$revision,29);
            $op['deviceTime']='2026-09-03T10:00:00+03:00';$op['type']='item_installers_changed';
            $op['installerTabIds']=$revision%2?[7001,7002]:[7002,7001];
            $start=hrtime(true);$reply=$fixture->send($op,$csrf);
            $times[$mode.'.correction'][]=(hrtime(true)-$start)/1e6;
            assertSameValue(++$revision,InspectionFixture::result($reply,200,'accepted')['revision'],'accepted exactly once');
        }
        foreach ($times as $label=>$series) reportHistory($label,$series);
        assertSameValue(3*($pairs+1),(int)$http->db->query("SELECT history_version FROM {$p}fm2_checklist_revisions WHERE installation_case_id=6101")->fetch_column(),'atomic only');
    } finally {
        if (isset($direct)) $http->server=$direct;
        proc_terminate($atomic['process']);proc_close($atomic['process']);
    }
}
$pairs=in_array('--smoke',$argv,true)?1:100;
date_default_timezone_set('Europe/Moscow');
foreach ([9,99] as $depth) runHistoryMatrix($depth,historySpeed(...));
