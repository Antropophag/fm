<?php
declare(strict_types=1);
// OTIZ-CALCULATION-PERFORMANCE-001 P6: actual rendered register and browser native form.
require dirname(__DIR__).'/bootstrap.php';require __DIR__.'/PreopeningFixture.php';
$root=dirname(__DIR__,2);$h=null;$browser=null;$artifacts=sys_get_temp_dir().'/otiz-loading-'.bin2hex(random_bytes(5));mkdir($artifacts,0700);
try{
 $h=new PreopeningFixture($root);$h->start();$cookies=[];assertSameValue(303,$h->login($cookies,96)['status'],'loading fixture authenticated');
 $env=$h->environment();$connection=new yii\db\Connection(['dsn'=>'mysql:host='.$env['FMONITOR_DB_HOST'].';port='.$env['FMONITOR_DB_PORT'].';dbname='.$h->database,'username'=>$env['FMONITOR_DB_USER'],'password'=>$env['FMONITOR_DB_PASSWORD'],'charset'=>'utf8mb4']);$connection->open();
 $owner=new FMonitor2\Otiz\OtizSettlementV2($connection,$h->p,static fn()=>'2026-12-20T12:00:00+03:00',static fn()=>'allow',$h->p);
 $input=['reportDate'=>'2026-12-20','recipientPolicyVersion'=>'reserved-shares-v1','objects'=>[['objectId'=>4512,'regnumber'=>'UI-4512','fundCents'=>1000000,'kssBp'=>10000,'entitlements'=>[['sourceKind'=>'fixture','sourceId'=>'loading-ui','sourceRevision'=>'1','kind'=>'progress','recognitionDate'=>'2026-12-20','grossCents'=>1000000]],'recipients'=>[['employeeId'=>'UI1','tabNumber'=>'UI1','name'=>'Тестовый монтажник','weight'=>1,'employment'=>'employed']]]]];
 $draft=$owner->createDraft(96,$input,'94000000-0000-4000-8000-000000000001');$input['objects'][0]['entitlements'][0]['sourceId']='loading-ui-accepted';$accepted=$owner->createDraft(96,$input,'94000000-0000-4000-8000-000000000002');$accepted=$owner->accept(96,$accepted['calculationId'],1,'94000000-0000-4000-8000-000000000003');$connection->close();
 $config=['origin'=>'http://127.0.0.1:'.$h->server['port'],'cookies'=>$cookies,'draftId'=>$draft['calculationId'],'acceptedId'=>$accepted['calculationId'],'artifacts'=>$artifacts,'playwright'=>getenv('FMONITOR_TEST_PLAYWRIGHT_MODULE')?:dirname($root).'/shlz-ui/node_modules/playwright'];$file=$artifacts.'/config.json';file_put_contents($file,json_encode($config,JSON_THROW_ON_ERROR));chmod($file,0600);
 $browser=proc_open([getenv('FMONITOR_TEST_NODE_BINARY')?:'node',__DIR__.'/otiz_calculation_loading_browser.mjs',$file],[0=>['file','/dev/null','r'],1=>['file',$artifacts.'/browser.log','a'],2=>['file',$artifacts.'/browser.log','a']],$pipes,$root);$deadline=microtime(true)+60;
 do{$state=proc_get_status($browser);if(!$state['running'])break;usleep(20000);}while(microtime(true)<$deadline);
 if($state['running']){proc_terminate($browser,9);throw new TestFailure('loading browser deadline');}$exit=$state['exitcode'];proc_close($browser);$browser=null;
 assertSameValue(0,$exit,'loading feedback browser; artifacts '.$artifacts.'; '.file_get_contents($artifacts.'/browser.log'));
 assertSameValue(2,(int)$h->db->query("SELECT COUNT(*) FROM {$h->p}fm2_otiz_calculation_revisions")->fetch_column(),'UI witness sends held/intercepted requests only');
 echo "otiz_calculation_loading_001_test: OK; artifacts $artifacts\n";
}finally{if(is_resource($browser)){proc_terminate($browser,9);proc_close($browser);}if($h!==null)$h->close();if(is_file($artifacts.'/config.json'))unlink($artifacts.'/config.json');}
