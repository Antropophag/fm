<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/FactoryNumberPreviewFixture.php';
use FMonitor2\InstallationProcess\FactoryNumberMatchApplication;
$app=new FactoryNumberMatchApplication();
$input=factoryFixture();$input['targets']['objects'][0]['entrance']='1';$input['targets']['objects'][0]['factoryNumber']='0';
$row=$input['source']['rows'][0];$row['surveyId']='survey-2';$row['unitId']='unit-2';$row['orderId']='order-2';$row['factoryNumber']='00124.26';$row['orderAddress']=$row['rawAddress']=str_replace('подъезд 1а','подъезд 1',$row['rawAddress']);$input['source']['rows'][]=$row;
foreach([null,'',0,'0',' 0 ']as$blank){
 $x=$input;$x['targets']['objects'][0]['factoryNumber']=$blank;$r=objectResult($app->preview($x));
 assertSameValue(['survey-2'],array_column($r['candidates'],'surveyId'),'exact entrance1 selects1, not1a');
 assertSameValue([[],1,'1'],[$r['otherEntranceCandidates'],$r['otherEntranceCount']??null,$r['entranceKey']??null],'only a count and full target key for other entrances');
 assertSameValue('00124.26',$r['numberProposal']['factoryNumber']??null,'blank/zero target receives proposed1C number');
 assertSameValue([],array_values(array_filter($r['discrepancies'],fn($d)=>$d['field']==='factoryNumber')),'zero is missing, never a discrepancy');
}
$x=$input;$x['targets']['objects'][0]['entrance']='1а';$r=objectResult($app->preview($x));assertSameValue(['survey-1'],array_column($r['candidates'],'surveyId'),'suffix remains part of entrance');
$x=$input;$x['targets']['objects'][0]['factoryNumber']='99999.26';$r=objectResult($app->preview($x));assertSameValue('target_already_filled',$r['status'],'filled number retained, not compared for replacement');assertSameValue(null,$r['numberProposal']??null,'no replacement proposal');
assertSameValue('not_in_snapshot',$r['existingNumberCheck'],'do not silently substitute the candidate for the existing number');
foreach (['00123.26'=>'entrance_conflict','00124.26'=>'matched'] as $number=>$expected) {
    $x['targets']['objects'][0]['factoryNumber']=$number;
    $r=objectResult($app->preview($x));
    assertSameValue(['target_already_filled',null,$expected],[$r['status'],$r['numberProposal'],$r['existingNumberCheck']],'check by number never offers replacement');
}
$x['source']['rows'][1]['orderQualified']=false;
assertSameValue('order_not_qualified',objectResult($app->preview($x))['existingNumberCheck'],'matching address cannot prove order');
$third = array_replace($input['source']['rows'][1], [
    'surveyId'=>'survey-3', 'unitId'=>'unit-3', 'orderId'=>'order-3', 'factoryNumber'=>'00125.26',
]);
$x = $input;
$x['source']['rows'][] = $third;
$x['targets']['objects'][] = array_replace($input['targets']['objects'][0], ['objectId'=>2, 'capacityKg'=>630]);
$r = objectResult($app->preview($x));
assertSameValue(['ambiguous_equipment', 2, null], [$r['status'], count($r['candidates']), $r['numberProposal']],
    'equal counts cannot resolve duplicate equipment in the same entrance');
$x=$input;$x['source']['rows'][0]['orderAddress']=$x['source']['rows'][0]['rawAddress']=str_replace('подъезд 1а','лифт 1а',$x['source']['rows'][0]['rawAddress']);$r=objectResult($app->preview($x));assertSameValue(2,count($r['candidates']),'unknown lift mapping remains visible competitor');assertSameValue(null,$r['numberProposal']??null,'unknown unit not discarded to manufacture uniqueness');
$x=$input;$x['source']['rows'][1]['capacityRef']='capacity-630';$r=objectResult($app->preview($x));assertSameValue(['survey-2'],array_column($r['candidates'],'surveyId'),'equipment discrepancy does not favor wrong entrance');assertSameValue('parameter_conflict',$r['status'],'equipment discrepancy remains reviewable');

$x = $input;
$x['targets']['objects'][0]['entrance'] = ' 1А ';
$preview = $app->preview($x);
assertSameValue(['1а','1'], array_column($preview['sourceRows'], 'entranceKey'), 'source keys retain full entrance strings for separate address review');
assertSameValue('1а', objectResult($preview)['entranceKey'], 'target key folds case and trims outer whitespace');
$x['targets']['objects'][0]['entrance'] = '1б';
$x['source']['rows'][0]['capacityRef'] = 'capacity-630';
$r = objectResult($app->preview($x));
assertSameValue(['entrance_conflict',2,'1б',[],[],[],null],
    [$r['status'],$r['otherEntranceCount'],$r['entranceKey'],$r['candidates'],$r['otherEntranceCandidates'],$r['discrepancies'],$r['numberProposal']],
    'only neighbours: no arbitrary equipment comparison or number');

foreach (['', ', лифт 9', ', секция 3, подъезд 9'] as $suffix) {
    $x = $input;
    $address = 'г Москва, ул Тестовая, д 10, корп 1, стр 2'.$suffix;
    $unknown = array_replace($third, ['rawAddress'=>$address, 'orderAddress'=>$address]);
    $x['source']['rows'][] = $unknown;
    $preview = $app->preview($x);
    $r = objectResult($preview);
    assertSameValue(['ambiguous_equipment',1,['same_entrance','entrance_unknown'],null],
        [$r['status'],$r['otherEntranceCount'],array_column($r['candidates'],'addressMatch'),$r['numberProposal']],
        'uncertain source competes alongside exact entrance, not neighbours: '.$suffix);
    assertSameValue(false, isset($preview['sourceRows'][2]['entranceKey']), 'unknown source has no index key');
    $x['targets']['objects'][0]['entrance'] = '8';
    $r = objectResult($app->preview($x));
    assertSameValue([true,2,['survey-3'],null],
        [$r['usesUnresolvedCandidates'],$r['otherEntranceCount'],array_column($r['candidates'],'surveyId'),$r['numberProposal']],
        'without an exact entrance only the local unknown remains, never a neighbour');
}

$x = $input;
$x['targets']['houses'][] = array_replace($x['targets']['houses'][0], ['id'=>'house-2','fiasId'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb']);
$preview = $app->preview($x);
$r = objectResult($preview);
assertSameValue([[],0,['entrance_unknown','entrance_unknown'],null],
    [array_column($preview['sourceRows'],'entranceKey'),$r['otherEntranceCount'],array_column($r['candidates'],'addressMatch'),$r['numberProposal']],
    'ambiguous house remains a possible competitor regardless of entrance text');

foreach ([null, '  ', '1-2', '1a'] as $missing) {
    $x = $input;
    $x['targets']['objects'][] = array_replace($x['targets']['objects'][0], ['objectId'=>2,'entrance'=>$missing]);
    $preview = $app->preview($x);
    assertSameValue('ambiguous_equipment', objectResult($preview)['status'], 'unknown FM entrance competes for the same unit');
    $r = objectResult($preview, 2);
    assertSameValue([0,false,['entrance_unknown','entrance_unknown'],null],
        [$r['otherEntranceCount'],isset($r['entranceKey']),array_column($r['candidates'],'addressMatch'),$r['numberProposal']],
        'unknown FM entrance cannot prove a match or a contradiction');
}

$x = $input;
$x['source']['rows'][] = array_replace($x['source']['rows'][0], ['unitId'=>'unit-3','surveyId'=>'survey-3','orderId'=>'order-3']);
$r = objectResult($app->preview($x));
assertSameValue(['source_identity_conflict',false,2], [$r['status'],isset($r['qualifiedUnitId']),$r['otherEntranceCount']],
    'conflicting source identities in neighbouring entrances still block qualification');
$x = $input;
$x['source']['rows'][] = array_replace($third, ['active'=>false]);
$r = objectResult($app->preview($x));
assertSameValue(['qualified_unique','unit-2'], [$r['status'],$r['qualifiedUnitId']], 'withdrawn/test survey cannot compete with an exact active unit');

// The house totals agree, but entrance 1 has a surplus order and 1а lacks one.
$x = $input;
$x['targets']['objects'][] = array_replace($input['targets']['objects'][0], ['objectId'=>2, 'entrance'=>'1А']);
$x['targets']['objects'][] = array_replace($input['targets']['objects'][0], ['objectId'=>3, 'entrance'=>'1а', 'capacityKg'=>630]);
$x['source']['rows'][] = array_replace($third, ['capacityRef'=>'capacity-630']);
$preview = $app->preview($x);
foreach ([1, 2] as $id) {
    $r = objectResult($preview, $id);
    assertSameValue(['entrance_count_mismatch', null, false], [$r['status'], $r['numberProposal'], isset($r['qualifiedUnitId'])],
        'equipment match cannot offset a count mismatch across entrance suffixes: '.$id);
}
$filled = $x;
$filled['targets']['objects'][2]['factoryNumber'] = '99999.26';
assertSameValue('entrance_count_mismatch', objectResult($app->preview($filled), 2)['status'],
    'a card with an existing number still counts in its full entrance');
$address = $x['source']['rows'][0]['rawAddress'];
$x['source']['rows'][2]['rawAddress'] = $x['source']['rows'][2]['orderAddress'] = $address;
$preview = $app->preview($x);
foreach ([1=>'unit-2', 2=>'unit-1', 3=>'unit-3'] as $id=>$unit) {
    $r = objectResult($preview, $id);
    assertSameValue(['qualified_unique', $unit], [$r['status'], $r['qualifiedUnitId']], 'balanced full entrance: '.$id);
}
foreach (['active', 'orderQualified'] as $flag) {
    $incomplete = $x;
    $incomplete['source']['rows'][2][$flag] = false;
    $r = objectResult($app->preview($incomplete), 2);
    assertSameValue('entrance_count_mismatch', $r['status'], 'only active qualified orders count: '.$flag);
}

// A single large house must not produce an object-by-survey matrix of neighbouring entrances.
$x = factoryFixture();
$source = $x['source']['rows'][0];
$target = $x['targets']['objects'][0];
$x['source']['rows'] = $x['targets']['objects'] = [];
for ($i = 1; $i <= 1000; ++$i) {
    $address = str_replace('подъезд 1а', 'подъезд '.$i, $source['rawAddress']);
    $x['source']['rows'][] = array_replace($source, [
        'surveyId'=>'s-'.$i, 'unitId'=>'u-'.$i, 'orderId'=>'o-'.$i, 'factoryNumber'=>$i.'.26',
        'rawAddress'=>$address, 'orderAddress'=>$address,
    ]);
    $x['targets']['objects'][] = array_replace($target, ['objectId'=>$i,'entrance'=>(string)$i]);
}
$preview = $app->preview($x);
assertSameValue([1000,1000], [count($preview['sourceRows']),count($preview['objects'])], 'all sources and targets retained');
foreach ($preview['objects'] as $r) {
    assertSameValue(['qualified_unique','u-'.$r['objectId'],1,999,[]],
        [$r['status'],$r['qualifiedUnitId'],count($r['candidates']),$r['otherEntranceCount'],$r['otherEntranceCandidates']],
        'only the exact entrance is materialized');
}
assertSameValue(true, strlen(json_encode($preview, JSON_THROW_ON_ERROR)) < 3000000, 'linear serialized preview for one large house');
echo "ERP-FACTORY-ENTRANCE-FILL PASS\n";
