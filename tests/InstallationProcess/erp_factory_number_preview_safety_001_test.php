<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/vendor/autoload.php';require dirname(__DIR__).'/Support/FactoryNumberPreviewFixture.php';
$app=new FMonitor2\InstallationProcess\FactoryNumberMatchApplication();
$pair = factoryFixture();
$first = $pair['source']['rows'][0];
$pair['source']['rows'][0]['orderAddress'] = '123456, '.$first['rawAddress'];
$pair['source']['rows'][0]['acceptanceDate'] = '2026-01-01';
$pair['targets']['objects'][0]['plannedStartDate'] = '2026-04-02';
$checkPair = static fn(array $input) => objectResult($app->preview($input));
assertSameValue('early_acceptance', $checkPair($pair)['status'], '91 calendar days require review');
$pair['targets']['objects'][0]['actualStartDate'] = '2026-04-01';
assertSameValue('qualified_unique', $checkPair($pair)['status'], 'actual start wins at 90 days; postal index ignored');
$pair['targets']['objects'][] = array_replace($pair['targets']['objects'][0], ['objectId'=>2, 'capacityKg'=>630]);
assertSameValue('entrance_count_mismatch', $checkPair($pair)['status'], 'another model still counts');
$pair['source']['rows'][] = array_replace($pair['source']['rows'][0], ['surveyId'=>'survey-2','orderId'=>'order-2','unitId'=>'unit-2','factoryNumber'=>'00456.26','capacityRef'=>'capacity-630']);
assertSameValue(['qualified_unique','qualified_unique'],array_column($app->preview($pair)['objects'],'status'),'two distinct lifts are eligible');
$pair['source']['rows'][0]['orderAddress'] .= 'б';
assertSameValue('order_address_conflict', $checkPair($pair)['status'], 'contradictory order address blocks even an exact lift');
$pair['targets']['objects'][0]['factoryNumber']='00123.26';
assertSameValue('order_address_conflict', $checkPair($pair)['existingNumberCheck'], 'existing number flagged only');
$pair = factoryFixture();
$pair['source']['rows'][0]['acceptanceDate']='2026-03-15';
assertSameValue('acceptance_date_unknown', $checkPair($pair)['status'], 'act without any reference date requires review');
unset($pair['source']['rows'][0]['acceptanceDate']);
assertSameValue('order_evidence_missing', $checkPair($pair)['status'], 'old retained snapshot cannot authorize a new link');
$pair = factoryFixture();
$pair['targets']['objects'][] = array_replace($pair['targets']['objects'][0], ['objectId'=>2, 'entrance'=>'1', 'factoryNumber'=>'00123.26']);
assertSameValue('number_in_use', $checkPair($pair)['status'], 'occupied number in another entrance vetoes selection');
$pair['targets']['objects'][1]['factoryNumber']=null;
$pair['source']['rows'][]=array_replace($first, ['surveyId'=>'survey-2','orderId'=>'order-2','unitId'=>'unit-2','factoryNumber'=>'00456.26','rawAddress'=>str_replace('1а','1',$first['rawAddress'])]);
assertSameValue(['order_address_conflict','order_address_conflict'], array_column($app->preview($pair)['objects'],'status'), 'both locations of disputed equipment require review');
unset($pair, $first, $checkPair);
$x=factoryFixture();foreach([3,2]as$id){$r=$x['source']['rows'][0];$r['surveyId']='survey-'.$id;$r['unitId']='unit-'.$id;$r['orderId']='order-'.$id;$r['factoryNumber']='0014'.$id.'.26';$r['orderAddress']=$r['rawAddress']='неопределённый адрес '.$id;$x['source']['rows'][]=$r;}
$r=$app->preview($x);assertSameValue(['qualified_unique',false],array_values(array_intersect_key(objectResult($r),['status'=>true,'usesUnresolvedCandidates'=>true])),'unrelated unparsed addresses do not poison exact known house');assertSameValue(['unit-1'],array_column(objectResult($r)['candidates'],'unitId'),'local candidates not Cartesian-expanded');assertSameValue(['unit-2','unit-3'],array_column($r['unresolvedCandidates'],'unitId'),'unresolved rows remain visible for address review');
$x['source']['rows']=array_reverse($x['source']['rows']);assertSameValue($r,$app->preview($x),'unknown order stable');
$x['source']['rows']=array_values(array_filter($x['source']['rows'],static fn(array$r):bool=>$r['unitId']!=='unit-1'));$onlyUnknown=$app->preview($x);assertSameValue(['no_candidate',false,[]],[objectResult($onlyUnknown)['status'],objectResult($onlyUnknown)['usesUnresolvedCandidates'],objectResult($onlyUnknown)['candidates']],'unknown cross-house rows create no candidate or global blocker');assertSameValue(['unit-2','unit-3'],array_column($onlyUnknown['unresolvedCandidates'],'unitId'),'all unknown rows remain in source review queue');
$x=factoryFixture();$row=$x['source']['rows'][0];$row['surveyId']='survey-2';$row['orderId']='order-2';$x['source']['rows'][]=$row;
assertSameValue('source_not_ready',$app->preview($x)['sourceStatus'],'same unit across distinct survey observations requires upstream reconciliation');
assertSameValue(false,objectResult($app->preview($x))['status']==='qualified_unique','duplicate unit never selects a survey arbitrarily');
$x=factoryFixture();$x['source']['rows'][0]['factoryNumber']='0';$row=$x['source']['rows'][0];$row['surveyId']='survey-2';$row['orderId']='order-2';$row['unitId']='unit-2';$row['capacityRef']='capacity-630';$x['source']['rows'][]=$row;
assertSameValue('number_format_unknown',objectResult($app->preview($x))['status'],'multiple sentinel0 values do not create an identity conflict');
// Empty addresses are retained for audit, not materialized as unresolved equipment.
$x=factoryFixture();
$x['source']['rows'][0]['rawAddress']=" \u{00a0}\t";
$r=$app->preview($x);
assertSameValue(['no_candidate',[],1],[objectResult($r)['status'],$r['unresolvedCandidates'],count($r['sourceRows'])],'blank source retained without a candidate');
$x['corrections']['survey-1']=[
    'sourceAddressSha256'=>hash('sha256',$x['source']['rows'][0]['rawAddress']),
    'houseId'=>$x['targets']['houses'][0]['id'],'catalogRevision'=>$x['targets']['catalogRevision'],
    'entrance'=>'1а','entranceKind'=>'entrance','method'=>'manual_address',
];
$corrected=$app->preview($x);
assertSameValue('matched',$corrected['sourceRows'][0]['addressStatus'],'valid address correction can recover a blank');
assertSameValue('order_address_conflict',objectResult($corrected)['status'],'correction does not prove agreement of the original documents');
// Malformed transport structure must be rejected before array casts, decoding or graph work.
$bad=[];
foreach(['source','targets','dictionary','corrections']as$key){$x=factoryFixture();$x[$key]='scalar';$bad[$key]=$x;}
foreach([['source','rows'],['targets','houses'],['targets','objects']]as[$owner,$key]){
 foreach(['scalar',[null],['indexed'=>factoryFixture()[$owner][$key][0]]]as$i=>$value){$x=factoryFixture();$x[$owner][$key]=$value;$bad[$owner.'.'.$key.'.'.$i]=$x;}
}
foreach(['capacity','speed','stops']as$key){$x=factoryFixture();$x['dictionary'][$key]='scalar';$bad['map '.$key]=$x;}
foreach(['id','fiasId','provenance','region','city','street','house','corpus','building']as$key){$x=factoryFixture();unset($x['targets']['houses'][0][$key]);$bad['missing house '.$key]=$x;}
foreach(['objectId','houseId','program','entrance','capacityKg','speedMps','stopsCount','factoryNumber']as$key){$x=factoryFixture();unset($x['targets']['objects'][0][$key]);$bad['missing object '.$key]=$x;}
foreach(['surveyId','rawAddress','active','orderQualified']as$key){$x=factoryFixture();unset($x['source']['rows'][0][$key]);$bad['missing source '.$key]=$x;}
foreach([['targets','objects','objectId'],['targets','objects','entrance'],['targets','houses','house'],['source','rows','rawAddress'],['source','rows','capacityRef']]as[$owner,$list,$key]){$x=factoryFixture();$x[$owner][$list][0][$key]=['nested'];$bad['nested '.$owner.'.'.$key]=$x;}
set_error_handler(static function(int$severity,string$message,string$file,int$line):never{throw new ErrorException($message,0,$severity,$file,$line);});
try{foreach($bad as$label=>$input){$result=$app->preview($input);assertSameValue('source_not_ready',$result['sourceStatus'],'malformed '.$label);assertSameValue(0,$result['paidRequests'],'malformed no IO '.$label);foreach($result['objects']as$object)assertSameValue(false,isset($object['qualifiedUnitId'])||$object['status']==='qualified_unique','malformed has no qualification '.$label);}}finally{restore_error_handler();}
// Representation size is linear for a realistic multi-object multi-unknown batch.
$x=factoryFixture();$x['source']['rows']=[];$x['targets']['objects']=[];
for($i=1;$i<=5000;$i++){$row=factoryFixture()['source']['rows'][0];$row['surveyId']='s-'.$i;$row['unitId']='u-'.$i;$row['orderId']='o-'.$i;$row['factoryNumber']='900'.$i.'.26';$row['orderAddress']=$row['rawAddress']='Неизвестный адрес '.$i;$x['source']['rows'][]=$row;$object=factoryFixture()['targets']['objects'][0];$object['objectId']=$i;$x['targets']['objects'][]=$object;}
$r=$app->preview($x);assertSameValue([5000,5000,5000],[count($r['objects']),count($r['sourceRows']),count($r['unresolvedCandidates'])],'complete linear evidence');
foreach($r['objects']as$o)assertSameValue(['no_candidate',false,[]],[$o['status'],$o['usesUnresolvedCandidates'],$o['candidates']],'unparsed cross-house evidence never blocks unrelated object');
assertSameValue(true,strlen(json_encode($r,JSON_THROW_ON_ERROR))<16000000,'bounded serialization instead of25million candidate copies');
echo "ERP-PREVIEW-SAFETY PASS\n";
