<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/vendor/autoload.php';
require dirname(__DIR__).'/Support/FactoryNumberReconciliationFixture.php';
use FMonitor2\InstallationProcess\{FactoryNumberLinkCommand,ProductionFactoryNumberLinkFactory,ProductionFactoryNumberReconciliationFactory,MariaDbEffectiveObjectDetails};
$f=new FactoryNumberReconciliationFixture(false);$db=$f->web->db;$p=$f->web->p;$scope=$f->scope;
try {
 $now=gmdate('Y-m-d\TH:i:s\Z');$clock=static fn()=>$now;
 $address='г Москва, ул Тестовая, д 10, корп 1, стр 2';
 $db->prepare("UPDATE `{$p}fm_maintable` SET zavnumber='0',entrance='1а',ordadr_address=?,regnumber='TEST-4512' WHERE id=4512")->execute([$address]);
 $fields=[];foreach(['weight'=>'400','speed'=>'1.0','stops'=>'9']as$k=>$v)$fields[$k]=['raw'=>$v,'display'=>$v];$json=json_encode(['schemaVersion'=>'technical-object-detail-v1','objectId'=>4512,'fields'=>$fields],JSON_THROW_ON_ERROR);
 $db->prepare("UPDATE `{$p}fm2_pilot_object_details` SET payload_json=?,content_sha256=? WHERE object_id=4512")->execute([$json,hash('sha256',$json)]);
 $input=factoryFixture();$input['now']=$now;$input['source']['observedAt']=$now;$input['targets']['objects'][0]=array_replace($input['targets']['objects'][0],['objectId'=>4512,'readableAddress'=>$address,'registrationNumber'=>'TEST-4512','factoryNumber'=>'0','detailsRevision'=>0]);
 $publisher=ProductionFactoryNumberReconciliationFactory::publisher($db,$p,$clock);assertSameValue('applied',$publisher->publish($scope,$f::id(101),0,$input)['status'],'qualified publication');
 $app=ProductionFactoryNumberLinkFactory::forDailyJob($db,$p,$clock);
 $cmd=static fn($n,$mode='auto_fill_empty')=>new FactoryNumberLinkCommand($f::id($n),$scope,1,4512,0,$mode);
 assertSameValue('would_assign',$app->execute($cmd(102,'shadow'))['status'],'shadow qualified pair');
 assertSameValue('0',MariaDbEffectiveObjectDetails::create($db,$p,$p)->read(4512)['zavnumber']['value'],'shadow preserves value');
 $db->query("UPDATE `{$p}fm_maintable` SET ordadr_address='Другой дом, 99' WHERE id=4512");
 assertSameValue('input_changed',$app->execute($cmd(103))['reasonCode'],'address changed after publication');
 $db->prepare("UPDATE `{$p}fm_maintable` SET ordadr_address=? WHERE id=4512")->execute([$address]);
 $late=ProductionFactoryNumberLinkFactory::forDailyJob($db,$p,static fn()=>gmdate('Y-m-d\TH:i:s\Z',time()+172800));
 assertSameValue('candidate_not_ready',$late->execute($cmd(104))['reasonCode'],'expired publication cannot assign');
 $result=$app->execute($cmd(105));assertSameValue('applied',$result['status'],'qualified empty assignment');
 assertSameValue('00123.26',MariaDbEffectiveObjectDetails::create($db,$p,$p)->read(4512)['zavnumber']['value'],'effective value used by consumers');
 $linked=FMonitor2\InstallationProcess\MariaDbFactoryNumberTargets::create($db,$p)->linkedNumbers();
 assertSameValue(true,in_array('00123.26',$linked,true),'daily ERP scope includes the effective link, not only the import');
 assertSameValue(false,in_array('0',$linked,true),'missing numbers do not widen the ERP scope');
 assertSameValue('system',MariaDbEffectiveObjectDetails::create($db,$p,$p)->read(4512)['zavnumber']['source'],'effective value exposes truthful system provenance');
 assertSameValue('replayed',$app->execute($cmd(105))['status'],'retry receipt');
 assertSameValue('request_id_conflict',$app->execute($cmd(105,'shadow'))['reasonCode'],'payload conflict');
 assertSameValue(1,(int)$db->query("SELECT COUNT(*) FROM `{$p}fm2_factory_number_link_events`")->fetch_column(),'one append only event');
 $event=$db->query("SELECT actor_kind,actor_user_id,actor_system_identity FROM `{$p}fm2_object_detail_edit_events` WHERE object_id=4512 ORDER BY revision DESC LIMIT 1")->fetch_assoc();
 assertSameValue(['system',null,'erp-factory-number-link-daily-v1'],array_values($event),'truthful system author');
 assertSameValue('0',$db->query("SELECT zavnumber FROM `{$p}fm_maintable` WHERE id=4512")->fetch_column(),'legacy imported evidence unchanged');
 echo "ERP-FACTORY-LINK-RUNTIME PASS\n";
}finally{$f->close();}
