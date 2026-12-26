<?php
declare(strict_types=1);
require dirname(__DIR__).'/Support/CurrentProductionSchemaContract.php';

$catalogue = FMonitor2\InstallationProcess\ProductionPilotMigrationCatalogue::migrations();
assertSameValue(CurrentProductionSchemaContract::versions(), array_keys($catalogue), 'canonical migration frontier');
assertSameValue(FMonitor2\InstallationProcess\FeedbackSchemaMigration::class, $catalogue[25], 'v25 migration retained');
$before = feedbackFacts($f);
assertSameValue([1, 1], array_map('count', $before), 'populated historical submission and result');
$repeat = FMonitor2\InstallationProcess\CanonicalMigrationApplication::run($f->db, $f->p, $catalogue);
assertSameValue(CurrentProductionSchemaContract::replayNestedResult(), [$repeat['exitCode'], $repeat['result']], 'populated schema replay');
assertSameValue($before, feedbackFacts($f), 'schema replay preserves archived feedback');
$actual=array_column($f->db->query('SHOW TABLES')->fetch_all(MYSQLI_NUM),0);sort($actual);
assertSameValue($actual,FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV49::tables($f->p),'backup includes exact current inventory');
$auto=array_column($f->db->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND AUTO_INCREMENT IS NOT NULL ORDER BY BINARY TABLE_NAME')->fetch_all(MYSQLI_ASSOC),'TABLE_NAME');assertSameValue($auto,FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV49::autoIncrement($f->p),'backup AI inventory');
foreach (['tables', 'autoIncrement'] as $inventory) {
    $v24 = FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV24::$inventory($f->p);
    $v25 = FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV25::$inventory($f->p);
    assertSameValue([$f->p.'fm2_feedback', $f->p.'fm2_feedback_results'], array_values(array_diff($v25, $v24)),
        'historical v25 adds both feedback tables to '.$inventory);
}
// Public v25 migration on partial/incompatible schema must preflight before any CREATE.
$migration=$catalogue[25];$prefix='badfeedback_';
$f->db->query("CREATE TABLE {$prefix}fm2_feedback_results(id BIGINT PRIMARY KEY,wrong VARCHAR(10))");
$f->db->query("INSERT INTO {$prefix}fm2_feedback_results VALUES(7,'preserve')");
$beforeBad=$f->db->query("SHOW CREATE TABLE {$prefix}fm2_feedback_results")->fetch_row();
$result=$migration::apply($f->db,$prefix);assertSameValue('SCHEMA_MIGRATION_CONFLICT',$result['reason'],'incompatible v25 denied');assertSameValue($beforeBad,$f->db->query("SHOW CREATE TABLE {$prefix}fm2_feedback_results")->fetch_row(),'bad schema unchanged');
assertSameValue(0,(int)$f->db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$prefix}fm2_feedback'")->fetch_column(),'preflight before creating sibling');
$f->db->query("DROP TABLE {$prefix}fm2_feedback_results");
// The archived schema retains its original columns, request identities and parent relationship.
$expectedColumns=[
 'fm2_feedback'=>['id'=>['bigint(20) unsigned','NO'],'request_id'=>['char(36)','NO'],'request_fingerprint'=>['char(64)','NO'],'actor_user_id'=>['bigint(20) unsigned','NO'],'description'=>['text','NO'],'page_path'=>['varchar(255)','NO'],'object_id'=>['bigint(20) unsigned','YES'],'app_version'=>['varchar(80)','NO'],'created_at'=>['datetime(6)','NO']],
 'fm2_feedback_results'=>['id'=>['bigint(20) unsigned','NO'],'feedback_id'=>['bigint(20) unsigned','NO'],'request_id'=>['char(36)','NO'],'request_fingerprint'=>['char(64)','NO'],'actor_user_id'=>['bigint(20) unsigned','NO'],'result'=>['text','NO'],'created_at'=>['datetime(6)','NO']],
];
foreach ($expectedColumns as $table=>$expected) {
 $columns=[];foreach($f->db->query("SHOW COLUMNS FROM {$f->p}$table")->fetch_all(MYSQLI_ASSOC)as$c)$columns[$c['Field']]=[$c['Type'],$c['Null']];assertSameValue($expected,$columns,'literal feedback columns '.$table);
 $indexes=[];foreach($f->db->query("SHOW INDEX FROM {$f->p}$table")->fetch_all(MYSQLI_ASSOC)as$index)$indexes[$index['Key_name']][]=$index['Column_name'];
 assertSameValue(['id'],$indexes['PRIMARY'],'literal root/event identity');
 $unique=[];foreach($f->db->query("SHOW INDEX FROM {$f->p}$table WHERE Non_unique=0 AND Key_name<>'PRIMARY'")->fetch_all(MYSQLI_ASSOC)as$index)$unique[$index['Key_name']][]=$index['Column_name'];assertSameValue([['actor_user_id','request_id']],array_values($unique),'actor-scoped unique request identity');
 assertSameValue(true,in_array($f->p.$table,$actual,true),'literal backup table membership');assertSameValue(true,in_array($f->p.$table,$auto,true),'literal backup AI membership');
}
$fk=$f->db->query("SELECT COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$f->p}fm2_feedback_results' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetch_all(MYSQLI_ASSOC);
assertSameValue([['COLUMN_NAME'=>'feedback_id','REFERENCED_TABLE_NAME'=>$f->p.'fm2_feedback','REFERENCED_COLUMN_NAME'=>'id']],$fk,'result belongs to immutable feedback root');
