<?php declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/vendor/autoload.php';require dirname(__DIR__,2).'/app/autoload.php';
use FMonitor2\InstallationProcess\{CanonicalMigrationApplication,ProductionPilotMigrationCatalogue};
$h=getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1';$port=(int)(getenv('FMONITOR_TEST_DB_PORT')?:23306);$u=getenv('FMONITOR_TEST_DB_ADMIN_USER')?:'root';$pw=getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local';$a=new mysqli($h,$u,$pw,'',$port);$n='t_otiz_v2_upgrade_'.bin2hex(random_bytes(4));$db=null;
try{$a->query("CREATE DATABASE `{$n}` DEFAULT CHARSET=utf8mb4");$db=new mysqli($h,$u,$pw,$n,$port);$p='up_';$all=ProductionPilotMigrationCatalogue::migrations();$v36=array_filter($all,fn($v)=>$v<=36,ARRAY_FILTER_USE_KEY);$old=CanonicalMigrationApplication::run($db,$p,$v36);assertSameValue(36,$old['result']['schemaVersion']??null,'supported predecessor v36');
$db->query("INSERT INTO {$p}fm2_otiz_calculation_revisions(id,revision,status,report_date,actor_user_id,input_json,projection_json,created_at,updated_at)VALUES(91,1,'accepted','2026-09-01',1,'{}','{}','2026-09-01T00:00:00Z','2026-09-01T00:00:00Z')");$db->query("INSERT INTO {$p}fm2_otiz_entitlement_claims(calculation_id,object_id,source_kind,source_id,source_revision,entitlement_kind,recognition_date,gross_cents,active)VALUES(91,4512,'checklist','case-6101-checklist','legacy-r1','progress','2026-09-01',300000,1),(91,4512,'pto_act','completion-77','legacy-p1','pto','2026-09-01',100000,1)");$db->query("INSERT INTO {$p}fm2_otiz_admission_inputs(object_id,source_revision,decision,reason_code,observed_at,incident_id,operation_id,producer_user_id,evidence_json)VALUES(4512,'legacy-admission','blocked','LEGACY_BLOCK','2026-09-01T02:00:00Z','legacy-incident','00000000-0000-4000-8000-000000000091',1,'{}')");$db->query("CREATE TABLE {$p}fm2_otiz_entitlement_frontiers(id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,right_key VARCHAR(255) NOT NULL,claimed_cents BIGINT NOT NULL,updated_at VARCHAR(40) NOT NULL,PRIMARY KEY(id),UNIQUE KEY right_key(right_key))ENGINE=InnoDB");$db->query("CREATE TABLE {$p}fm2_otiz_admission_events(generation BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,object_id BIGINT UNSIGNED NOT NULL,source_revision VARCHAR(120) NOT NULL,decision VARCHAR(24) NOT NULL,reason_code VARCHAR(80) NULL,observed_at VARCHAR(40) NOT NULL,incident_id VARCHAR(120) NULL,operation_id CHAR(36) NULL,producer_user_id BIGINT UNSIGNED NULL,evidence_json LONGTEXT NULL,PRIMARY KEY(generation),UNIQUE KEY operation_id(operation_id),KEY object_generation(object_id,generation))ENGINE=InnoDB");
$table=$p.'fm2_otiz_calculation_revisions';
$legacy=$db->query("SELECT * FROM `$table` WHERE id=91")->fetch_assoc();
$doc=json_encode(['objects'=>[['objectId'=>4512],['objectId'=>4513]],'totalCents'=>9007199254740993,
    'recipients'=>[['objectId'=>4512,'reservedCents'=>7]],'evidence'=>str_repeat('x',1024*1024)],JSON_THROW_ON_ERROR);
$insert=$db->prepare("INSERT INTO `$table`(id,revision,status,report_date,actor_user_id,input_json,projection_json,created_at,updated_at) VALUES(92,1,'draft','2026-09-01',1,'{}',?,'a','b')");
$insert->bind_param('s',$doc);$insert->execute();$insert->close();
$full=CanonicalMigrationApplication::run($db,$p,$all);assertSameValue(53,$full['result']['schemaVersion']??null,'additive corrected frontier');$frontiers=$db->query("SELECT right_key,claimed_cents FROM {$p}fm2_otiz_entitlement_frontiers ORDER BY right_key")->fetch_all(MYSQLI_ASSOC);assertSameValue([['right_key'=>'4512|checklist|case-6101-checklist|progress','claimed_cents'=>'300000'],['right_key'=>'4512|pto_act|completion-77|pto','claimed_cents'=>'100000']],$frontiers,'interrupted v37 retry reconciles every active v36 stable right exactly');$event=$db->query("SELECT object_id,source_revision,decision,reason_code,operation_id FROM {$p}fm2_otiz_admission_events")->fetch_row();assertSameValue(['4512','legacy-admission','blocked','LEGACY_BLOCK','00000000-0000-4000-8000-000000000091'],$event,'interrupted v37 retry reconciles admission history');$ddl=$db->query("SHOW CREATE TABLE {$p}fm2_otiz_admission_events")->fetch_array(MYSQLI_NUM)[1];assertSameValue(true,str_contains($ddl,'CHECK')&&str_contains($ddl,'reason_code'),'authoritative admission events enforce blocked reason');$again=CanonicalMigrationApplication::run($db,$p,$all);assertSameValue([$frontiers,53],[$db->query("SELECT right_key,claimed_cents FROM {$p}fm2_otiz_entitlement_frontiers ORDER BY right_key")->fetch_all(MYSQLI_ASSOC),$again['result']['schemaVersion']??null],'repeat migration does not double frontier cents');echo"settlement_v2_upgrade_001_test: OK\n";
assertSameValue($legacy,$db->query("SELECT * FROM `$table` WHERE id=91")->fetch_assoc(),'legacy shape and document bytes preserved');
$compact=static fn()=>json_decode($db->query("SELECT register_json FROM `$table` WHERE id=92")->fetch_column(),true,flags:JSON_THROW_ON_ERROR);
assertSameValue(['ids'=>[4512,4513],'n'=>2,'totalCents'=>9007199254740993,'blockingReason'=>null],$compact(),'bounded backfill with exact integer cents');
assertSameValue(hash('sha256',$doc),$db->query("SELECT SHA2(projection_json,256) FROM `$table` WHERE id=92")->fetch_column(),'large document unchanged');
$recipients = static fn(int $id) => $db->query("SELECT recipients_json FROM `$table` WHERE id=$id")->fetch_column();
assertSameValue(null, $recipients(92), 'draft backfill does not duplicate recipients');
$db->begin_transaction();
$db->query("UPDATE `$table` SET status='accepted' WHERE id=92");
assertSameValue([['objectId'=>4512,'reservedCents'=>7]], json_decode($recipients(92),true), 'acceptance derives recipients even without a projection change');
$db->query("UPDATE `$table` SET status='cancelled' WHERE id=92");
assertSameValue(null, $recipients(92), 'cancelled calculation retains recipients only in original projection');
$db->rollback();
assertSameValue(null, $recipients(92), 'rollback restores draft cache');
$db->begin_transaction();
$db->query("UPDATE `$table` SET projection_json=JSON_SET(projection_json,'$.totalCents',123),register_json='forged' WHERE id=92");
assertSameValue(123,$compact()['totalCents'],'same transaction sees regenerated value');
$db->rollback();
assertSameValue(9007199254740993,$compact()['totalCents'],'projection rolls back with source');
$db->query("UPDATE `$table` SET projection_json='invalid' WHERE id=92");
assertSameValue(null,$compact(),'invalid document never retains a prior approval');
assertSameValue(false,FMonitor2\InstallationProcess\OtizDisplayProjectionSchemaMigration::apply($db,$p)['applied'],'repeat backfill is a no-op');
// Simulate the original v48 trigger pair on an already populated current installation.
$migration = FMonitor2\InstallationProcess\OtizDisplayProjectionSchemaMigration::class;
foreach (['UPDATE','INSERT'] as $event) {
    $trigger = $p.'otiz_display_'.$event;
    $body = $db->query("SELECT ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME='$trigger'")->fetch_column();
    $legacyBody = str_replace("NEW.status = 'accepted' AND ", '', $body);
    assertSameValue(true, $legacyBody !== $body, 'fixture recreates the earlier recipient expression');
    $db->query("CREATE OR REPLACE TRIGGER `$trigger` BEFORE $event ON `$table` FOR EACH ROW $legacyBody");
}
$insertDraft = static function(int $id) use ($db, $table): void {
    $db->execute_query("INSERT INTO `$table`(id,revision,status,report_date,actor_user_id,input_json,projection_json,created_at,updated_at) VALUES(?,1,'draft','2026-09-01',1,'{}',?,'a','b')", [$id,'{"recipients":[{"reservedCents":7}]}']);
};
$insertDraft(93);
$oldCache = $recipients(93);
assertSameValue(true, is_string($oldCache), 'original trigger stored the draft copy');
assertSameValue(true, $migration::apply($db,$p)['applied'], 'known trigger bodies upgraded');
assertSameValue($oldCache, $recipients(93), 'no rewrite of existing calculations');
$insertDraft(94);
assertSameValue(null, $recipients(94), 'new draft has no redundant copy');
$db->query("UPDATE `$table` SET status='accepted' WHERE id=94");
assertSameValue($oldCache, $recipients(94), 'accepted copy is byte compatible');
assertSameValue(false, $migration::apply($db,$p)['applied'], 'repeated upgrade is a no-op');
// Upgrade an existing registry without changing the table shape visible to legacy callers.
$db->query("ALTER TABLE `$table` DROP INDEX otiz_draft_proof, DROP COLUMN draft_proof");
$migration::assertCompatible($db,$p);
$db->prepare("UPDATE `$table` SET projection_json=? WHERE id=92")->execute([$doc]);
assertSameValue(true,$migration::apply($db,$p)['applied'],'add proof to populated v48');
$covered=static fn()=>$db->query("SELECT LOWER(HEX(draft_proof)) FROM `$table` FORCE INDEX (otiz_draft_proof) WHERE id=92")->fetch_column();
assertSameValue(hash('sha256','{}').hash('sha256',$doc),$covered(),'index built from existing documents');
$db->query("ALTER TABLE `$table` DROP INDEX otiz_draft_proof");
assertSameValue(true,$migration::apply($db,$p)['applied'],'resume after column only');
assertSameValue(false,$migration::apply($db,$p)['applied'],'proof migration idempotent');
$db->query("ALTER TABLE `$table` DROP INDEX otiz_draft_proof, ADD INDEX otiz_draft_proof (id)");
assertSameValue('SCHEMA_MIGRATION_CONFLICT',$migration::apply($db,$p)['reason']??null,'reject non-covering namesake');
$db->query("ALTER TABLE `$table` DROP INDEX otiz_draft_proof, DROP COLUMN draft_proof");
$db->query("ALTER TABLE `$table` ADD COLUMN draft_proof BINARY(64) NULL INVISIBLE");
assertSameValue('SCHEMA_MIGRATION_CONFLICT',$migration::apply($db,$p)['reason']??null,'reject writable proof');
$db->query("ALTER TABLE `$table` DROP COLUMN draft_proof");
$migration::apply($db,$p);
$db->query("CREATE OR REPLACE TRIGGER `{$p}otiz_display_INSERT` BEFORE INSERT ON `$table` FOR EACH ROW SET NEW.register_json='null'");
assertSameValue('SCHEMA_MIGRATION_CONFLICT', $migration::apply($db,$p)['reason']??null, 'unrecognized trigger is not replaced');
foreach(['NULL',"'   '"]as$reason){try{$db->query("INSERT INTO {$p}fm2_otiz_admission_events(object_id,source_revision,decision,reason_code,observed_at)VALUES(9991,'constraint-test','blocked',{$reason},'2026-09-01T03:00:00Z')");throw new TestFailure('invalid blocked reason accepted');}catch(mysqli_sql_exception $error){assertSameValue(true,str_contains($error->getMessage(),'CONSTRAINT'),'blocked reason DB denial');}}$db->query("INSERT INTO {$p}fm2_otiz_admission_events(object_id,source_revision,decision,reason_code,observed_at)VALUES(9992,'constraint-allow','allow',NULL,'2026-09-01T03:01:00Z')");assertSameValue(1,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_otiz_admission_events WHERE object_id=9992")->fetch_column(),'allow permits NULL reason');
}finally{if($db instanceof mysqli)$db->close();$a->query("DROP DATABASE IF EXISTS `{$n}`");$a->close();}
