<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require __DIR__.'/PreopeningFixture.php';
assertSameValue(true,class_exists(FMonitor2\YiiRuntime\Controllers\FactoryNumberReconciliationController::class),'INTENDED_RED ERP-RECONCILIATION-BROWSER controller absent');
require dirname(__DIR__).'/Support/FactoryNumberReconciliationFixture.php';$f=new FactoryNumberReconciliationFixture(false);
try{
 $f->input['targets']['objects'][0]['factoryNumber']='00123.26';
 $f->input['targets']['objects'][1]['factoryNumber']='00124.26';
 assertSameValue('applied',$f->publisher->publish($f->scope,$f::id(1),0,$f->input)['status'],'publish swapped pair');
 $web=$f->web;$web->start();$cookies=[];assertSameValue(303,$web->login($cookies,18)['status'],'browser login');
 $module=getenv('FMONITOR_TEST_PLAYWRIGHT_MODULE')?:dirname(__DIR__,3).'/shlz-ui/node_modules/playwright';
 $artifacts=getenv('FMONITOR_RECONCILIATION_VISUAL_ARTIFACTS')?:sys_get_temp_dir().'/fmonitor-reconciliation-visual-'.bin2hex(random_bytes(6));
 $argv=['node',dirname(__DIR__).'/Support/factory_number_reconciliation_browser.cjs','http://127.0.0.1:'.$web->server['port'],json_encode($cookies,JSON_THROW_ON_ERROR),$module,$f->scope,$artifacts];
 $pipes=[];$process=proc_open($argv,[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2));if(!is_resource($process))throw new TestFailure('SETUP_FAILURE browser');$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);assertSameValue([0,''],[proc_close($process),$err],'real desktop/mobile interaction');$r=json_decode($out,true,flags:JSON_THROW_ON_ERROR);
 assertSameValue(['object-4512','object-4513'],$r['order'],'problem row before match');assertSameValue([false,false,true,true,false,[]],[$r['desktopOverflow'],$r['mobileOverflow'],$r['preview'],$r['tokenValid'],$r['injected'],$r['errors']],'responsive layout/local house search/preview without JS errors');
 foreach(['desktopLayout','mobileLayout','sourceLayout','sourceMobileLayout']as$layout){assertSameValue(false,$r[$layout]['documentOverflow'],'no page-wide horizontal overflow: '.$layout);assertSameValue(false,$r[$layout]['nestedVerticalScroll'],'INTENDED_RED '.$layout.' uses page-only vertical scrolling');assertSameValue(true,$r[$layout]['documentGrew'],'INTENDED_RED '.$layout.' long table grows the document');assertSameValue(true,$r[$layout]['minimumContrast']>=4.5,'INTENDED_RED '.$layout.' supporting text contrast >= 4.5; failures='.json_encode($r[$layout]['contrastFailures'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));}
 echo 'ERP-RECONCILIATION-BROWSER PASS artifacts='.$artifacts."\n";
}finally{$f->close();}
