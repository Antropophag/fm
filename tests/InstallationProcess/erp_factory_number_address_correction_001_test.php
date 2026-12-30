<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/vendor/autoload.php';
require dirname(__DIR__).'/Support/FactoryNumberPreviewFixture.php';
use FMonitor2\InstallationProcess\ProductionFactoryNumberReconciliationFactory as Factory;
use FMonitor2\InstallationProcess\FactoryNumberAddressCorrectionPermissionProvisioning as Provision;
assertSameValue(true,class_exists(Factory::class),'INTENDED_RED ERP-ADDRESS-CORRECTION application absent');
require dirname(__DIR__).'/Yii2/PreopeningFixture.php';
$f=new PreopeningFixture(dirname(__DIR__,2));$db=$f->db;$p=$f->p;
$clock=static fn():string=>'2026-12-14T12:00:00Z';$scope=hash('sha256','synthetic-fkr-2027');
$id=static fn(int$n):string=>sprintf('44444444-4444-4444-8444-%012d',$n);
$count=static fn(string$table):int=>(int)$db->query("SELECT COUNT(*) FROM `{$p}{$table}`")->fetch_column();
$state=static function()use($db,$p):array{$out=[];foreach(['fm2_factory_address_events','fm2_factory_address_current','fm2_factory_match_receipts','fm2_factory_match_heads','fm2_factory_match_rematch','fm2_factory_match_runs','fm2_factory_match_chunks']as$t)$out[$t]=$db->query("SELECT * FROM `{$p}{$t}`")->fetch_all(MYSQLI_ASSOC);return$out;};
try {
    $protectedTables=[];foreach($db->query('SHOW TABLES')->fetch_all(MYSQLI_NUM)as[$table])if(!str_starts_with($table,$p.'fm2_factory_')&&!in_array($table,array_map(static fn(string$t):string=>$p.$t,['fm2_pilot_users','fm2_pilot_roles','fm2_pilot_user_roles','fm2_pilot_role_permissions']),true))$protectedTables[]=$table;
    $protectedSnapshot=static function()use($db,$protectedTables):array{$rows=[];foreach($protectedTables as$t)$rows[$t]=[$db->query("SHOW CREATE TABLE `$t`")->fetch_row()[1],$db->query("SELECT * FROM `$t`")->fetch_all(MYSQLI_ASSOC)];return$rows;};$protectedBefore=$protectedSnapshot();
    $beforeGrants=$db->query("SELECT * FROM {$p}fm2_pilot_user_roles ORDER BY user_id,role_id")->fetch_all(MYSQLI_ASSOC);
    $identityBefore=[];foreach(['fm2_pilot_users','fm2_pilot_roles','fm2_pilot_user_roles','fm2_pilot_role_permissions']as$t)$identityBefore[$t]=$db->query("SELECT * FROM `{$p}{$t}`")->fetch_all(MYSQLI_ASSOC);
    $beforeRoleNext=(int)$db->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$p}fm2_pilot_roles'")->fetch_column();
    Provision::apply($db,$p);
    $provisioned=[];foreach(['fm2_pilot_roles','fm2_pilot_role_permissions']as$t)$provisioned[$t]=[$db->query("SHOW CREATE TABLE `{$p}{$t}`")->fetch_row()[1],$db->query("SELECT * FROM `{$p}{$t}`")->fetch_all(MYSQLI_ASSOC)];
    Provision::apply($db,$p);foreach($provisioned as$t=>$expected)assertSameValue($expected,[$db->query("SHOW CREATE TABLE `{$p}{$t}`")->fetch_row()[1],$db->query("SELECT * FROM `{$p}{$t}`")->fetch_all(MYSQLI_ASSOC)],'provision replay rows and counters unchanged');
    assertSameValue($protectedBefore,$protectedSnapshot(),'provision touches no unrelated established table or counter');
    $role=(int)$db->query("SELECT role_id FROM {$p}fm2_pilot_roles WHERE BINARY code='erp_factory_reconciler'")->fetch_column();assertSameValue(true,$role>0,'dedicated role');
    assertSameValue($beforeRoleNext+1,(int)$db->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$p}fm2_pilot_roles'")->fetch_column(),'exact one role id allocated');
    foreach($identityBefore as$t=>$expected){$actual=$db->query("SELECT * FROM `{$p}{$t}`")->fetch_all(MYSQLI_ASSOC);if(in_array($t,['fm2_pilot_roles','fm2_pilot_role_permissions'],true))$actual=array_values(array_filter($actual,static fn(array$r):bool=>(int)$r['role_id']!==$role));assertSameValue($expected,$actual,'provision preserves every prior identity row '.$t);}
    assertSameValue([['permission'=>'erp.factory_number.reconcile']],$db->query("SELECT permission FROM {$p}fm2_pilot_role_permissions WHERE role_id=$role")->fetch_all(MYSQLI_ASSOC),'only narrow permission provisioned');
    assertSameValue($beforeGrants,$db->query("SELECT * FROM {$p}fm2_pilot_user_roles ORDER BY user_id,role_id")->fetch_all(MYSQLI_ASSOC),'no initial assignments or broad grants');
    $publisher=Factory::publisher($db,$p,$clock);$app=Factory::corrections($db,$p,$clock);
    $input=factoryFixture();$input['targets']['objects'][0]['objectId']=4512;$input['source']['rows'][0]['orderAddress']=$input['source']['rows'][0]['rawAddress']='Неоднозначный исходный адрес';
    $command=['action'=>'correct','surveyId'=>'survey-1','eventId'=>null,'expectedRevision'=>0,'houseId'=>'house-1','entrance'=>'1а','entranceKind'=>'entrance','reason'=>'Проверен исходный адрес и подъезд'];
    $protectedDenied=static function(int$actor,string$label)use($app,$scope,&$command,$state,$id):void{$before=$state();foreach([$scope,hash('sha256','absent')]as$protectedScope){foreach(['read'=>$app->read($actor,$protectedScope,[]),'houses'=>$app->houses($actor,$protectedScope,''),'preview'=>$app->preview($actor,$protectedScope,$command),'execute'=>$app->execute($actor,$protectedScope,$id(999),$command,str_repeat('a',64))]as$method=>$result)assertSameValue('rejected',$result['status'],$label.' '.$method.' denies before scope discovery');}assertSameValue($before,$state(),$label.' no writes');};
    $mirror=$db->query("SELECT * FROM {$p}fm_maintable")->fetch_all(MYSQLI_ASSOC);
    $r=$publisher->publish($scope,$id(1),0,$input);assertSameValue(['applied',1],[$r['status'],$r['revision']],'atomic input publication');
    assertSameValue('replayed',$publisher->publish($scope,$id(1),0,$input)['status'],'run replay');
    $bad=$input;$bad['source']['snapshotId']='changed';assertSameValue('conflict',$publisher->publish($scope,$id(1),0,$bad)['status'],'run id payload conflict');
    assertSameValue('conflict',$publisher->publish($scope,$id(2),0,$input)['status'],'stale publisher CAS');
    foreach([0,18,94,95]as$actor)$protectedDenied($actor,'requires exact authority '.$actor);
    $db->query("INSERT INTO {$p}fm2_pilot_user_roles(user_id,role_id,origin,assigned_at) VALUES(94,$role,'fixture','2026-12-14T12:00:00Z')");
    $read=$app->read(94,$scope,[]);assertSameValue(['ok',1,1],[$read['status'],$read['total'],$read['revision']],'authorized scoped read');
    assertSameValue([4512],array_column($read['rows'],'objectId'),'current contour object id');
    assertSameValue('not_found',$app->read(94,hash('sha256','absent'),[])['status'],'unknown scope');
    assertSameValue('not_found',$app->houses(94,hash('sha256','absent'),'')['status'],'houses unknown scope');assertSameValue('not_found',$app->preview(94,hash('sha256','absent'),$command)['status'],'preview unknown scope');
    assertSameValue('invalid',$app->read(94,$scope,['pageSize'=>101])['status'],'bounded page size');
    $houseList=$app->houses(94,$scope,'Тестовая');assertSameValue(['house-1'],array_column($houseList['houses'],'id'),'stored canonical house choice without provider');
    $snapshot=$state();$preview=$app->preview(94,$scope,$command);assertSameValue('ready',$preview['status'],'protected correction preview');assertSameValue($snapshot,$state(),'preview is read only');
    assertSameValue(['survey-1'],array_column($preview['affectedRows'],'surveyId'),'private correction one source');
    foreach([['houseId'=>'absent'],['reason'=>''],['entrance'=>''],['factoryNumber'=>'123.26'],['capacityKg'=>630]]as$patch){$bad=array_replace($command,$patch);assertSameValue('invalid',$app->preview(94,$scope,$bad)['status'],'reject invalid correction '.json_encode($patch));}
    $invalidCommands=[['action'=>'force'],['action'=>[]],['reason'=>str_repeat('я',2001)],['reason'=>[]],['entrance'=>str_repeat('1',81)],['entrance'=>[]],['entranceKind'=>'elevator'],['expectedRevision'=>-1],['expectedRevision'=>'0'],['expectedRevision'=>0.5],['houseId'=>[]],['surveyId'=>null],['surveyId'=>[]],['eventId'=>$id(100)],['actorId'=>94],['action'=>'alias','eventId'=>$id(100)],['action'=>'revoke','surveyId'=>null,'eventId'=>null,'houseId'=>null,'entrance'=>null,'entranceKind'=>null],['action'=>'revoke','eventId'=>$id(100)]];
    $beforeInvalid=$state();set_error_handler(static function(int$level,string$message):never{throw new ErrorException($message,0,$level);});try{foreach($invalidCommands as$patch)assertSameValue('invalid',$app->preview(94,$scope,array_replace($command,$patch))['status'],'closed command shape '.json_encode($patch));}finally{restore_error_handler();}
    foreach([['bad',$preview['fingerprint']],[$id(19),'bad'],[$id(19),str_repeat('g',64)]]as[$badId,$badToken])assertSameValue('invalid',$app->execute(94,$scope,$badId,$command,$badToken)['status'],'strict request and fingerprint syntax');assertSameValue($beforeInvalid,$state(),'invalid inputs do not mutate');
    $boundary=$command;$boundary['reason']=str_repeat('я',2000);$boundary['entrance']=str_repeat('1',80);assertSameValue('ready',$app->preview(94,$scope,$boundary)['status'],'inclusive command length boundaries');
    assertSameValue('rejected',$app->execute(18,$scope,$id(10),$command,$preview['fingerprint'])['status'],'actor cannot spoof authorized preview');
    $result=$app->execute(94,$scope,$id(10),$command,$preview['fingerprint']);assertSameValue(['applied',1,2],[$result['status'],$result['revision'],$result['scopeRevision']],'append correction and invalidate publication');
    assertSameValue([1,1,1],[$count('fm2_factory_address_events'),$count('fm2_factory_address_current'),$count('fm2_factory_match_receipts')],'one append-only event projection receipt');
    assertSameValue('pending_rematch',$app->read(94,$scope,[])['publicationStatus'],'old qualification visibly pending');
    $demand=$db->query("SELECT requested_revision,completed_revision FROM {$p}fm2_factory_match_rematch")->fetch_row();assertSameValue([2,0],array_map('intval',$demand),'durable rematch in same commit');
    $committed=$state();assertSameValue('replayed',$app->execute(94,$scope,$id(10),$command,$preview['fingerprint'])['status'],'exact request replay');assertSameValue($committed,$state(),'replay no events or demand drift');
    $altered=$command;$altered['reason']='Changed';assertSameValue('request_id_conflict',$app->execute(94,$scope,$id(10),$altered,$preview['fingerprint'])['reasonCode'],'request payload conflict');
    assertSameValue('request_id_conflict',$app->execute(94,hash('sha256','another-scope'),$id(10),$command,$preview['fingerprint'])['reasonCode'],'request identity global per actor across scopes');
    assertSameValue('conflict',$app->execute(94,$scope,$id(11),$command,$preview['fingerprint'])['status'],'stale revision rejects distinct request');
    $db->query("DELETE FROM {$p}fm2_pilot_user_roles WHERE user_id=94 AND role_id=$role");assertSameValue('rejected',$app->execute(94,$scope,$id(10),$command,$preview['fingerprint'])['status'],'revoked permission blocks replay');
    $db->query("INSERT INTO {$p}fm2_pilot_user_roles(user_id,role_id,origin,assigned_at) VALUES(94,$role,'fixture','2026-12-14T12:00:00Z')");
    $r=$publisher->publish($scope,$id(2),2,$input);assertSameValue(['applied',3],[$r['status'],$r['revision']],'local rematch reads owner correction');
    $read=$app->read(94,$scope,[]);assertSameValue('qualified_unique',$read['rows'][0]['status'],'manual house interpretation contributes only address evidence');
    $sources=$app->read(94,$scope,['view'=>'source']);assertSameValue('Неоднозначный исходный адрес',$sources['rows'][0]['rawAddress'],'original address not rewritten');assertSameValue('manual_address',$sources['rows'][0]['method'],'manual provenance visible');assertSameValue(1,count($sources['rows'][0]['history']),'history exposed');
    // New publication invalidates a preview even with an unchanged correction revision.
    $next=$command;$next['expectedRevision']=1;$next['entrance']='2';$stale=$app->preview(94,$scope,$next);
    $new=$input;$new['source']['snapshotId']='snapshot-new';$publisher->publish($scope,$id(3),3,$new);
    assertSameValue('input_changed',$app->execute(94,$scope,$id(12),$next,$stale['fingerprint'])['reasonCode'],'preview binds full input revision');
    $fresh=$app->preview(94,$scope,$next);$beforeFailure=$state();
    // Force a late persistence failure AFTER event mutation would have begun.
    $db->query("CREATE TRIGGER `{$p}test_receipt_failure` BEFORE INSERT ON `{$p}fm2_factory_match_receipts` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC_LATE_RECEIPT_FAILURE'");
    try{assertSameValue('persistence_unavailable',$app->execute(94,$scope,$id(13),$next,$fresh['fingerprint'])['reasonCode'],'storage failure safe outcome');}finally{$db->query("DROP TRIGGER `{$p}test_receipt_failure`");}
    assertSameValue($beforeFailure,$state(),'all correction state rolled back on failure');
    $saved=$app->execute(94,$scope,$id(13),$next,$fresh['fingerprint']);assertSameValue(['applied',2],[$saved['status'],$saved['revision']],'same request can apply after rolled-back failure');
    $events=$db->query("SELECT event_id,event_json FROM {$p}fm2_factory_address_events ORDER BY revision")->fetch_all(MYSQLI_ASSOC);assertSameValue(2,count($events),'replace appends history');
    $revoke=['action'=>'revoke','surveyId'=>null,'eventId'=>$events[1]['event_id'],'expectedRevision'=>2,'houseId'=>null,'entrance'=>null,'entranceKind'=>null,'reason'=>'Отменено после сверки'];
    $rp=$app->preview(94,$scope,$revoke);assertSameValue('ready',$rp['status'],'revoke preview');$revoked=$app->execute(94,$scope,$id(14),$revoke,$rp['fingerprint']);assertSameValue(['applied',3],[$revoked['status'],$revoked['revision']],'revoke appends event');
    $revision=$revoked['scopeRevision'];$r=$publisher->publish($scope,$id(4),$revision,$input);assertSameValue('applied',$r['status'],'rematch after revoke');assertSameValue(false,$app->read(94,$scope,[])['rows'][0]['status']==='qualified_unique','revoked interpretation no longer used');
    assertSameValue($mirror,$db->query("SELECT * FROM {$p}fm_maintable")->fetch_all(MYSQLI_ASSOC),'never writes FM/ERP factory or equipment facts');
    assertSameValue(0,$count('fm2_factory_paid_attempts'),'preview save rematch never reserves paid requests');assertSameValue(0,$count('fm2_factory_paid_batches'),'no implicit paid approval');
    // Exact alias membership, private overrides and a late member require fresh preview.
    $aliasInput=$input;$row=$input['source']['rows'][0];$row['surveyId']='survey-2';$row['unitId']='unit-2';$row['orderId']='order-2';$row['factoryNumber']='00124.26';$aliasInput['source']['rows'][]=$row;
    foreach ([4513, 4514] as $oid) {
        $aliasInput['targets']['objects'][] = array_replace($input['targets']['objects'][0], ['objectId'=>$oid, 'capacityKg'=>630]);
    }
    $r=$publisher->publish($scope,$id(5),$r['revision'],$aliasInput);$alias=$command;$alias['action']='alias';$ap=$app->preview(94,$scope,$alias);assertSameValue(['survey-1','survey-2'],array_column($ap['affectedRows'],'surveyId'),'explicit alias shows entire exact variant set');
    $row['surveyId']='survey-3';$row['unitId']='unit-3';$row['orderId']='order-3';$row['factoryNumber']='00125.26';$aliasInput['source']['rows'][]=$row;
    $r=$publisher->publish($scope,$id(6),$r['revision'],$aliasInput);assertSameValue('input_changed',$app->execute(94,$scope,$id(15),$alias,$ap['fingerprint'])['reasonCode'],'alias membership drift invalidates preview');
    $ap=$app->preview(94,$scope,$alias);$ar=$app->execute(94,$scope,$id(15),$alias,$ap['fingerprint']);assertSameValue('applied',$ar['status'],'confirmed scoped alias');
    $r=$publisher->publish($scope,$id(7),$ar['scopeRevision'],$aliasInput);$sourceRead=$app->read(94,$scope,['view'=>'source']);assertSameValue(['confirmed_alias','confirmed_alias','confirmed_alias'],array_column($sourceRead['rows'],'method'),'explicit alias evidence applies to exact approved members');
    assertSameValue('ambiguous_equipment',$app->read(94,$scope,[])['rows'][0]['status'],'address alias cannot resolve identical equipment tie');
    $private=$command;$private['surveyId']='survey-2';$private['entrance']='2';$privatePreview=$app->preview(94,$scope,$private);$privateResult=$app->execute(94,$scope,$id(16),$private,$privatePreview['fingerprint']);assertSameValue('applied',$privateResult['status'],'private exception over alias');
    $r=$publisher->publish($scope,$id(9),$privateResult['scopeRevision'],$aliasInput);$sourceRead=$app->read(94,$scope,['view'=>'source']);assertSameValue(['confirmed_alias','manual_address','confirmed_alias'],array_column($sourceRead['rows'],'method'),'private correction has priority only on its source');
    $aliasInput['source']['rows'][2]['orderAddress']=$aliasInput['source']['rows'][2]['rawAddress']='Другой адрес';$r=$publisher->publish($scope,$id(8),$r['revision'],$aliasInput);$sources=$app->read(94,$scope,['view'=>'source']);assertSameValue(false,in_array('confirmed_alias',array_column($sources['rows'],'method'),true),'changed alias membership invalidates stale alias everywhere');
    $aliasInput['source']['rows'][1]['orderAddress']=$aliasInput['source']['rows'][1]['rawAddress']='Изменённый исходный адрес2';$r=$publisher->publish($scope,$id(10),$r['revision'],$aliasInput);$sourceRead=$app->read(94,$scope,['view'=>'source']);$staleRow=array_values(array_filter($sourceRead['rows'],static fn(array$row):bool=>$row['surveyId']==='survey-2'))[0];assertSameValue('stale_correction',$staleRow['addressStatus'],'persisted private correction stale after source change');assertSameValue(false,$staleRow['method']==='manual_address','old interpretation not silently applied');
    $oldPrivate=$db->query("SELECT event_json FROM {$p}fm2_factory_address_events WHERE event_id='".$db->real_escape_string($privateResult['eventId'])."'")->fetch_column();$staleRevoke=['action'=>'revoke','surveyId'=>null,'eventId'=>$privateResult['eventId'],'expectedRevision'=>1,'houseId'=>null,'entrance'=>null,'entranceKind'=>null,'reason'=>'Отмена устаревшего прочтения'];$srp=$app->preview(94,$scope,$staleRevoke);assertSameValue('ready',$srp['status'],'stale current event can be revoked');assertSameValue('applied',$app->execute(94,$scope,$id(17),$staleRevoke,$srp['fingerprint'])['status'],'revoke stale evidence');assertSameValue($oldPrivate,$db->query("SELECT event_json FROM {$p}fm2_factory_address_events WHERE event_id='".$db->real_escape_string($privateResult['eventId'])."'")->fetch_column(),'stale history preserved byte for byte');
    // Incomplete source still produces useful diagnostic rows but never qualified candidates.
    $diagnostic=$input;$diagnostic['source']['qualified']=false;$diagnostic['source']['complete']=false;
    $other=hash('sha256','diagnostic');assertSameValue('applied',$publisher->publish($other,$id(20),0,$diagnostic)['status'],'unqualified diagnostic snapshot is publishable');
    $dr=$app->read(94,$other,[]);assertSameValue(['source_not_ready',1],[$dr['sourceStatus'],$dr['total']],'diagnostics remain usable without source qualification');foreach($dr['rows']as$drRow)assertSameValue(false,isset($drRow['qualifiedUnitId'])||$drRow['status']==='qualified_unique','diagnostic publication no qualified identity');
    $evil=$input;$evil['corrections']=['survey-1'=>['houseId'=>'house-1']];$before=$state();assertSameValue('invalid',$publisher->publish($scope,$id(30),$app->read(94,$scope,[])['revision'],$evil)['status'],'publisher rejects caller-forged correction evidence');assertSameValue($before,$state(),'invalid publication no partial facts');
    // Priority is applied before pagination, including within a program filter.
    $ordered=factoryFixture();$ordered['targets']['objects'][0]['objectId']=4512;
    foreach([4514,4513]as$oid){$object=$ordered['targets']['objects'][0];$object['objectId']=$oid;$object['capacityKg']=630;$object['program']=$oid===4513?'2026':'2027';$ordered['targets']['objects'][]=$object;}
    // Three orders for three cards; only the original 400 kg unit matches equipment on 4512.
    foreach ([2=>['speedRef'=>'speed-16'], 3=>['stopsRef'=>'stops-12']] as $i=>$difference) {
        $ordered['source']['rows'][] = array_replace($ordered['source']['rows'][0], [
            'surveyId'=>'survey-'.$i, 'orderId'=>'order-'.$i, 'unitId'=>'unit-'.$i, 'factoryNumber'=>'0012'.$i.'.27',
        ], $difference);
    }
    $queueScope=hash('sha256','queue');$publisher->publish($queueScope,$id(21),0,$ordered);
    $page=$app->read(94,$queueScope,['program'=>'2027','pageSize'=>1,'page'=>1]);assertSameValue([4514,2],[$page['rows'][0]['objectId'],$page['total']],'discrepancy first before page slicing');
    $page=$app->read(94,$queueScope,['program'=>'2027','pageSize'=>1,'page'=>2]);assertSameValue([4512,'qualified_unique'],[$page['rows'][0]['objectId'],$page['rows'][0]['status']],'ordinary row on subsequent page');
    $page=$app->read(94,$queueScope,['status'=>'parameter_conflict']);assertSameValue([4513,4514],array_column($page['rows'],'objectId'),'status filter stable order');
    assertSameValue(0,$app->read(94,$queueScope,['q'=>'definitely absent'])['total'],'search filter');
    $global=$ordered;$global['source']['rows']=[];for($i=1;$i<=130;$i++){$row=$ordered['source']['rows'][0];$row['surveyId']='global-'.$i;$row['orderId']='global-order-'.$i;$row['unitId']='global-unit-'.$i;$row['factoryNumber']='800'.$i.'.26';$row['orderAddress']=$row['rawAddress']='Неизвестный адрес '.$i;$global['source']['rows'][]=$row;}
    $globalScope=hash('sha256','global-unknown');assertSameValue('applied',$publisher->publish($globalScope,$id(23),0,$global)['status'],'shared unknown evidence published');$globalRead=$app->read(94,$globalScope,[]);assertSameValue(130,$globalRead['unresolvedSourceCount'],'complete shared unknown count');foreach($globalRead['rows']as$object)assertSameValue(['no_candidate',false,[]],[$object['status'],$object['usesUnresolvedCandidates'],$object['candidates']],'unlocated evidence stays in the source queue without poisoning unrelated houses');assertSameValue(true,strlen(json_encode($globalRead,JSON_THROW_ON_ERROR))<20000,'object page does not expand shared evidence');
    $seen=[];for($page=1;$page<=6;$page++){$sourcePage=$app->read(94,$globalScope,['view'=>'source','pageSize'=>25,'page'=>$page]);assertSameValue(130,$sourcePage['total'],'source page complete total');foreach($sourcePage['rows']as$row)$seen[]=$row['surveyId'];}assertSameValue(130,count(array_unique($seen)),'complete unknown list reachable through pagination');assertSameValue(130,count($seen),'no repeated source page rows');
    // Failure in a later page rolls back the manifest and earlier pages too.
    $many=$ordered;for($i=4;$i<=130;$i++){$row=$many['source']['rows'][0];$row['surveyId']='survey-'.$i;$row['orderId']='order-'.$i;$row['unitId']='unit-'.$i;$row['factoryNumber']='900'.$i.'.26';$many['source']['rows'][]=$row;}
    $before=$state();$db->query("CREATE TRIGGER `{$p}test_page_failure` BEFORE INSERT ON `{$p}fm2_factory_match_chunks` FOR EACH ROW BEGIN IF NEW.ordinal=1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC_PAGE_FAILURE';END IF;END");
    try{assertSameValue('failed',$publisher->publish($queueScope,$id(22),1,$many)['status'],'later-page failure is not published');}finally{$db->query("DROP TRIGGER `{$p}test_page_failure`");}
    assertSameValue($before,$state(),'no partial run/pages/head visible');
    $db->query("UPDATE {$p}fm2_pilot_roles SET status=0 WHERE role_id=$role");$protectedDenied(94,'inactive reconcile role');$db->query("UPDATE {$p}fm2_pilot_roles SET status=1 WHERE role_id=$role");
    $db->query("UPDATE {$p}fm2_pilot_users SET status=0 WHERE user_id=94");$protectedDenied(94,'inactive actor');$db->query("UPDATE {$p}fm2_pilot_users SET status=1 WHERE user_id=94");
    // Read permissions are independent of reconcile role.
    $db->query("INSERT INTO {$p}fm2_pilot_user_roles(user_id,role_id,origin,assigned_at) VALUES(95,$role,'fixture','2026-12-14T12:00:00Z')");
    $db->query("DELETE FROM {$p}fm2_pilot_role_permissions WHERE role_id=5 AND permission='objects.read'");$protectedDenied(95,'reconcile role alone grants no read');
    assertSameValue($protectedBefore,$protectedSnapshot(),'all established factory/detail/equipment/integration/history tables and counters unchanged');assertSameValue(0,$count('fm2_factory_paid_attempts'),'entire application flow has zero paid attempts');
    echo "ERP-ADDRESS-CORRECTION PASS\n";
} finally {$f->close();}
