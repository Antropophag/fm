<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/FactoryNumberPreviewFixture.php';
use FMonitor2\InstallationProcess\FactoryNumberMatchApplication;
$app=new FactoryNumberMatchApplication();
// Synthetic names/numbers; grammar families independently observed in saved ERP exports.
$cases=[
 ['123456, г. Москва, просп Тестовая, дом 20, корп. 3, п. 4А','проспект','20','3',null,'4а','д'],
 ['Москва г., ш Тестовая, д 2/10, подъезд 1','шоссе','2/10',null,null,'1','д'],
 ['г Москва, пер Тестовая, д 10А, стр 2, п-д 3','переулок','10а',null,'2','3','д'],
 ['г Москва, проезд Тестовая, владение 10-12, подъезд 1','проезд','10-12',null,null,'1','владение'],
 ['Россия, г. Москва, ул. Тестовая, д.10, подъезд2','ул','10',null,null,'2','д'],
 ['Российская Федерация, Москва, Тестовая улица, дом 10, корп 1, под. 2б','ул','10','1',null,'2б','д'],
 ['123456, Москва г, Тестовая б-р, д 10, п-д 2','бульвар','10',null,null,'2','д'],
 ['город Москва, наб Тестовая, дом 10, подъезд 1','набережная','10',null,null,'1','д'],
 ['Москва, пл Тестовая, д 10, подъезд 1','площадь','10',null,null,'1','д'],
 ['г.Москва, Тестовая аллея, д.10, подъезд 1','аллея','10',null,null,'1','д'],
 ['г Москва, тупик Тестовая, д 10, подъезд 1','тупик','10',null,null,'1','д'],
 ['РФ, г Москва, линия Тестовая, д 10, подъезд 1','линия','10',null,null,'1','д'],
 ['г Москва, пр-кт Тестовая, д 10, к 1, с 2, п 3','проспект','10','1','2','3','д'],
 ['г Москва, пр-д Тестовая, д 10, п. 1','проезд','10',null,null,'1','д'],
];
foreach($cases as [$raw,$type,$house,$corpus,$building,$entrance,$houseType]){
 $x=factoryFixture();$x['source']['rows'][0]['rawAddress']=$raw;$x['targets']['houses'][0]=array_replace($x['targets']['houses'][0],['streetType'=>$type,'house'=>$house,'corpus'=>$corpus,'building'=>$building,'houseType'=>$houseType]);$x['targets']['objects'][0]['entrance']=$entrance;
 $r=$app->preview($x);assertSameValue('qualified_unique',objectResult($r)['status'],'INTENDED_RED ERP-FACTORY-NUMBER-CANDIDATES-001 postal grammar '.$raw);
 assertSameValue(['local_exact',$entrance,'entrance',$raw],[$r['sourceRows'][0]['method'],$r['sourceRows'][0]['entrance'],$r['sourceRows'][0]['entranceKind'],$r['sourceRows'][0]['rawAddress']],'grammar retains full unit/original and canonical exact method');
 assertSameValue(0,$r['paidRequests'],'grammar is free');
}
foreach(['ул','улица','ул.'] as $type){$x=factoryFixture();$x['targets']['houses'][0]['street']='2-я Тестовая';$x['source']['rows'][0]['rawAddress']='г Москва, '.$type.' 2-я Тестовая, д 10, корп 1, стр 2, подъезд 1а';assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'ordinal street token preserved, marker '.$type);}
foreach(['Россия, Образцовая обл., г Тестоград, ул Тестовая, д 10, подъезд 1','Московская обл., г Тестоград, ул Тестовая, д 10, подъезд 1','г Казань, ул Тестовая, д 10, подъезд 1'] as $raw){$x=factoryFixture();$x['source']['rows'][0]['rawAddress']=$raw;$r=$app->preview($x);assertSameValue('no_target',$r['sourceRows'][0]['addressStatus'],'parsed explicit foreign geography free scoped exclusion');assertSameValue(false,objectResult($r)['status']==='qualified_unique','foreign city never matched as Moscow');}
foreach(['ул Тестовая, д 10, подъезд 1а','г Москва, ул Тестовая, д 10','г Москва, ул Тестовая, д 10, подъезды 1-2','г Москва, ул Тестовая, д 10, подъезд 1 или 2','помещение у парка','г Москва, ул Тестовая, д 10, неизвестный признак, подъезд 1а'] as $raw){$x=factoryFixture();$x['source']['rows'][0]['rawAddress']=$raw;$r=$app->preview($x);assertSameValue(false,objectResult($r)['status']==='qualified_unique','unknown/missing/extra components cannot qualify');assertSameValue(false,$r['sourceRows'][0]['addressStatus']==='no_target','unknown is not cheap foreign exclusion');assertSameValue($raw,$r['sourceRows'][0]['rawAddress'],'unparsed input visible intact');}
foreach(['лифт 1а','лифт №1а','л.1а'] as $unit){$x=factoryFixture();$raw='г Москва, ул Тестовая, д 10, корп 1, стр 2, '.$unit;$x['source']['rows'][0]['rawAddress']=$raw;$r=$app->preview($x);assertSameValue(['1а','lift'],[$r['sourceRows'][0]['entrance'],$r['sourceRows'][0]['entranceKind']],'lift aliases retain different kind');assertSameValue(false,objectResult($r)['status']==='qualified_unique','lift marker never means entrance');}
$x=factoryFixture();$x['source']['rows'][0]['address_ref']=$x['targets']['houses'][0]['fiasId'];$x['source']['rows'][0]['rawAddress']='г Казань, ул Тестовая, д 10, подъезд 1а';assertSameValue(false,objectResult($app->preview($x))['status']==='qualified_unique','internal1C classifier UUID is not authoritative house FIAS');
$x=factoryFixture();$x['targets']['houses'][0]['houseType']='владение';assertSameValue(false,objectResult($app->preview($x))['status']==='qualified_unique','house type mismatch is not ignored');

// Full aliases are source grammar too; names beginning with Г must remain street names.
foreach(['проспект','шоссе','переулок','бульвар','набережная','площадь'] as $type){
 foreach([$type.' Гранитная','Гранитная '.$type] as $street){$x=factoryFixture();$x['targets']['houses'][0]['street']='Гранитная';$x['targets']['houses'][0]['streetType']=$type;$x['source']['rows'][0]['rawAddress']='г. Москва, '.$street.', д.10, корп.1, стр.2, подъезд 1а';assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'INTENDED_RED ERP-FACTORY-NUMBER-CANDIDATES-001 full postal aliases '.$street);}
}
$x=factoryFixture();$x['source']['rows'][0]['rawAddress']='г.Москва,ул.Тестовая,д.10,корп.1,стр.2,п.1а';assertSameValue('qualified_unique',objectResult($app->preview($x))['status'],'dot is a bounded marker even without following whitespace');
foreach([
 'г Москва, ул Тестовая, д 11, д 10, корп 1, стр 2, подъезд 1а',
 'г Москва, ул Тестовая, д 10, корп 2, корп 1, стр 2, подъезд 1а',
 'г Москва, ул Тестовая, д 10, корп 1, стр 3, стр 2, подъезд 1а',
 'г Москва, ул Тестовая, д 10, корп 1, стр 2, подъезд 2, подъезд 1а',
 'г Москва, ул Тестовая, д 10, корп 1, стр 2, лифт 2, подъезд 1а',
 'г Москва, ул Тестовая, д 10, корп 1, стр 2, подъезд 1а, подъезд 1а',
 'г Москва, ул Тестовая, д 10, д 11, корп 1, стр 2, подъезд 1а',
 'г Москва, ул Тестовая, д 10, корп 1, корп 2, стр 2, подъезд 1а',
 'г Москва, ул Тестовая, д 10, корп 1, стр 2, стр 3, подъезд 1а',
 'г Москва, ул Тестовая, д 10, корп 1, стр 2, подъезд 1а, подъезд 2',
 'г Москва, ул Тестовая, д 10, корп 1, стр 2, подъезд 1а, лифт 2',
] as $raw){$x=factoryFixture();$x['source']['rows'][0]['rawAddress']=$raw;$r=$app->preview($x);assertSameValue(false,objectResult($r)['status']==='qualified_unique','duplicate/mixed structural marker cannot be overwritten by last token');assertSameValue(false,$r['sourceRows'][0]['addressStatus']==='no_target','conflicting input is review, not foreign');}
$x=factoryFixture();$x['source']['rows'][0]['rawAddress']='Московская обл., г Москва, ул Тестовая, д 10, корп 1, стр 2, подъезд 1а';assertSameValue(false,$app->preview($x)['sourceRows'][0]['addressStatus']==='no_target','contradictory region/city must stay UNKNOWN');
foreach(['area','settlement'] as $level){$x=factoryFixture();$x['targets']['houses'][0][$level]='Синтетическое поселение';$r=$app->preview($x);assertSameValue(false,objectResult($r)['status']==='qualified_unique','missing explicit canonical locality is not inferred from sole target: '.$level);}


// A known house with a missing/unsupported unit is local uncertainty, not an unknown address everywhere.
foreach(['','Лифт 1.1','Лифт 1,1'] as $unit){
 $x=factoryFixture();$house=$x['targets']['houses'][0];$house['id']='house-2';$house['house']='20';$house['fiasId']='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';$x['targets']['houses'][]=$house;
 $object=$x['targets']['objects'][0];$object['objectId']=2;$object['houseId']='house-2';$x['targets']['objects'][]=$object;
 $row=$x['source']['rows'][0];$row['surveyId']='survey-2';$row['orderId']='order-2';$row['unitId']='unit-2';$row['factoryNumber']='00124.26';$row['rawAddress']='Город Москва, ул Тестовая, д 20, корп 1, стр 2'.($unit===''?'':', '.$unit);$x['source']['rows'][]=$row;
 $r=$app->preview($x);assertSameValue('qualified_unique',objectResult($r,1)['status'],'INTENDED_RED ERP-FACTORY-NUMBER-CANDIDATES-001 known other house does not block unrelated target');
 assertSameValue(false,objectResult($r,2)['status']==='qualified_unique','missing/unsupported unit remains review in its own house');
 $parsed=$r['sourceRows'][1];assertSameValue('house-2',$parsed['houseId'],'known house retained despite unresolved unit');
 assertSameValue(['москва','тестовая','20','1','2'],array_map(static fn(string$key):string=>mb_strtolower((string)($parsed['components'][$key]??'')),['city','street','house','corpus','building']),'admin receives actual parsed components');
 if($unit!=='')assertSameValue([str_contains($unit,',')?'1,1':'1.1','lift'],[$parsed['entrance'],$parsed['entranceKind']],'full non-entrance label is preserved, never truncated');
}

echo "PASS: ERP-FACTORY-NUMBER-CANDIDATES-001 observed postal grammar families\n";
