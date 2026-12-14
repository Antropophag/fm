<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/app/autoload.php';
use FMonitor2\InstallationProcess\{FactoryNumberNotificationSchemaMigration,FactoryNumberReconciliationNotificationApplication,JobsSchemaMigration};
use FMonitor2\Jobs\MariaDbOutbox;

mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$host=getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1';$port=(int)(getenv('FMONITOR_TEST_DB_PORT')?:23306);$user=getenv('FMONITOR_TEST_DB_ADMIN_USER')?:'root';$password=getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local';
$admin=new mysqli($host,$user,$password,'',$port);$name='t_factory_notify_'.bin2hex(random_bytes(5));$admin->query("CREATE DATABASE `{$name}` DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");$db=new mysqli($host,$user,$password,$name,$port);$p='fn_';$scope=str_repeat('a',64);$now='2026-12-14T10:00:00.000000Z';
try{
    JobsSchemaMigration::apply($db,$p);FactoryNumberNotificationSchemaMigration::apply($db,$p);$outbox=new MariaDbOutbox($db,$p,static fn():string=>$now);$app=new FactoryNumberReconciliationNotificationApplication($db,$p,$outbox,static fn():string=>$now);
    $problem=['kind'=>'characteristic_conflict','objectId'=>501,'fm'=>['address'=>'Москва, дом 1','speed'=>'1.0'],'source'=>['speed'=>'1.6'],'observed'=>true];
    $publish=static function(string$mode,array$problems,?array$failure=null)use($db,$app,$scope):array{$db->begin_transaction();try{$result=$app->publish($scope,$mode,$problems,$failure,'owner@example.test');$db->commit();return$result;}catch(Throwable$error){$db->rollback();throw$error;}};
    assertSameValue(['created',1],array_values(array_intersect_key($publish('complete',[$problem]),['status'=>true,'notified'=>true])),'new problem creates one summary');
    assertSameValue(['unchanged',0],array_values(array_intersect_key($publish('complete',[$problem]),['status'=>true,'notified'=>true])),'unchanged problem sends no repeat');
    $changed=$problem;$changed['source']['speed']='2.0';assertSameValue(['created',1],array_values(array_intersect_key($publish('complete',[$changed]),['status'=>true,'notified'=>true])),'semantic change sends one summary');
    $failure=['kind'=>'source_unavailable','sourceKey'=>'erp-bi','failureCode'=>'SOURCE_UNAVAILABLE'];assertSameValue(['created',1],array_values(array_intersect_key($publish('failure',[],$failure),['status'=>true,'notified'=>true])),'first source failure notifies');
    assertSameValue(['unchanged',0],array_values(array_intersect_key($publish('failure',[],$failure),['status'=>true,'notified'=>true])),'same source failure deduplicates');
    assertSameValue(1,(int)$db->query("SELECT active FROM `{$p}fm2_factory_notification_states` WHERE category='object'")->fetch_column(),'source failure does not resolve object problem');
    $publish('complete',[]);assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM `{$p}fm2_factory_notification_states` WHERE active=1")->fetch_column(),'successful empty set resolves object and source failure');
    assertSameValue(['created',1],array_values(array_intersect_key($publish('complete',[$problem]),['status'=>true,'notified'=>true])),'same issue after resolution notifies again');
    $events=$db->query("SELECT domain_event_id FROM `{$p}fm2_outbox_intents` ORDER BY intent_id")->fetch_all(MYSQLI_ASSOC);assertSameValue(4,count($events),'only new changed source and recurrence intents persisted');foreach($events as$event)assertSameValue(true,strlen($event['domain_event_id'])<=120,'outbox event identity bounded');
    $stateBefore=(int)$db->query("SELECT COUNT(*) FROM `{$p}fm2_factory_notification_states`")->fetch_column();$db->begin_transaction();$app->publish($scope,'complete',[['kind'=>'ambiguous','objectId'=>999]],null,'owner@example.test');$db->rollback();assertSameValue([4,$stateBefore],[(int)$db->query("SELECT COUNT(*) FROM `{$p}fm2_outbox_intents`")->fetch_column(),(int)$db->query("SELECT COUNT(*) FROM `{$p}fm2_factory_notification_states`")->fetch_column()],'rollback removes state and outbox together');
    $db->begin_transaction();$rejected=false;try{$app->publish($scope,'complete',[['kind'=>'ambiguous','objectId'=>9,'runId'=>'volatile']],null,'owner@example.test');}catch(InvalidArgumentException){$rejected=true;}$db->rollback();assertSameValue(true,$rejected,'volatile run identity rejected from problem fingerprint');
    echo "PASS: ERP-FACTORY-NUMBER-NOTIFICATIONS-001 transition dedup recurrence and atomic outbox\n";
}finally{$db->close();$admin->query("DROP DATABASE IF EXISTS `{$name}`");$admin->close();}
