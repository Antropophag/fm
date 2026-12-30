<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';

use FMonitor2\InstallationProcess\FactoryNumberMatchApplication;

// ERP-FACTORY-NUMBER-CANDIDATES-001: public, side-effect-free snapshot preview.
// Invented source/target identities and values; no production/paid dependency.
require dirname(__DIR__).'/Support/FactoryNumberPreviewFixture.php';
assertSameValue(true,class_exists(FactoryNumberMatchApplication::class),'INTENDED_RED ERP-FACTORY-NUMBER-CANDIDATES-001 public preview missing');
$app=new FactoryNumberMatchApplication();
$input=factoryFixture();$before=$input;$result=$app->preview($input);
assertSameValue($before,$input,'preview preserves source/target values');
assertSameValue(0,$result['paidRequests'],'local preview never buys normalization');
assertSameValue('ready',$result['sourceStatus'],'qualified fresh complete source');
assertSameValue('qualified_unique',objectResult($result)['status'],'complete structural+equipment unique match');
assertSameValue('00123.26',objectResult($result)['candidates'][0]['factoryNumber'],'leading zeros and manufacture suffix preserved, target program2027');
assertSameValue(['local_exact','house-1','1а','entrance'],[$result['sourceRows'][0]['method'],$result['sourceRows'][0]['houseId'],$result['sourceRows'][0]['entrance'],$result['sourceRows'][0]['entranceKind']],'known target FIAS reused without external resolver');
assertSameValue($result,$app->preview($input),'deterministic replay');

foreach(['complete','qualified'] as $flag){$x=factoryFixture();$x['source'][$flag]=false;$r=$app->preview($x);assertSameValue('source_not_ready',$r['sourceStatus'],'source '.$flag.' denied');assertSameValue(false,objectResult($r)['status']==='qualified_unique','house match cannot prove complete equipment scope');}
$x=factoryFixture();$x['source']['observedAt']='2026-12-12T11:00:00Z';assertSameValue('source_not_ready',$app->preview($x)['sourceStatus'],'stale source denied');
$x=factoryFixture();$x['targets']['complete']=false;assertSameValue(false,objectResult($app->preview($x))['status']==='qualified_unique','incomplete target competitors never qualified');
$x=factoryFixture();$x['dictionary']['qualified']=false;assertSameValue(false,objectResult($app->preview($x))['status']==='qualified_unique','unqualified dictionary never authoritative');
$x=factoryFixture();$x['policyVersion']=1;assertSameValue(false,objectResult($app->preview($x))['status']==='qualified_unique','old policy does not qualify');

foreach(['1','1б','1л','1п'] as $entrance){$x=factoryFixture();$x['targets']['objects'][0]['entrance']=$entrance;assertSameValue('entrance_conflict',objectResult($app->preview($x))['status'],'full entrance distinct: '.$entrance);}
foreach(['подъезд 1-3','лифт 1а','подъезд 1a','подъезд 1а, подъезд 2'] as $marker){$x=factoryFixture();$x['source']['rows'][0]['rawAddress']='г Москва, ул Тестовая, д 10, корп 1, стр 2, '.$marker;$r=$app->preview($x);assertSameValue(false,objectResult($r)['status']==='qualified_unique','range/kind/confusable/conflicting markers never match: '.$marker);}
$x=factoryFixture();$x['source']['rows'][0]['rawAddress']='г Москва, ул Тестовая, д 10, подъезд 1а';assertSameValue('address_review_required',$app->preview($x)['sourceRows'][0]['addressStatus'],'missing corpus/building cannot be filled from sole target');
$x=factoryFixture();$x['targets']['houses'][0]['provenance']=null;assertSameValue(false,objectResult($app->preview($x))['status']==='qualified_unique','free text without canonical authority not FIAS proof');
$x=factoryFixture();$x['targets']['houses'][0]['fiasId']=null;assertSameValue(false,objectResult($app->preview($x))['status']==='qualified_unique','missing FIAS not canonical evidence');
$x=factoryFixture();$h=$x['targets']['houses'][0];$h['id']='house-2';$h['fiasId']='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';$x['targets']['houses'][]=$h;assertSameValue('ambiguous_house',$app->preview($x)['sourceRows'][0]['addressStatus'],'two distinct canonical houses not arbitrarily selected');
$x=factoryFixture();$x['source']['rows'][0]['rawAddress']='??? исходник';assertSameValue('unparsed',$app->preview($x)['sourceRows'][0]['addressStatus'],'unknown address not silently no_target');

$x=factoryFixture();$x['source']['rows'][0]['capacityRef']='capacity-630';$r=objectResult($app->preview($x));assertSameValue('parameter_conflict',$r['status'],'known discrepancy retained despite contradicted edge');
assertSameValue(['field'=>'capacityKg','fm'=>400,'source'=>630,'state'=>'different'],$r['discrepancies'][0],'FM versus1C values not declared authoritative');
$x['targets']['objects'][0]['capacityKg']=630;assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'effective FM correction locally resolves discrepancy');
$x=factoryFixture();$x['source']['rows'][0]['speedRef']='speed-16';assertSameValue('parameter_conflict',objectResult($app->preview($x))['status'],'speed conflict despite equal capacity');
$x=factoryFixture();$x['source']['rows'][0]['capacityRef']='unmapped-guid';$r=objectResult($app->preview($x));assertSameValue('dictionary_unknown',$r['status'],'unknown GUID not guessed');assertSameValue('unknown_unmapped',$r['discrepancies'][0]['state'],'raw ref unknown distinct from numerical discrepancy');
$x=factoryFixture();$x['targets']['objects'][0]['speedMps']=null;$r=objectResult($app->preview($x));assertSameValue('parameter_unknown',$r['status'],'missing FM speed not equal');assertSameValue('missing_in_fm',$r['discrepancies'][0]['state'],'missing side labeled');
$x=factoryFixture();$x['source']['rows'][0]['speedRef']=null;$r=objectResult($app->preview($x));assertSameValue('parameter_unknown',$r['status'],'missing1C value not decoder conflict');assertSameValue('missing_in_1c',$r['discrepancies'][0]['state'],'source missing side labeled');
foreach ([null, '', ' ', 0, '0', -1, 201, '9.5', true] as $stops) {
    $x = factoryFixture();
    $x['targets']['objects'][0]['stopsCount'] = $stops;
    $x['targets']['objects'][0]['floors'] = 9;
    $r = objectResult($app->preview($x));
    assertSameValue(['stops_required', [], [], null, false],
        [$r['status'], $r['candidates'], $r['otherEntranceCandidates'], $r['numberProposal'], isset($r['qualifiedUnitId'])],
        'floors and ERP stops never substitute for explicit FM stops: '.var_export($stops, true));
    $x['targets']['objects'][] = array_replace($x['targets']['objects'][0], ['objectId'=>2, 'stopsCount'=>9]);
    $peer = objectResult($app->preview($x), 2);
    assertSameValue(['ambiguous_equipment', null, false], [$peer['status'], $peer['numberProposal'], isset($peer['qualifiedUnitId'])],
        'a lift with unknown stops is still a possible owner of the only ERP row');
}
$x = factoryFixture();
$x['targets']['objects'][0]['stopsCount'] = null;
$x['targets']['objects'][0]['factoryNumber'] = '00123.26';
$r = objectResult($app->preview($x));
assertSameValue(['stops_required', false, false, null],
    [$r['status'], $r['numberMissing'], isset($r['existingNumberCheck']), $r['numberProposal']],
    'existing pair stays filled and is not compared or replaced without stops');
$x['targets']['objects'][0]['factoryNumber'] = null;
$x['targets']['objects'][] = array_replace($x['targets']['objects'][0], ['objectId'=>2, 'stopsCount'=>9]);
$x['targets']['objects'][0]['capacityKg'] = 630;
assertSameValue('entrance_count_mismatch', objectResult($app->preview($x), 2)['status'], 'even the excluded lift counts toward the entrance inventory');
$x['source']['rows'][]=array_replace($x['source']['rows'][0],['surveyId'=>'survey-2','orderId'=>'order-2','unitId'=>'unit-2','factoryNumber'=>'00124.26','capacityRef'=>'capacity-630']);
assertSameValue('qualified_unique', objectResult($app->preview($x), 2)['status'], 'a known capacity mismatch still rules out an excluded lift');
$x['source']['rows'][1]['capacityRef']='capacity-400';
$x['source']['rows'][1]['stopsRef']='stops-12';
$x['targets']['objects'][0]['capacityKg'] = 400;
$x['targets']['objects'][0]['stopsCount'] = '12';
assertSameValue('qualified_unique', objectResult($app->preview($x), 2)['status'], 'different stops resolve the competing lift');
array_pop($x['targets']['objects']);
array_pop($x['source']['rows']);
$x['targets']['objects'][0]['stopsCount'] = '9';
$r = objectResult($app->preview($x));
assertSameValue(['qualified_unique', '00123.26'], [$r['status'], $r['numberProposal']['factoryNumber']], 'entering stops restores ordinary matching');
$x=factoryFixture();$x['targets']['objects'][0]['stopsCount']=12;assertSameValue('parameter_conflict',objectResult($app->preview($x))['status'],'explicit stops must agree');
$x=factoryFixture();$x['source']['rows'][0]['stopsRef']=null;assertSameValue('parameter_unknown',objectResult($app->preview($x))['status'],'explicit FM stops require known source stops');

$x=factoryFixture();$second=$x['targets']['objects'][0];$second['objectId']=2;$second['factoryNumber']='54321.26';$x['targets']['objects'][]=$second;$r=$app->preview($x);assertSameValue('ambiguous_equipment',objectResult($r)['status'],'filled target remains competitor for same source unit');
$x=factoryFixture();$row=$x['source']['rows'][0];$row['surveyId']='survey-2';$row['orderId']='order-2';$row['unitId']='unit-2';$row['factoryNumber']='00124.26';$x['source']['rows'][]=$row;assertSameValue('ambiguous_equipment',objectResult($app->preview($x))['status'],'two identical ERP units cannot be chosen by order');
$x['source']['rows'][1]['capacityRef']='unknown-guid';assertSameValue('ambiguous_equipment',objectResult($app->preview($x))['status'],'unknown competitor never dropped to force uniqueness');
$forward=$app->preview($x);$x['source']['rows']=array_reverse($x['source']['rows']);assertSameValue($forward,$app->preview($x),'source ordering does not choose winner or change queue');
$x=factoryFixture();$row=$x['source']['rows'][0];$row['surveyId']='survey-2';$row['factoryNumber']='123.26';$x['source']['rows'][]=$row;assertSameValue('source_identity_conflict',objectResult($app->preview($x))['status'],'one unit two numbers is conflict, no numeric cast');
$x=factoryFixture();$row=$x['source']['rows'][0];$row['surveyId']='survey-2';$row['unitId']='unit-2';$x['source']['rows'][]=$row;assertSameValue('source_identity_conflict',objectResult($app->preview($x))['status'],'one number two unit identities is conflict');
foreach(['0','123.2б',"123.26\t",'12326'] as $number){$x=factoryFixture();$x['source']['rows'][0]['factoryNumber']=$number;assertSameValue('number_format_unknown',objectResult($app->preview($x))['status'],'unsupported exact number: '.$number);}
$x=factoryFixture();$x['source']['rows'][0]['orderId']=null;$x['source']['rows'][0]['factoryNumber']=null;assertSameValue('waiting_order',objectResult($app->preview($x))['status'],'survey alone waits for order');
$x=factoryFixture();$x['source']['rows'][0]['active']=false;assertSameValue('order_not_qualified',objectResult($app->preview($x))['status'],'cancelled order never assignable');
$x=factoryFixture();$x['source']['rows'][0]['orderQualified']=false;assertSameValue('order_not_qualified',objectResult($app->preview($x))['status'],'unqualified order is not authority');

// Target-driven reconsideration: same retained source, newly imported canonical house.
$x=factoryFixture();$x['targets']['houses']=[];$x['targets']['objects']=[];$r=$app->preview($x);assertSameValue('no_target',$r['sourceRows'][0]['addressStatus'],'complete parsed foreign address scoped negative');
$x=factoryFixture();$x['targets']['catalogRevision']='catalog-2';assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'new target must reconsider retained source without paid calls');

// Queue is discrepancy-first, not a list that loses contradicted candidate edges.
$x=factoryFixture();$other=$x['targets']['houses'][0];$other['id']='house-9';$other['house']='90';$other['fiasId']='99999999-9999-4999-8999-999999999999';$x['targets']['houses'][]=$other;
$o=$x['targets']['objects'][0];$o['objectId']=99;$o['houseId']='house-9';$x['targets']['objects'][]=$o;
$row=$x['source']['rows'][0];$row['surveyId']='survey-99';$row['orderId']='order-99';$row['unitId']='unit-99';$row['factoryNumber']='99999.26';$row['orderAddress']=$row['rawAddress']='г Москва, ул Тестовая, д 90, корп 1, стр 2, подъезд 1а';$row['capacityRef']='capacity-630';$x['source']['rows'][]=$row;
$r=$app->preview($x);assertSameValue([99,1],array_column($r['objects'],'objectId'),'known discrepancy sorts before matched even when ID/address later');
$x['source']['rows'][1]['capacityRef']='capacity-400';assertSameValue('qualified_unique',objectResult($app->preview($x),99)['status'],'observed upstream correction resolves; no local1C overlay');
assertSameValue(0,$app->preview($x)['paidRequests'],'all equipment rematching free');

// Full structural identity, independently changed one field at a time.
foreach(['region'=>'78','city'=>'Казань','street'=>'Другая','house'=>'11'] as $field=>$value){
    $x=factoryFixture();$x['targets']['houses'][0][$field]=$value;$r=$app->preview($x);
    assertSameValue(false,$r['sourceRows'][0]['method']==='local_exact','local exact requires '.$field);
    assertSameValue(false,objectResult($r)['status']==='qualified_unique','no qualified match across '.$field);
}
$x=factoryFixture();$x['source']['rows'][0]['orderAddress']=$x['source']['rows'][0]['rawAddress']='  Г МОСКВА, УЛ ТЕСТОВАЯ, Д 10, КОРП 1, СТР 2, ПОДЪЕЗД 1А  ';
assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'documented case/outer whitespace normalization');
$x=factoryFixture();$x['source']['rows'][0]['rawAddress']='Московская обл, г Москва, ул Тестовая, д 10, корп 1, стр 2, подъезд 1а';
assertSameValue(false,objectResult($app->preview($x))['status']==='qualified_unique','conflicting region cannot be ignored');

// Exact payloads for all discrepancy types; no reused capacity placeholder.
foreach([
    ['speedRef','speed-16',null,null,['field'=>'speedMps','fm'=>'1.0','source'=>'1.6','state'=>'different']],
    ['stopsRef','stops-12',null,null,['field'=>'stopsCount','fm'=>9,'source'=>12,'state'=>'different']],
    ['capacityRef','unmapped-guid',null,null,['field'=>'capacityKg','fm'=>400,'source'=>'unmapped-guid','state'=>'unknown_unmapped']],
    [null,null,'speedMps',null,['field'=>'speedMps','fm'=>null,'source'=>'1.0','state'=>'missing_in_fm']],
    ['speedRef',null,null,null,['field'=>'speedMps','fm'=>'1.0','source'=>null,'state'=>'missing_in_1c']],
] as [$sourceKey,$sourceValue,$targetKey,$targetValue,$expected]){
    $x=factoryFixture();if($sourceKey!==null)$x['source']['rows'][0][$sourceKey]=$sourceValue;
    if($targetKey!==null)$x['targets']['objects'][0][$targetKey]=$targetValue;
    $r=objectResult($app->preview($x));assertSameValue($expected,$r['discrepancies'][0],'typed side-by-side '.$expected['state'].' '.$expected['field']);
    assertSameValue(['surveyId'=>'survey-1','orderId'=>'order-1','unitId'=>'unit-1','factoryNumber'=>'00123.26','observedAt'=>'2026-12-14T11:00:00Z','snapshotId'=>'snapshot-1'],array_intersect_key($r['candidates'][0],array_flip(['surveyId','orderId','unitId','factoryNumber','observedAt','snapshotId'])),'candidate source identity and observation retained on conflict');
}
$x=factoryFixture();$row=$x['source']['rows'][0];$row['surveyId']='survey-2';$row['orderId']='order-2';$row['unitId']='unit-2';$row['factoryNumber']='00124.26';$x['source']['rows'][]=$row;
$r=objectResult($app->preview($x));assertSameValue('indistinguishable_equipment',$r['reasonCode'],'identical equipment explained explicitly');
assertSameValue(['unit-1','unit-2'],array_column($r['candidates'],'unitId'),'both identical candidates retained');
assertSameValue(['order-1','order-2'],array_column($r['candidates'],'orderId'),'candidate order identities');
assertSameValue(['00123.26','00124.26'],array_column($r['candidates'],'factoryNumber'),'candidate exact factory numbers');
assertSameValue([400,400],array_column($r['candidates'],'capacityKg'),'candidate capacity values');
assertSameValue(['1.0','1.0'],array_column($r['candidates'],'speedMps'),'candidate speed values');
assertSameValue([9,9],array_column($r['candidates'],'stopsCount'),'candidate explicit stops');
$x['source']['rows'][1]['capacityRef']='unknown-guid';$r=objectResult($app->preview($x));
assertSameValue('unresolved_competitor',$r['reasonCode'],'unknown competitor distinct from identical equipment');
assertSameValue(['unit-1','unit-2'],array_column($r['candidates'],'unitId'),'unknown competitor remains visible');
assertSameValue([400,null],array_column($r['candidates'],'capacityKg'),'unknown capacity never guessed');
assertSameValue('unknown-guid',$r['candidates'][1]['rawRefs']['capacityRef'],'unknown reference retained for manual source investigation');

// Every problem class precedes matched, stable object identity within priority group.
$x=factoryFixture();
foreach([9=>'conflict',8=>'dictionary',7=>'fm_missing',6=>'source_missing',5=>'ambiguous'] as $id=>$kind){
    $house=$x['targets']['houses'][0];$house['id']='house-'.$id;$house['house']=(string)($id*10);$house['fiasId']=sprintf('%08d-aaaa-4aaa-8aaa-aaaaaaaaaaaa',$id);$x['targets']['houses'][]=$house;
    $object=$x['targets']['objects'][0];$object['objectId']=$id;$object['houseId']=$house['id'];if($kind==='fm_missing')$object['speedMps']=null;$x['targets']['objects'][]=$object;
    $row=$x['source']['rows'][0];$row['surveyId']='survey-'.$id;$row['orderId']='order-'.$id;$row['unitId']='unit-'.$id;$row['factoryNumber']='0000'.$id.'.26';$row['orderAddress']=$row['rawAddress']='г Москва, ул Тестовая, д '.($id*10).', корп 1, стр 2, подъезд 1а';
    if($kind==='conflict')$row['capacityRef']='capacity-630';if($kind==='dictionary')$row['capacityRef']='unmapped';if($kind==='source_missing')$row['speedRef']=null;$x['source']['rows'][]=$row;
    if($kind==='ambiguous'){$row['surveyId']='survey-'.$id.'b';$row['orderId']='order-'.$id.'b';$row['unitId']='unit-'.$id.'b';$row['factoryNumber']='00015.26';$x['source']['rows'][]=$row;}
}
$r=$app->preview($x);assertSameValue([5,6,7,8,9,1],array_column($r['objects'],'objectId'),'all discrepancy classes first, ascending stable objectId within group');
$original=$r;$x['source']['rows']=array_reverse($x['source']['rows']);$x['targets']['objects']=array_reverse($x['targets']['objects']);assertSameValue($original,$app->preview($x),'full queue order independent of input order');

// The pure seam validates envelope shape/freshness; source authority is upstream.
foreach(['snapshotId','scopeVersion'] as $key){$x=factoryFixture();$x['source'][$key]='';assertSameValue('source_not_ready',$app->preview($x)['sourceStatus'],'missing source envelope '.$key);}
foreach(['catalogRevision'] as $key){$x=factoryFixture();$x['targets'][$key]='';assertSameValue('source_not_ready',$app->preview($x)['sourceStatus'],'missing target envelope '.$key);}
$x=factoryFixture();$x['dictionary']['revision']='';assertSameValue('source_not_ready',$app->preview($x)['sourceStatus'],'missing dictionary revision');
foreach(['2026-12-14T12:00:01Z','invalid','2026-12-13T11:59:59Z','2026-02-31T12:00:00Z'] as $observed){$x=factoryFixture();$x['source']['observedAt']=$observed;assertSameValue('source_not_ready',$app->preview($x)['sourceStatus'],'invalid/future/expired observation '.$observed);}
$x=factoryFixture();$x['source']['observedAt']='2026-12-13T12:00:00Z';assertSameValue('ready',$app->preview($x)['sourceStatus'],'v2 24h budget inclusive boundary');
$x=factoryFixture();$x['source']['snapshotId']='snapshot-2';$x['targets']['catalogRevision']='catalog-2';$x['dictionary']['revision']='dict-2';$r=$app->preview($x);
assertSameValue(['snapshotId'=>'snapshot-2','scopeVersion'=>'all-orders-v1','catalogRevision'=>'catalog-2','dictionaryRevision'=>'dict-2','policyVersion'=>2],$r['inputVersions'],'reproducible dependency versions accompany advisory output');
foreach(["123.26\t","123.26\u{00a0}",'123.26 ',' 123.26'] as $number){$x=factoryFixture();$x['source']['rows'][0]['factoryNumber']=$number;assertSameValue('number_format_unknown',objectResult($app->preview($x))['status'],'preview accepts adapter-normalized exact numbers only');}
$x=factoryFixture();$x['source']['rows'][]=$x['source']['rows'][0];assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'identical transport duplicate deduplicated');assertSameValue(1,count(objectResult($app->preview($x))['candidates']),'duplicate page does not create second unit');
$x=factoryFixture();$row=$x['source']['rows'][0];$row['capacityRef']='capacity-630';$x['source']['rows'][]=$row;assertSameValue('source_not_ready',$app->preview($x)['sourceStatus'],'conflicting survey row invalidates snapshot');
$x=factoryFixture();$x['targets']['objects'][]=$x['targets']['objects'][0];assertSameValue('source_not_ready',$app->preview($x)['sourceStatus'],'duplicate target identity is not silent competitor deletion');
$x=factoryFixture();$x['targets']['houses'][]=$x['targets']['houses'][0];assertSameValue('source_not_ready',$app->preview($x)['sourceStatus'],'duplicate house identity rejected');
$x=factoryFixture();$x['source']['rows'][0]['unitId']=null;assertSameValue('order_not_qualified',objectResult($app->preview($x))['status'],'order without unit identity cannot qualify');
foreach([0,-1,'bad'] as $value){$x=factoryFixture();$x['dictionary']['capacity']['capacity-400']=$value;assertSameValue('dictionary_unknown',objectResult($app->preview($x))['status'],'malformed qualified dictionary value fails closed');}
$x=factoryFixture();$x['dictionary']['speed']['speed-1']='not-a-decimal';assertSameValue('dictionary_unknown',objectResult($app->preview($x))['status'],'invalid speed mapping cannot prove equality');

// D4 graph: known contradictions remove edges; bucket cardinality is not ambiguity.
$x=factoryFixture();$o=$x['targets']['objects'][0];$o['objectId']=2;$o['capacityKg']=630;$x['targets']['objects'][]=$o;
$row=$x['source']['rows'][0];$row['surveyId']='survey-2';$row['orderId']='order-2';$row['unitId']='unit-2';$row['factoryNumber']='00124.26';$row['capacityRef']='capacity-630';$x['source']['rows'][]=$row;
$r=$app->preview($x);assertSameValue(['qualified_unique','qualified_unique'],array_column($r['objects'],'status'),'INTENDED_RED ERP-FACTORY-NUMBER-CANDIDATES-001 separable graph must resolve 400 and630');
assertSameValue(['unit-1','unit-2'],array_column($r['objects'],'qualifiedUnitId'),'mutual unique graph selects each independently proven unit');
$x['source']['rows']=[$x['source']['rows'][0]];$r=$app->preview($x);assertSameValue('entrance_count_mismatch',objectResult($r,1)['status'],'missing order for 630 blocks incomplete group');assertSameValue('parameter_conflict',objectResult($r,2)['status'],'unmatched630 target remains visible as discrepancy');
$x=factoryFixture();$x['source']['rows'][]=$row;$r=$app->preview($x);assertSameValue('entrance_count_mismatch',objectResult($r)['status'],'extra 630 order blocks incomplete group');assertSameValue(false,isset(objectResult($r)['qualifiedUnitId']),'no selected unit for incomplete group');
$x=factoryFixture();$o=$x['targets']['objects'][0];$o['objectId']=2;$o['capacityKg']=null;$x['targets']['objects'][]=$o;$r=$app->preview($x);assertSameValue('ambiguous_equipment',objectResult($r,1)['status'],'unknown target competitor prevents artificial unique pair');

// Unknown source address/entrance is retained as a possible competitor, not dropped.
$x=factoryFixture();$row=$x['source']['rows'][0];$row['surveyId']='survey-2';$row['unitId']='unit-2';$row['orderId']='order-2';$row['factoryNumber']='00124.26';$row['rawAddress']='г Москва, ул Тестовая, д 10, корп 1, стр 2, лифт 1а';$x['source']['rows'][]=$row;
$r=$app->preview($x);assertSameValue(false,objectResult($r)['status']==='qualified_unique','unresolved lift marker remains possible competitor');
assertSameValue(['1а','lift',$row['rawAddress']],[$r['sourceRows'][1]['entrance'],$r['sourceRows'][1]['entranceKind'],$r['sourceRows'][1]['rawAddress']],'preserve original and full source lift kind');
$x['source']['rows'][1]['orderAddress']=$x['source']['rows'][1]['rawAddress']='не удалось разобрать';$r=$app->preview($x);assertSameValue('qualified_unique',objectResult($r)['status'],'unparsed source without house evidence stays review-only and does not poison known house');
assertSameValue('unparsed',$r['sourceRows'][1]['addressStatus'],'unknown source visible');

// Mandatory values are mandatory on BOTH sides, including missing on both sides.
foreach(['capacityKg'=>'capacityRef','speedMps'=>'speedRef'] as $field=>$ref){$x=factoryFixture();$x['targets']['objects'][0][$field]=null;$x['source']['rows'][0][$ref]=null;assertSameValue('parameter_unknown',objectResult($app->preview($x))['status'],'both missing '.$field.' never prove agreement');}
$x=factoryFixture();$x['source']['rows'][0]['orderId']=null;assertSameValue('order_not_qualified',objectResult($app->preview($x))['status'],'factory number alone cannot replace order identity');
foreach(['0','0.0','-1','NaN'] as $speed){$x=factoryFixture();$x['dictionary']['speed']['speed-1']=$speed;assertSameValue('dictionary_unknown',objectResult($app->preview($x))['status'],'nonpositive invalid speed mapping '.$speed);}
$x=factoryFixture();$x['dictionary']['speed']['speed-1']='1';$x['targets']['objects'][0]['speedMps']='1.00';assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'decimal exact equality independent of scale');
$x=factoryFixture();$x['dictionary']['speed']['speed-1']='1.0000000000000000001';assertSameValue('parameter_conflict',objectResult($app->preview($x))['status'],'no float rounding tolerance for distinct speed');
$x=factoryFixture();$x['targets']['objects'][0]['factoryNumber']='99999.26';$r=objectResult($app->preview($x));assertSameValue('target_already_filled',$r['status'],'filled factory number is retained, no replacement comparison');assertSameValue([],$r['discrepancies'],'factory number difference is not an equipment discrepancy');assertSameValue(null,$r['numberProposal'],'filled factory number is not proposed for replacement');

// Canonical explicit absence and typed house qualifiers are not guessed defaults.
foreach([
 ['10',null,null,'г Москва, ул Тестовая, д 10, подъезд 1а'],
 ['2/10',null,null,'г Москва, ул Тестовая, д 2/10, подъезд 1а'],
 ['10а','1',null,'г Москва, ул Тестовая, д 10а, корп 1, подъезд 1а'],
 ['10-12',null,'2','г Москва, ул Тестовая, д 10-12, стр 2, подъезд 1а'],
] as [$house,$corpus,$building,$raw]){
 $x=factoryFixture();$x['targets']['houses'][0]['house']=$house;$x['targets']['houses'][0]['corpus']=$corpus;$x['targets']['houses'][0]['building']=$building;$x['source']['rows'][0]['orderAddress']=$x['source']['rows'][0]['rawAddress']=$raw;
 assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'opaque house and explicit absent qualifiers '.$house);
}
$x=factoryFixture();$x['targets']['houses'][0]['corpus']=null;$x['targets']['houses'][0]['building']='1';$x['source']['rows'][0]['rawAddress']='г Москва, ул Тестовая, д 10, корп 1, подъезд 1а';assertSameValue(false,objectResult($app->preview($x))['status']==='qualified_unique','корпус1 never equals строение1');
$x=factoryFixture();$x['targets']['houses'][0]['streetType']='проспект';assertSameValue(false,objectResult($app->preview($x))['status']==='qualified_unique','street type remains structural identity');

echo "PASS: ERP-FACTORY-NUMBER-CANDIDATES-001 local preview and discrepancy queue\n";

$x=factoryFixture();$x['source']['rows'][0]['active']=false;assertSameValue(null,objectResult($app->preview($x))['numberProposal'],'withdrawn order is never a fill proposal');
$x=factoryFixture();$withdrawn=$x['source']['rows'][0];$withdrawn['surveyId']='withdrawn';$withdrawn['unitId']='withdrawn-unit';$withdrawn['factoryNumber']='00999.26';$withdrawn['active']=false;$withdrawn['rawAddress']='Неизвестный адрес отменённого заказа';$x['source']['rows'][]=$withdrawn;assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'known withdrawn unresolved address is not an active competitor');

$x=factoryFixture();$guid='ABCDEF01-1234-ABCD-1234-ABCDEF012345';$x['source']['rows'][0]['capacityRef']=$guid;$x['dictionary']['capacity']=[strtolower($guid)=>400];assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'SQL GUID casing does not lose dictionary value');$x['dictionary']['capacity'][$guid]=630;assertSameValue('dictionary_unknown',objectResult($app->preview($x))['status'],'conflicting case aliases stay unknown');

$x=factoryFixture();$x['now']='2026-12-14T12:00:00.100000Z';$x['source']['observedAt']='2026-12-14T11:00:00.123456Z';assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'runtime microsecond clock remains qualified');$x['source']['observedAt']='2026-12-14T12:00:00.100001Z';assertSameValue('source_not_ready',objectResult($app->preview($x))['status'],'future microsecond source not accepted');
