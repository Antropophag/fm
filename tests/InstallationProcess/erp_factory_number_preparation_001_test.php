<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/Support/FactoryNumberPreviewFixture.php';
use FMonitor2\InstallationProcess\{FactoryNumberSnapshotPreparation,FactoryNumberMatchApplication};
$p=new FactoryNumberSnapshotPreparation();$input=factoryFixture();$guid=$input['targets']['houses'][0]['fiasId'];
$input['targets']['objects'][0]['readableAddress']='Тестовая ул. 10 к.1';$input['targets']['objects'][0]['registrationNumber']='R-1';$input['targets']['objects'][0]['houseId']='unresolved-object-1';$input['targets']['houses']=[];
$current=[['objectId'=>1,'address'=>'Тестовая ул. 10 к.1','registrationNumber'=>'R-1','entrance'=>'1а','factoryNumber'=>'0','capacityKg'=>400,'speedMps'=>'1.0','stopsCount'=>9,'detailsRevision'=>0]];
$input['source']['rows'][0]['rawAddress']='г Москва, ул Прежнее название, д 10, корп 1, подъезд 1а';
$bindings=[['object_id'=>1,'house_fias_id'=>$guid,'registration_number'=>'R-1','source_json'=>json_encode(['fields'=>['address'=>$current[0]['address'],'entrance'=>'1а','year'=>2027],'evidence'=>['house_fias_id'=>$guid,'region'=>'Москва','city'=>'Москва','street'=>'Тестовая','street_type'=>'ул','house'=>'10','house_type'=>'д','block_type'=>'к','block'=>'1']])]];
$order=['erp_id'=>'bbbbbbbb-bbbb-abbb-1bbb-bbbbbbbbbbbb','deleted'=>0,'number'=>'00123.26','address'=>$input['source']['rows'][0]['rawAddress'],'address_value'=>json_encode(['houseId'=>$guid,'value'=>$input['source']['rows'][0]['rawAddress']])];
$prepared=$p->prepare($input,$current,$bindings,[],[$order]);
assertSameValue($guid,$prepared['targets']['houses'][0]['fiasId'],'saved native FIAS retained');assertSameValue('saved_fm_components',$prepared['targets']['houses'][0]['provenance'],'saved components reused, not re-purchased');
assertSameValue('2027',$prepared['targets']['objects'][0]['program'],'real FM program retained');assertSameValue('Тестовая',$prepared['targets']['houses'][0]['street'],'saved canonical street');
assertSameValue('erp_order_delivery_house_v1',$prepared['source']['rows'][0]['houseEvidence']['kind'],'typed order delivery evidence');
$r=(new FactoryNumberMatchApplication())->preview($prepared);assertSameValue(1,count(objectResult($r)['candidates']),'house FIAS resolves alternate street wording');assertSameValue('erp_order_delivery_house',$r['sourceRows'][0]['method'],'explicit provenance visible');assertSameValue('1а',$r['sourceRows'][0]['entrance'],'full entrance retained');assertSameValue(0,$r['paidRequests'],'no paid calls');
assertSameValue($prepared,$p->prepare($input,$current,$bindings,[],[$order]),'deterministic preparation');
$changed = $current;
$changed[0]['stopsCount'] = '09';
$changed[0]['floors'] = 9;
$missing = $p->prepare($prepared, $changed, $bindings, [], [$order]);
assertSameValue(null, $missing['targets']['objects'][0]['stopsCount'], 'invalid input cannot be coerced or inherited from a previous snapshot');
assertSameValue('stops_required', objectResult((new FactoryNumberMatchApplication())->preview($missing))['status'], 'address evidence never replaces stops');
$changed[0]['stopsCount'] = '9';
$restored = $p->prepare($missing, $changed, $bindings, [], [$order]);
assertSameValue(9, $restored['targets']['objects'][0]['stopsCount'], 'new explicit stops are used at the next rematch');
foreach(['deleted','bad_json','stale_json','other_number','conflicting_house']as$case){$bad=$order;$orders=[];
 if($case==='deleted')$bad['deleted']=1;if($case==='bad_json')$bad['address_value']='{';if($case==='stale_json')$bad['address_value']=json_encode(['houseId'=>$guid,'value'=>'другой адрес']);if($case==='other_number')$bad['number']='99999.26';if($case==='conflicting_house'){$orders[]=$order;$bad['erp_id']='cccccccc-cccc-4ccc-8ccc-cccccccccccc';$bad['address_value']=json_encode(['houseId'=>'dddddddd-dddd-4ddd-8ddd-dddddddddddd','value'=>$bad['address']]);}$orders[]=$bad;
 $out=$p->prepare($input,$current,$bindings,[],$orders);assertSameValue(false,isset($out['source']['rows'][0]['houseEvidence']),'reject unproven order house: '.$case);
}
$changed=$current;$changed[0]['address']='Другая ул. 99';$out=$p->prepare($input,$changed,$bindings);assertSameValue('unresolved',$out['targets']['objects'][0]['houseEvidenceStatus'],'FM address edit invalidates old house binding');
$changed=$current;$changed[0]['entrance']='2';$out=$p->prepare($input,$changed,$bindings);assertSameValue($guid,$out['targets']['houses'][0]['fiasId'],'entrance edit does not discard the known house');
$legacy=[['regnumber'=>'R-1','ordadr_address'=>$current[0]['address'],'ordadr'=>$guid]];$out=$p->prepare($input,$current,[],$legacy);assertSameValue($guid,$out['targets']['houses'][0]['fiasId'],'retained legacy reference works without invented FIAS');
$again=$p->prepare($out,$current,[]);assertSameValue($out,$again,'repeat refresh requires no legacy seed again');
$unparseable=$current;$unparseable[0]['address']='Сложное название дома';$legacy[0]['ordadr_address']=$unparseable[0]['address'];$out=$p->prepare($input,$unparseable,[],$legacy);assertSameValue($guid,$out['targets']['houses'][0]['fiasId'],'known FIAS survives incomplete local parsing');assertSameValue(null,$out['targets']['houses'][0]['house'],'no house number fabricated');
$stale=$prepared;$stale['source']['rows'][0]['rawAddress']='г Москва, ул Другая, д 99, подъезд 1а';assertSameValue([],objectResult((new FactoryNumberMatchApplication())->preview($stale))['candidates'],'source text edit invalidates order evidence');
foreach(['подъезд 1, 2','подъезд 1,2','подъезд 1.1','подъезд 1-2','подъезд 1 или 2','подъезд 1, подъезд 2']as$unit){
 $x=$input;$x['source']['rows'][0]['rawAddress']='г Москва, служебная пометка, ул Тестовая, д 10, корп 1, '.$unit;
 $order2=$order;$order2['address']=$x['source']['rows'][0]['rawAddress'];$order2['address_value']=json_encode(['houseId'=>$guid,'value'=>$order2['address']]);$out=$p->prepare($x,$current,$bindings,[],[$order2]);$r=(new FactoryNumberMatchApplication())->preview($out);assertSameValue(null,$r['sourceRows'][0]['entrance'],'structured house never truncates an ambiguous entrance');assertSameValue(null,objectResult($r)['numberProposal'],'ambiguous unit does not propose a number');
}
$x=$input;$x['source']['rows'][0]['rawAddress']='г Москва, ул Тестовая, д 10, корп 1, подъезд 1а';$order2=$order;$otherGuid='dddddddd-dddd-4ddd-8ddd-dddddddddddd';$order2['address']=$x['source']['rows'][0]['rawAddress'];$order2['address_value']=json_encode(['houseId'=>$otherGuid,'value'=>$order2['address']]);$out=$p->prepare($x,$current,$bindings,[],[$order2]);$other=$out['targets']['houses'][0];$other['id']='other-house';$other['fiasId']=$otherGuid;$other['street']='Другая';$out['targets']['houses'][]=$other;$r=objectResult((new FactoryNumberMatchApplication())->preview($out));assertSameValue(1,count($r['candidates']),'text match remains visible when structured ID contradicts it');assertSameValue('address_reference_conflict',$r['status'],'conflicting house references surfaced');assertSameValue(null,$r['numberProposal'],'house conflict never proposes filling');
echo "ERP-FACTORY-PREPARATION PASS\n";
