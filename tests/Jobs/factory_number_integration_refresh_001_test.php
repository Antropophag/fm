<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/vendor/autoload.php';require dirname(__DIR__).'/Support/FactoryNumberReconciliationFixture.php';
use FMonitor2\Jobs\MariaDbFactoryNumberIntegrationRefresh;

$f=new FactoryNumberReconciliationFixture(false);$db=$f->web->db;$p=$f->web->p;$run=$f::id(301);
try{
 assertSameValue('applied',$f->publisher->publish($f->scope,$run,0,$f->input)['status'],'refresh publication exists');$case=(int)$db->query("SELECT id FROM `{$p}fm2_installation_cases` WHERE legacy_installation_object_id=4512")->fetch_column();
 $insert=static function(int$revision,int$request,string$at)use($db,$p,$case,$f,$run):int{$input=hash('sha256','refresh-'.$revision);$evidence=json_encode(['synthetic'=>true],JSON_THROW_ON_ERROR);
  // Fixture case ids are not guaranteed to equal object ids.
  $s=$db->prepare("INSERT INTO `{$p}fm2_factory_number_link_events`(installation_case_id,object_id,binding_revision,event_type,old_number,new_number,actor_kind,actor_user_id,actor_system_identity,scope_key,publication_revision,publication_run_id,qualified_unit_id,input_fingerprint,evidence_json,occurred_at_utc,request_id)VALUES(?,?,?,'auto_assign',NULL,?,'system',NULL,'erp-factory-number-link-daily-v1',?,1,?,'unit-refresh',?,?,?,?)");$number=sprintf('%05d.26',12000+$revision);$s->execute([$case,4512,$revision,$number,$f->scope,$run,$input,$evidence,$at,$f::id($request)]);return(int)$db->insert_id;};
 $firstEvent=$insert(1,302,'2026-12-14 10:34:56.123456');$app=new MariaDbFactoryNumberIntegrationRefresh($db,$p);$first=$app->enqueue($run);assertSameValue(['enqueued',$firstEvent,2],[$first['status'],$first['latestEventId'],$first['created']],'one committed subset enqueues existing integration jobs');
 $rows=$db->query("SELECT job_type,payload_json,actor_json,available_at_utc,idempotency_key FROM `{$p}fm2_jobs` WHERE job_type IN('erp.equipment-facts.sync','bitrix.order-document-links.sync') ORDER BY job_type")->fetch_all(MYSQLI_ASSOC);assertSameValue(2,count($rows),'coalesced pair, not per-object jobs');foreach($rows as$row){assertSameValue(['scheduleSlot'=>'2026-12-14T13'],json_decode($row['payload_json'],true,flags:JSON_THROW_ON_ERROR),'slot derived from latest link event in Moscow');assertSameValue('2026-12-14T10:34:56.123456Z',$row['available_at_utc'],'availability is stable committed event time');}
 $recovery=$app->enqueue($run);assertSameValue([0,$firstEvent],[$recovery['created'],$recovery['latestEventId']],'assignedCount zero recovery replays exact jobs');assertSameValue(2,(int)$db->query("SELECT COUNT(*) FROM `{$p}fm2_jobs` WHERE job_type IN('erp.equipment-facts.sync','bitrix.order-document-links.sync')")->fetch_column(),'recovery deduplicated');
 $secondEvent=$insert(2,303,'2026-12-14 10:35:10.000000');$next=$app->enqueue($run);assertSameValue([2,$secondEvent],[$next['created'],$next['latestEventId']],'newer committed subset creates one bounded pair');assertSameValue(4,(int)$db->query("SELECT COUNT(*) FROM `{$p}fm2_jobs` WHERE job_type IN('erp.equipment-facts.sync','bitrix.order-document-links.sync')")->fetch_column(),'two attempts remain bounded by latest event, not objects');
 echo "FACTORY-NUMBER-INTEGRATION-REFRESH PASS\n";
}finally{$f->close();}
