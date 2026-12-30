<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/vendor/autoload.php';
require dirname(__DIR__).'/Support/FactoryNumberReconciliationFixture.php';
use FMonitor2\InstallationProcess\{FactoryNumberLinkCommand,ProductionFactoryNumberLinkFactory,ProductionFactoryNumberReconciliationFactory,MariaDbEffectiveObjectDetails,MariaDbFactoryNumberTargets,MariaDbFactoryNumberProjection,MariaDbFactoryNumberReconciliationStore};
$f=new FactoryNumberReconciliationFixture(false);$db=$f->web->db;$p=$f->web->p;$scope=$f->scope;
try {
 $now=gmdate('Y-m-d\TH:i:s\Z');$clock=static fn()=>$now;
 $address='г Москва, ул Тестовая, д 10, корп 1, стр 2';
 $db->prepare("UPDATE `{$p}fm_maintable` SET zavnumber='0',entrance='1а',ordadr_address=?,regnumber='TEST-4512' WHERE id=4512")->execute([$address]);
 $fields=[];foreach(['weight'=>'400','speed'=>'1.0','stops'=>'9']as$k=>$v)$fields[$k]=['raw'=>$v,'display'=>$v];$json=json_encode(['schemaVersion'=>'technical-object-detail-v1','objectId'=>4512,'fields'=>$fields],JSON_THROW_ON_ERROR);
 $db->prepare("UPDATE `{$p}fm2_pilot_object_details` SET payload_json=?,content_sha256=? WHERE object_id=4512")->execute([$json,hash('sha256',$json)]);
 $input=factoryFixture();$input['now']=$now;$input['source']['observedAt']=$now;$input['targets']['objects'][0]=array_replace($input['targets']['objects'][0],['objectId'=>4512,'readableAddress'=>$address,'registrationNumber'=>'TEST-4512','factoryNumber'=>'0','detailsRevision'=>0]);
 $targets = MariaDbFactoryNumberTargets::create($db, $p);
 $current = array_column($targets->currentTargets(), null, 'objectId')[4512];
 $input['targets']['objects'][0]['plannedStartDate'] = $current['plannedStartDate'];
 $input['targets']['objects'][0]['actualStartDate'] = $current['actualStartDate'];
 $input['source']['rows'][0]['acceptanceDate'] = '2026-07-03'; // 90 days before the planned start.
 $publisher=ProductionFactoryNumberReconciliationFactory::publisher($db,$p,$clock);assertSameValue('applied',$publisher->publish($scope,$f::id(101),0,$input)['status'],'qualified publication');
 $app=ProductionFactoryNumberLinkFactory::forDailyJob($db,$p,$clock);
 $cmd=static fn($n,$mode='auto_fill_empty')=>new FactoryNumberLinkCommand($f::id($n),$scope,1,4512,0,$mode);
 assertSameValue('would_assign',$app->execute($cmd(102,'shadow'))['status'],'shadow qualified pair');
 assertSameValue('0',MariaDbEffectiveObjectDetails::create($db,$p,$p)->read(4512)['zavnumber']['value'],'shadow preserves value');
 // Moving either start to October 2 puts acceptance 91 days before installation.
 $plan = $db->prepare("UPDATE `{$p}fm_maintable` SET workdatestart=? WHERE id=4512");
 $actual = $db->prepare("UPDATE `{$p}fm2_installation_cases` SET actual_start_date=? WHERE legacy_installation_object_id=4512");
 foreach ([113=>['plannedStartDate', $plan], 114=>['actualStartDate', $actual]] as $id=>[$field, $update]) {
     $update->execute(['2026-10-02']);
     assertSameValue(['status'=>'conflict', 'reasonCode'=>'input_changed'], $app->execute($cmd($id)),
         $field.' changed after qualification; assignment requires rematching');
     $update->execute([$current[$field]]);
 }
 assertSameValue('0', MariaDbEffectiveObjectDetails::create($db,$p,$p)->read(4512)['zavnumber']['value'], 'stale dates leave the number blank');
 foreach (['fm2_factory_number_link_events', 'fm2_factory_number_link_reservations'] as $table) {
     assertSameValue(0, (int)$db->query("SELECT COUNT(*) FROM `{$p}{$table}` WHERE object_id=4512")->fetch_column(),
         'stale dates leave no rows in '.$table);
 }
 $withoutStops = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
 unset($withoutStops['fields']['stops']);
 $withoutStops = json_encode($withoutStops, JSON_THROW_ON_ERROR);
 $import = $db->prepare("UPDATE `{$p}fm2_pilot_object_details` SET payload_json=?,content_sha256=? WHERE object_id=4512");
 $import->execute([$withoutStops, hash('sha256', $withoutStops)]);
 foreach ([106=>'auto_fill_empty', 107=>'shadow'] as $id=>$mode) {
     assertSameValue(['status'=>'skipped', 'reasonCode'=>'stops_required'], $app->execute($cmd($id, $mode)),
         'old qualification cannot authorize '.$mode.' after effective FM stops disappear');
 }
 assertSameValue('0', MariaDbEffectiveObjectDetails::create($db,$p,$p)->read(4512)['zavnumber']['value'], 'no stale assignment');
 // Legacy rules allowed the same qualified result and proposal when the saved target had no stops.
 $legacyScope = hash('sha256', 'before-required-stops');
 $legacy = $input;
 $legacy['matchingRulesVersion'] = 'factory-number-match-runtime-v6';
 $legacy['targets']['objects'][0]['stopsCount'] = null;
 $store = MariaDbFactoryNumberReconciliationStore::create($db, $p);
 $oldPreview = (new FMonitor2\InstallationProcess\FactoryNumberMatchApplication())->preview($input);
 assertSameValue('applied', $store->persistPublication($legacyScope, $f::id(110), 0, hash('sha256', $store::json($legacy)), $legacy, $oldPreview, $now)['status'], 'legacy publication fixture');
 $projection = MariaDbFactoryNumberProjection::create($store);
 foreach ([$projection->read($legacyScope, []), $projection->dailyWork($legacyScope)] as $page) {
     $row = $page['rows'][0];
     assertSameValue(['stops_required','insufficient',null,[],false], [$row['status'],$row['displayStatus'],$row['numberProposal'],$row['candidates'],isset($row['qualifiedUnitId'])],
         'stale saved proposal is unavailable to both web and daily consumers');
 }
 $changedStops = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
 $changedStops['fields']['stops'] = ['raw'=>'12','display'=>'12'];
 $changedStops = json_encode($changedStops, JSON_THROW_ON_ERROR);
 $import->execute([$changedStops, hash('sha256', $changedStops)]);
 assertSameValue('input_changed', $app->execute($cmd(112))['reasonCode'], 'valid but different stops require rematching');
 $import->execute([$json, hash('sha256', $json)]);
 assertSameValue('candidate_not_ready', $app->execute(new FactoryNumberLinkCommand($f::id(111), $legacyScope, 1, 4512, 0))['reasonCode'], 'old policy remains ineligible after stops are entered');
 $db->query("UPDATE `{$p}fm_maintable` SET ordadr_address='Другой дом, 99' WHERE id=4512");
 assertSameValue('input_changed',$app->execute($cmd(103))['reasonCode'],'address changed after publication');
 $db->prepare("UPDATE `{$p}fm_maintable` SET ordadr_address=? WHERE id=4512")->execute([$address]);
 $late=ProductionFactoryNumberLinkFactory::forDailyJob($db,$p,static fn()=>gmdate('Y-m-d\TH:i:s\Z',time()+172800));
 assertSameValue('candidate_not_ready',$late->execute($cmd(104))['reasonCode'],'expired publication cannot assign');
 $result=$app->execute($cmd(105));assertSameValue('applied',$result['status'],'qualified empty assignment');
 assertSameValue('00123.26',MariaDbEffectiveObjectDetails::create($db,$p,$p)->read(4512)['zavnumber']['value'],'effective value used by consumers');
 $linked=$targets->linkedNumbers();
 assertSameValue(true,in_array('00123.26',$linked,true),'daily ERP scope includes the effective link, not only the import');
 assertSameValue(false,in_array('0',$linked,true),'missing numbers do not widen the ERP scope');
 assertSameValue('system',MariaDbEffectiveObjectDetails::create($db,$p,$p)->read(4512)['zavnumber']['source'],'effective value exposes truthful system provenance');
 assertSameValue('replayed',$app->execute($cmd(105))['status'],'retry receipt');
 assertSameValue('request_id_conflict',$app->execute($cmd(105,'shadow'))['reasonCode'],'payload conflict');
 assertSameValue(1,(int)$db->query("SELECT COUNT(*) FROM `{$p}fm2_factory_number_link_events`")->fetch_column(),'one append only event');
 $event=$db->query("SELECT actor_kind,actor_user_id,actor_system_identity FROM `{$p}fm2_object_detail_edit_events` WHERE object_id=4512 ORDER BY revision DESC LIMIT 1")->fetch_assoc();
 assertSameValue(['system',null,'erp-factory-number-link-daily-v1'],array_values($event),'truthful system author');
 assertSameValue('0',$db->query("SELECT zavnumber FROM `{$p}fm_maintable` WHERE id=4512")->fetch_column(),'legacy imported evidence unchanged');
 $import->execute([$withoutStops, hash('sha256', $withoutStops)]);
 $input['targets']['objects'][0]['factoryNumber'] = '00123.26';
 $input['targets']['objects'][0]['stopsCount'] = null;
 $input['targets']['objects'][0]['detailsRevision'] = 1;
 assertSameValue('applied', $publisher->publish($scope,$f::id(108),1,$input)['status'], 'republish assigned lift without stops');
 $read = ProductionFactoryNumberReconciliationFactory::corrections($db,$p,$clock);
 $published = $read->read(18,$scope,['reason'=>'stops_required']);
 assertSameValue(1, $published['total'], 'missing stops reason is filterable');
 $row = $published['rows'][0];
 assertSameValue(['assigned','00123.26',[],null], [$row['displayStatus'],$row['fm']['factoryNumber'],$row['candidates'],$row['numberProposal']],
     'existing assigned pair survives without replacement or suggestions');
 assertSameValue(0, $read->read(18,$scope,['view'=>'issues'])['total'], 'no spurious discrepancy for excluded pair');
 assertSameValue('stops_required', $app->execute(new FactoryNumberLinkCommand($f::id(109),$scope,2,4512,1))['reasonCode'], 'excluded publication cannot authorize a link');
 assertSameValue('00123.26', $db->query("SELECT factory_number FROM `{$p}fm2_factory_number_link_reservations` WHERE object_id=4512")->fetch_column(), 'pair reservation survives');
 assertSameValue(1, (int)$db->query("SELECT COUNT(*) FROM `{$p}fm2_factory_number_link_events`")->fetch_column(), 'no second link event');
 echo "ERP-FACTORY-LINK-RUNTIME PASS\n";
}finally{$f->close();}
