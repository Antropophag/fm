<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/vendor/autoload.php';
assertSameValue(true,method_exists(FMonitor2\InstallationProcess\FactoryNumberAddressCorrectionApplication::class,'scopes'),'INTENDED_RED ERP-RECONCILIATION-PROJECTION scopes absent');
require dirname(__DIR__).'/Support/FactoryNumberReconciliationFixture.php';$f=new FactoryNumberReconciliationFixture();$web=$f->web;$db=$web->db;$p=$web->p;$scope=$f->scope;
$app=FMonitor2\InstallationProcess\ProductionFactoryNumberReconciliationFactory::corrections($db,$p,static fn():string=>gmdate('Y-m-d\TH:i:s\Z'));
try{
 $before=[];foreach(['fm2_factory_match_heads','fm2_factory_match_rematch','fm2_factory_address_events','fm2_factory_match_receipts']as$t)$before[$t]=$db->query("SELECT * FROM `{$p}{$t}`")->fetch_all(MYSQLI_ASSOC);
 foreach([0,95]as$actor)assertSameValue('rejected',$app->scopes($actor)['status'],'no scope enumeration without permission');
 $list=$app->scopes(18);assertSameValue(['ok',[$scope]],[$list['status'],array_column($list['scopes'],'scopeKey')],'deterministic available scopes');assertSameValue(1,$list['scopes'][0]['revision'],'scope revision');assertSameValue(true,is_string($list['scopes'][0]['label'])&&$list['scopes'][0]['label']!=='','human scope label');
 $rows=$app->read(18,$scope,['status'=>'','program'=>''])['rows'];assertSameValue([4512,4513],array_column($rows,'objectId'),'empty filters mean all');assertSameValue([true,false],array_column($rows,'canEditFm'),'existing edit permission AND actual case required');assertSameValue('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',$rows[0]['house']['fiasId'],'canonical house projection');
 assertSameValue([false,false],array_column($app->read(94,$scope,[])['rows'],'canEditFm'),'reconcile access never grants FM editing');assertSameValue($f->input['source']['observedAt'],$app->read(18,$scope,[])['observedAt'],'observed source time');
 assertSameValue(2,$app->read(18,$scope,['view'=>'source','program'=>'2027'])['total'],'source list remains available in declared FM program context');assertSameValue(0,$app->read(18,$scope,['view'=>'source','program'=>'2099'])['total'],'unknown target program gives no scope rows');
 $role=(int)$db->query("SELECT role_id FROM {$p}fm2_pilot_roles WHERE code='erp_factory_reconciler'")->fetch_column();$db->query("UPDATE {$p}fm2_pilot_roles SET status=0 WHERE role_id=$role");assertSameValue('rejected',$app->scopes(18)['status'],'inactive role cannot enumerate scopes');$db->query("UPDATE {$p}fm2_pilot_roles SET status=1 WHERE role_id=$role");
 foreach($before as$t=>$expected)assertSameValue($expected,$db->query("SELECT * FROM `{$p}{$t}`")->fetch_all(MYSQLI_ASSOC),'all projections read only');
 $command=['action'=>'correct','surveyId'=>'survey-1','eventId'=>null,'expectedRevision'=>0,'houseId'=>'house-1','entrance'=>'1а','entranceKind'=>'entrance','reason'=>'Проверен дом'];$preview=$app->preview(18,$scope,$command);assertSameValue('ready',$preview['status'],'epoch fixture preview');
 $db->prepare("UPDATE {$p}fm2_factory_match_heads SET epoch=? WHERE scope_key=?")->execute([FactoryNumberReconciliationFixture::id(99),$scope]);
 $r=$app->execute(18,$scope,FactoryNumberReconciliationFixture::id(98),$command,$preview['fingerprint']);assertSameValue(['conflict','input_changed'],[$r['status'],$r['reasonCode']],'epoch change invalidates token even if scope revision reused');assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_factory_address_events")->fetch_column(),'old epoch cannot append correction');
 echo "ERP-RECONCILIATION-PROJECTION PASS\n";
}finally{$f->close();}
