<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/FactoryNumberPreviewFixture.php';
use FMonitor2\InstallationProcess\FactoryNumberMatchApplication;
$app=new FactoryNumberMatchApplication();
$input=factoryFixture();$input['targets']['objects'][0]['entrance']='1';$input['targets']['objects'][0]['factoryNumber']='0';
$row=$input['source']['rows'][0];$row['surveyId']='survey-2';$row['unitId']='unit-2';$row['orderId']='order-2';$row['factoryNumber']='00124.26';$row['rawAddress']=str_replace('подъезд 1а','подъезд 1',$row['rawAddress']);$input['source']['rows'][]=$row;
foreach([null,'',0,'0',' 0 ']as$blank){
 $x=$input;$x['targets']['objects'][0]['factoryNumber']=$blank;$r=objectResult($app->preview($x));
 assertSameValue(['survey-2'],array_column($r['candidates'],'surveyId'),'exact entrance1 selects1, not1a');
 assertSameValue(['survey-1'],array_column($r['otherEntranceCandidates'],'surveyId'),'other entrance preserved separately for address review');
 assertSameValue('00124.26',$r['numberProposal']['factoryNumber']??null,'blank/zero target receives proposed1C number');
 assertSameValue([],array_values(array_filter($r['discrepancies'],fn($d)=>$d['field']==='factoryNumber')),'zero is missing, never a discrepancy');
}
$x=$input;$x['targets']['objects'][0]['entrance']='1а';$r=objectResult($app->preview($x));assertSameValue(['survey-1'],array_column($r['candidates'],'surveyId'),'suffix remains part of entrance');
$x=$input;$x['targets']['objects'][0]['factoryNumber']='99999.26';$r=objectResult($app->preview($x));assertSameValue('target_already_filled',$r['status'],'filled number retained, not compared for replacement');assertSameValue(null,$r['numberProposal']??null,'no replacement proposal');
$x=$input;$row['surveyId']='survey-3';$row['unitId']='unit-3';$row['orderId']='order-3';$row['factoryNumber']='00125.26';$x['source']['rows'][]=$row;$r=objectResult($app->preview($x));assertSameValue(2,count($r['candidates']),'same entrance duplicate equipment remains ambiguous');assertSameValue(null,$r['numberProposal']??null,'no arbitrary selection of same entrance');
$x=$input;$x['source']['rows'][0]['rawAddress']=str_replace('подъезд 1а','лифт 1а',$x['source']['rows'][0]['rawAddress']);$r=objectResult($app->preview($x));assertSameValue(2,count($r['candidates']),'unknown lift mapping remains visible competitor');assertSameValue(null,$r['numberProposal']??null,'unknown unit not discarded to manufacture uniqueness');
$x=$input;$x['source']['rows'][1]['capacityRef']='capacity-630';$r=objectResult($app->preview($x));assertSameValue(['survey-2'],array_column($r['candidates'],'surveyId'),'equipment discrepancy does not favor wrong entrance');assertSameValue('parameter_conflict',$r['status'],'equipment discrepancy remains reviewable');
echo "ERP-FACTORY-ENTRANCE-FILL PASS\n";
