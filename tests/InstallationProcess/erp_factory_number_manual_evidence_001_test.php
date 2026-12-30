<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/vendor/autoload.php';require dirname(__DIR__).'/Support/FactoryNumberPreviewFixture.php';
$app=new FMonitor2\InstallationProcess\FactoryNumberMatchApplication();
$x=factoryFixture();$x['source']['rows'][0]['orderAddress']=$x['source']['rows'][0]['rawAddress']='адрес для ручного сличения';
$e=['eventId'=>'11111111-1111-4111-8111-111111111111','revision'=>1,'sourceAddressSha256'=>hash('sha256',$x['source']['rows'][0]['rawAddress']),'catalogRevision'=>'catalog-1','houseId'=>'house-1','entrance'=>'1а','entranceKind'=>'entrance','method'=>'manual_address','actorId'=>94,'reason'=>'Проверен дом и полный подъезд','recordedAt'=>'2026-12-14T11:30:00Z'];
$x['corrections']=['survey-1'=>$e];$r=$app->preview($x);
assertSameValue('qualified_unique',objectResult($r)['status'],'INTENDED_RED ERP-MANUAL-EVIDENCE exact persisted address correction');
assertSameValue(['manual_address','адрес для ручного сличения','house-1','1а'],[$r['sourceRows'][0]['method'],$r['sourceRows'][0]['rawAddress'],$r['sourceRows'][0]['houseId'],$r['sourceRows'][0]['entrance']],'original preserved beside current interpretation');
$x['source']['snapshotId']='snapshot-2';assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'unchanged address across snapshots retains correction');
foreach (['manual_address', 'confirmed_alias'] as $method) {
    $conflict = $x;
    $conflict['corrections']['survey-1']['method'] = $method;
    $conflict['source']['rows'][0]['orderAddress'] = 'другой адрес заказа';
    $r = objectResult($app->preview($conflict));
    assertSameValue(['order_address_conflict', null, false], [$r['status'], $r['numberProposal'], isset($r['qualifiedUnitId'])],
        $method.' cannot override a disagreement between the order and survey');

    $missing = $x;
    $missing['corrections']['survey-1']['method'] = $method;
    $missing['targets']['objects'][0]['stopsCount'] = null;
    $r = objectResult($app->preview($missing));
    assertSameValue(['stops_required', null, []], [$r['status'], $r['numberProposal'], $r['candidates']],
        $method.' cannot enable matching without FM stops');
}
foreach(['sourceAddressSha256'=>str_repeat('0',64),'catalogRevision'=>'old','houseId'=>'absent']as$key=>$value){$bad=$x;$bad['corrections']['survey-1'][$key]=$value;$r=$app->preview($bad);assertSameValue(false,objectResult($r)['status']==='qualified_unique','stale dependency '.$key);assertSameValue('stale_correction',$r['sourceRows'][0]['addressStatus'],'stale evidence visible '.$key);}
$x['corrections']['survey-1']['entranceKind']='lift';assertSameValue(false,objectResult($app->preview($x))['status']==='qualified_unique','manual lift label does not become entrance');
$x['corrections']['survey-1']=$e;$x['source']['rows'][0]['capacityRef']='capacity-630';assertSameValue('parameter_conflict',objectResult($app->preview($x))['status'],'address correction never overrides equipment difference');
$x['source']['rows'][0]['capacityRef']='capacity-400';$row=$x['source']['rows'][0];$row['surveyId']='survey-2';$row['orderId']='order-2';$row['unitId']='unit-2';$row['factoryNumber']='00124.26';$x['source']['rows'][]=$row;
assertSameValue('unparsed',$app->preview($x)['sourceRows'][1]['addressStatus'],'private correction not implicitly propagated');
$x['targets']['objects'][] = array_replace($x['targets']['objects'][0], ['objectId'=>2, 'capacityKg'=>630]);
$x['corrections']['survey-2']=$e;$x['corrections']['survey-2']['method']='confirmed_alias';$r=$app->preview($x);assertSameValue('ambiguous_equipment',objectResult($r)['status'],'confirmed address alias never force-picks identical equipment');assertSameValue('confirmed_alias',$r['sourceRows'][1]['method'],'explicit alias provenance');
assertSameValue(0,$r['paidRequests'],'all manual paths zero paid requests');
$x=factoryFixture();$x['source']['qualified']=false;$x['source']['complete']=false;$x['source']['rows'][0]['active']=null;$x['source']['rows'][0]['orderId']=null;$x['source']['rows'][0]['unitId']=null;$x['source']['rows'][0]['orderQualified']=false;$r=$app->preview($x);assertSameValue(['source_not_ready',1,1],[$r['sourceStatus'],count($r['sourceRows']),count($r['objects'])],'unknown source lifecycle retains diagnostics without fabricated active flag');

foreach(['0.63','0.50','00.500']as$speed){$x=factoryFixture();$x['dictionary']['speed']['speed-1']=$speed;$x['targets']['objects'][0]['speedMps']=$speed==='0.63'?'0.630':'0.5';assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'strictly positive fractional speed '.$speed);}
echo "ERP-MANUAL-EVIDENCE PASS\n";
