<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/vendor/autoload.php';require dirname(__DIR__).'/Support/FactoryNumberPreviewFixture.php';
use FMonitor2\InstallationProcess\ProductionFactoryNumberReconciliationFactory as Factory;
assertSameValue(true,class_exists(Factory::class),'INTENDED_RED ERP-PUBLICATION-LIMITS application absent');
// Bounded maximum-envelope qualification, not a local full suite or live source scan.
ini_set('memory_limit','512M');
require dirname(__DIR__).'/Yii2/PreopeningFixture.php';$f=new PreopeningFixture(dirname(__DIR__,2));$db=$f->db;$p=$f->p;
$id=static fn(int$n):string=>sprintf('77777777-7777-4777-8777-%012d',$n);$scope=hash('sha256','limits');
$clock=static fn():string=>'2026-12-14T12:00:00Z';
$state=static function()use($db,$p):array{$out=[];foreach(['fm2_factory_match_runs','fm2_factory_match_chunks','fm2_factory_match_heads','fm2_factory_match_rematch']as$t)$out[$t]=$db->query("SELECT * FROM `{$p}{$t}`")->fetch_all(MYSQLI_ASSOC);return$out;};
$items=static function(string$run,string$kind)use($db,$p):int{$s=$db->prepare("SELECT COALESCE(SUM(item_count),0) FROM {$p}fm2_factory_match_chunks WHERE run_id=? AND kind=?");$s->execute([$run,$kind]);return(int)$s->get_result()->fetch_column();};
try{
 FMonitor2\InstallationProcess\FactoryNumberAddressCorrectionPermissionProvisioning::apply($db,$p);$role=(int)$db->query("SELECT role_id FROM {$p}fm2_pilot_roles WHERE code='erp_factory_reconciler'")->fetch_column();$db->query("INSERT INTO {$p}fm2_pilot_user_roles(user_id,role_id,origin,assigned_at) VALUES(94,$role,'fixture','2026-12-14T12:00:00Z')");
 $publisher=Factory::publisher($db,$p,$clock);$app=Factory::corrections($db,$p,$clock);
 $input=factoryFixture();$input['targets']['objects'][0]['objectId']=4512;$input['now']='2099-01-01T00:00:00Z';
 assertSameValue('applied',$publisher->publish($scope,$id(1),0,$input)['status'],'server accepts fresh snapshot despite hostile caller clock');assertSameValue('qualified_unique',$app->read(94,$scope,[])['rows'][0]['status'],'server clock controls qualification');
 $input['now']='1900-01-01T00:00:00Z';assertSameValue('replayed',$publisher->publish($scope,$id(1),0,$input)['status'],'caller now excluded from semantic replay fingerprint');
 $before=$state();
 foreach([['source','rows',100001],['targets','objects',100001],['targets','houses',20001]]as[$owner,$collection,$limit]){$bad=$input;$template=$bad[$owner][$collection][0];$bad[$owner][$collection]=[];for($i=1;$i<=$limit;$i++){$entry=$template;if($collection==='objects')$entry['objectId']=$i;if($collection==='houses'){$entry['id']='house-'.$i;$entry['fiasId']=sprintf('%08x-aaaa-4aaa-8aaa-aaaaaaaaaaaa',$i);$entry['house']=(string)$i;}$bad[$owner][$collection][]=$entry;}assertSameValue('invalid',$publisher->publish($scope,$id(2),1,$bad)['status'],'reject count over '.$owner.'.'.$collection);assertSameValue($before,$state(),'count rejection zero persistence');unset($bad);}
 $bad=$input;$bad['source']['rows'][0]['rawAddress']=str_repeat('x',4194304);assertSameValue('invalid',$publisher->publish($scope,$id(2),1,$bad)['status'],'oversize single item cannot fit bounded page');assertSameValue($before,$state(),'oversize no partial manifest');unset($bad);
 foreach([['source','scalar'],['targets',null],['dictionary',[]]]as[$key,$value]){$bad=$input;$bad[$key]=$value;assertSameValue('invalid',$publisher->publish($scope,$id(2),1,$bad)['status'],'malformed envelope '.$key);assertSameValue($before,$state(),'shape rejection no writes');}unset($bad,$before);
 // The transport can repeat an exact row: retain the complete original input but dedup graph nodes.
 $many=$input;$many['source']['rows']=array_fill(0,100000,$input['source']['rows'][0]);assertSameValue('applied',$publisher->publish($scope,$id(2),1,$many)['status'],'inclusive100000 source boundary');assertSameValue(100000,$items($id(2),'source'),'raw source pages not truncated');unset($many);
 $many=$input;$many['source']['rows']=[];$many['source']['qualified']=false;$many['source']['complete']=false;$many['targets']['objects']=[];
 for($i=1;$i<=100000;$i++){$o=$input['targets']['objects'][0];$o['objectId']=$i;$many['targets']['objects'][]=$o;}
 assertSameValue('applied',$publisher->publish($scope,$id(3),2,$many)['status'],'inclusive100000 target boundary');assertSameValue(100000,$items($id(3),'targets'),'target input pages not truncated');unset($many);
 $readStarted=hrtime(true);$last=$app->read(94,$scope,['pageSize'=>100,'page'=>1000]);assertSameValue(true,(hrtime(true)-$readStarted)/1e9<30,'indexed100000-target page stays within HTTP read budget');assertSameValue([100000,100,100000],[$last['total'],count($last['rows']),$last['rows'][99]['objectId']],'last object remains readable after bounded publication');unset($last);
 $many=$input;$many['source']['rows']=[];$many['source']['qualified']=false;$many['source']['complete']=false;$many['targets']['objects']=[];$many['targets']['houses']=[];
 for($i=1;$i<=20000;$i++){$h=$input['targets']['houses'][0];$h['id']='house-'.$i;$h['fiasId']=sprintf('%08x-aaaa-4aaa-8aaa-aaaaaaaaaaaa',$i);$h['house']=(string)$i;$many['targets']['houses'][]=$h;}
 assertSameValue('applied',$publisher->publish($scope,$id(4),3,$many)['status'],'inclusive20000 house boundary');assertSameValue(20000,$items($id(4),'houses'),'house input pages not truncated');unset($many);
 assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_factory_match_chunks WHERE item_count>128 OR OCTET_LENGTH(payload_json)>4194304")->fetch_column(),'every stored chunk within both bounds');
 echo "ERP-PUBLICATION-LIMITS PASS\n";
}finally{$f->close();}
