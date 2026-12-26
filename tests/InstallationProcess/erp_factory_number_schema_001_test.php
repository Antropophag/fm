<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__,2).'/vendor/autoload.php';
require dirname(__DIR__).'/Support/FactoryNumberSchema45Contract.php';
require dirname(__DIR__).'/Support/AddressSchema44PreservationFixture.php';
use FMonitor2\InstallationProcess\FactoryNumberReconciliationSchemaMigration as Migration;
use FMonitor2\InstallationProcess\ProductionPilotMigrationCatalogue as Catalogue;
use FMonitor2\InstallationProcess\CanonicalMigrationApplication as Canonical;
use FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV45 as Recovery;
assertSameValue(true,class_exists(Migration::class),'INTENDED_RED ERP-FACTORY-NUMBER-SCHEMA45 migration absent');
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$db=new mysqli(getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1',getenv('FMONITOR_TEST_DB_ADMIN_USER')?:'root',getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local','',(int)(getenv('FMONITOR_TEST_DB_PORT')?:23306));
$database='t_factory45_'.bin2hex(random_bytes(6));$db->query("CREATE DATABASE `$database`");$db->select_db($database);$p='s45_';
$reject=static function(callable $fn,string $label):void{$failed=false;try{$fn();}catch(Throwable){$failed=true;}assertSameValue(true,$failed,$label);};
try {
    $catalogue=Catalogue::migrations();assertSameValue(Migration::class,$catalogue[45]??null,'canonical45 registered');assertSameValue(range(1,49),array_keys($catalogue),'complete current canonical catalogue');$catalogue=array_slice($catalogue,0,45,true); // This verifier deliberately owns the historical45 schema.
    $pre=array_slice($catalogue,0,44,true);assertSameValue(0,Canonical::run($db,$p,$pre)['exitCode'],'valid compatible44');
    $db->query("INSERT INTO {$p}fm_maintable(id) VALUES(501)");
    assertSameValue(0,Canonical::run($db,$p,$pre)['exitCode'],'established44 allocation replay before snapshot');
    $before44=AddressSchema44PreservationFixture::seed($db,$p,501,901);
    $old=[];foreach($db->query('SHOW TABLES')->fetch_all(MYSQLI_NUM) as [$table])$old[$table]=[$db->query("SHOW CREATE TABLE `$table`")->fetch_row()[1],$db->query("SELECT * FROM `$table`")->fetch_all(MYSQLI_ASSOC)];
    assertSameValue(true,Migration::apply($db,$p)['applied'],'fresh45');
    foreach($old as$table=>$expected)assertSameValue($expected,[$db->query("SHOW CREATE TABLE `$table`")->fetch_row()[1],$db->query("SELECT * FROM `$table`")->fetch_all(MYSQLI_ASSOC)],'predecessor untouched '.$table);
    $definitions=FactoryNumberSchema45Contract::tables();$names=array_keys($definitions);
    assertSameValue(129,count(Recovery::tables($p)),'literal recovery129');assertSameValue(65,count(Recovery::autoIncrement($p)),'no new counters');
    $actualTables=array_column($db->query('SHOW TABLES')->fetch_all(MYSQLI_NUM),0);sort($actualTables,SORT_STRING);assertSameValue($actualTables,Recovery::tables($p),'exact restore inventory');
    foreach($definitions as$name=>$definition) {
        $table=$p.$name;
        assertSameValue(['InnoDB','utf8mb4_bin'],$db->query("SELECT ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table'")->fetch_row(),'transactional binary '.$name);
        $columns=$db->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' ORDER BY ORDINAL_POSITION")->fetch_all(MYSQLI_NUM);
        foreach($columns as&$row)if($row[3]==='NULL')$row[3]=null;unset($row);
        assertSameValue(FactoryNumberSchema45Contract::columns($definition),$columns,'exact columns '.$name);
        assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' AND CHARACTER_SET_NAME IS NOT NULL AND COLLATION_NAME<>'utf8mb4_bin'")->fetch_column(),'all text binary '.$name);
        $keys=[];foreach($db->query("SELECT INDEX_NAME,NON_UNIQUE,COLUMN_NAME,SUB_PART,INDEX_TYPE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$table' ORDER BY BINARY INDEX_NAME,SEQ_IN_INDEX")->fetch_all(MYSQLI_NUM)as[$index,$nonunique,$column,$part,$type]){
            assertSameValue([null,'BTREE'],[$part,$type],'full btree '.$name);$keys[$index]??=[(int)$nonunique,''];$keys[$index][1].=($keys[$index][1]===''?'':',').$column;
        }
        $expected=$definition['keys'];ksort($expected,SORT_STRING);assertSameValue($expected,$keys,'exact indexes '.$name);
        $checks=array_map([FactoryNumberSchema45Contract::class,'normalizeCheck'],array_column($db->query("SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='$table'")->fetch_all(MYSQLI_NUM),0));sort($checks,SORT_STRING);
        $expected=array_map([FactoryNumberSchema45Contract::class,'normalizeCheck'],$definition['checks']);sort($expected,SORT_STRING);assertSameValue($expected,$checks,'exact checks '.$name);
        $foreign=$db->query("SELECT k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.UPDATE_RULE,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.TABLE_NAME='$table' ORDER BY BINARY k.CONSTRAINT_NAME,k.ORDINAL_POSITION")->fetch_all(MYSQLI_NUM);
        $expected=[];foreach($definition['foreign']??[]as$f){$local=(array)$f[0];$remote=(array)$f[2];foreach($local as$i=>$column)$expected[]=[$column,$p.$f[1],$remote[$i],'RESTRICT','RESTRICT'];}assertSameValue($expected,$foreign,'exact restrictive FK '.$name);
        assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='$table'")->fetch_column(),'no unexpected trigger '.$name);
    }
    FactoryNumberSchema45Contract::seed($db,$p,$names);$populated=FactoryNumberSchema45Contract::snapshot($db,$p);
    foreach(['assertCompatible','apply']as$method){Migration::$method($db,$p);assertSameValue($populated,FactoryNumberSchema45Contract::snapshot($db,$p),'preserve all45 evidence '.$method);}
    assertSameValue(0,Canonical::run($db,$p,$catalogue)['exitCode'],'canonical45 adoption');assertSameValue(0,Canonical::run($db,$p,$catalogue)['exitCode'],'canonical45 replay');
    assertSameValue($populated,FactoryNumberSchema45Contract::snapshot($db,$p),'canonical retains evidence');assertSameValue($before44,AddressSchema44PreservationFixture::snapshot($db,$p),'canonical retains44 claims cache receipts and counters');
    // SQL enforcement, independent of application checks. Roll back each probe.
    $probes=[
        ['fm2_factory_match_chunks','item_count=0'],['fm2_factory_match_chunks',"payload_json='{}',payload_sha256=SHA2('{}',256)"],['fm2_factory_match_chunks',"payload_sha256=REPEAT('0',64)"],['fm2_factory_match_chunks','item_count=129'],
        ['fm2_factory_match_chunks',"payload_json=CONCAT('[\"',REPEAT('x',4194304),'\"]'),payload_sha256=SHA2(payload_json,256)"],
        ['fm2_factory_match_heads',"scope_key=REPEAT('b',64)"],['fm2_factory_address_current',"scope_key=REPEAT('b',64)"],['fm2_factory_address_current',"subject_key=REPEAT('b',64)"],['fm2_factory_address_current','revision=2'],['fm2_factory_address_events','revision=0'],['fm2_factory_address_events',"kind='equipment_override'"],
        ['fm2_factory_match_receipts','actor_user_id=0'],['fm2_factory_match_rematch','completed_revision=2'],['fm2_factory_match_rematch',"lease_owner='22222222-2222-4222-8222-222222222222'"],
        ['fm2_factory_house_cache','entry_version=0'],['fm2_factory_house_cache',"expires_at_utc='2026-01-01'"],
        ['fm2_factory_paid_batches','reserved_count=2'],['fm2_factory_paid_attempts',"state='retry'"],['fm2_factory_paid_attempts','inflight_key=NULL'],['fm2_factory_paid_attempts',"state='completed'"],
    ];
    foreach($probes as[$name,$set]){$db->begin_transaction();try{$reject(static fn()=>$db->query("UPDATE `{$p}{$name}` SET $set"),'SQL rejects '.$name.' '.$set);}finally{$db->rollback();}}
    foreach($definitions as$name=>$definition)foreach($definition['columns']as$column)if(preg_match('/^(\w+)_json /',$column,$m)){
        $field=$m[1];$db->begin_transaction();try{$reject(static fn()=>$db->query("UPDATE `{$p}{$name}` SET {$field}_json='invalid',{$field}_sha256=SHA2('invalid',256)"),'invalid JSON '.$name);$reject(static fn()=>$db->query("UPDATE `{$p}{$name}` SET {$field}_sha256=REPEAT('0',64)"),'invalid checksum '.$name);}finally{$db->rollback();}
    }
    $db->begin_transaction();try{$reject(static fn()=>$db->query("INSERT INTO {$p}fm2_factory_paid_attempts SELECT '22222222-2222-4222-8222-222222222222',batch_id,request_sha256,state,inflight_key,created_at_utc,updated_at_utc,outcome_json,outcome_sha256 FROM {$p}fm2_factory_paid_attempts"),'single flight survives unknown');}finally{$db->rollback();}
    // Interrupted prefixes: retain existing populated siblings and only create the suffix.
    $ddl=[];foreach($names as$name)$ddl[$name]=$db->query("SHOW CREATE TABLE `{$p}{$name}`")->fetch_row()[1];
    foreach(range(0,9)as$count){foreach(array_reverse($names)as$name)$db->query("DROP TABLE `{$p}{$name}`");foreach(array_slice($names,0,$count)as$name)$db->query($ddl[$name]);FactoryNumberSchema45Contract::seed($db,$p,array_slice($names,0,$count));$existing=FactoryNumberSchema45Contract::snapshot($db,$p);$applied=Migration::apply($db,$p);assertSameValue(array_slice($names,$count),$applied['tablesCreated'],'exact interrupted suffix '.$count);$allTables=array_column($db->query('SHOW TABLES')->fetch_all(MYSQLI_NUM),0);sort($allTables,SORT_STRING);assertSameValue(Recovery::tables($p),$allTables,'no extra tables after interrupted prefix '.$count);$after=FactoryNumberSchema45Contract::snapshot($db,$p);foreach($existing as$name=>$rows)assertSameValue($rows,$after[$name],'interrupted existing preserved '.$count.' '.$name);Migration::assertCompatible($db,$p);$replay=Migration::apply($db,$p);assertSameValue([false,[]],[$replay['applied'],$replay['tablesCreated']],'interrupted replay '.$count);}
    // Drift in every table must reject BEFORE creating missing last sibling.
    foreach($names as$name){
        if($name==='fm2_factory_paid_attempts')continue;
        $db->query("ALTER TABLE `{$p}{$name}` ADD unexpected INT NULL");$db->query("DROP TABLE {$p}fm2_factory_paid_attempts");$before=FactoryNumberSchema45Contract::snapshot($db,$p);
        foreach(['assertCompatible','apply']as$method){$reject(static fn()=>Migration::$method($db,$p),'drift rejects '.$name.' '.$method);assertSameValue($before,FactoryNumberSchema45Contract::snapshot($db,$p),'drift never creates or repairs');}
        $db->query("ALTER TABLE `{$p}{$name}` DROP unexpected");$db->query($ddl['fm2_factory_paid_attempts']);
    }
    // Paid attempts themselves must be validated before any absent sibling is created.
    $attemptTable=$p.'fm2_factory_paid_attempts';
    $checks=$db->query("SELECT CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='$attemptTable'")->fetch_all(MYSQLI_ASSOC);
    $foreignName=$db->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='$attemptTable' AND REFERENCED_TABLE_NAME IS NOT NULL LIMIT 1")->fetch_column();
    $drifts=['ADD unexpected INT NULL','DROP INDEX one_inflight',"DROP FOREIGN KEY `$foreignName`"];
    foreach($checks as$check)if(str_contains($check['CHECK_CLAUSE'],'inflight_key')||str_starts_with(FactoryNumberSchema45Contract::normalizeCheck($check['CHECK_CLAUSE']),'statein'))$drifts[]="DROP CONSTRAINT `{$check['CONSTRAINT_NAME']}`,ADD CONSTRAINT `{$check['CONSTRAINT_NAME']}` CHECK (({$check['CHECK_CLAUSE']}) OR 1=1)";
    assertSameValue(5,count($drifts),'column unique FK state and single-flight drift matrix');
    foreach($drifts as$alter){
        $db->query("ALTER TABLE `$attemptTable` $alter");$db->query("DROP TABLE {$p}fm2_factory_match_rematch");$before=FactoryNumberSchema45Contract::snapshot($db,$p);
        foreach(['assertCompatible','apply']as$method){$reject(static fn()=>Migration::$method($db,$p),'paid attempt drift '.$method);assertSameValue($before,FactoryNumberSchema45Contract::snapshot($db,$p),'paid drift no writes before rejection');}
        $db->query("DROP TABLE `$attemptTable`");$db->query($ddl['fm2_factory_paid_attempts']);$db->query($ddl['fm2_factory_match_rematch']);
    }
    $checks=$db->query("SELECT CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='$attemptTable'")->fetch_all(MYSQLI_ASSOC);
    foreach($checks as$check)if(str_contains($check['CHECK_CLAUSE'],'inflight_key')){
        $constraint=$check['CONSTRAINT_NAME'];$db->query("ALTER TABLE `$attemptTable` DROP CONSTRAINT `$constraint`,ADD CONSTRAINT `$constraint` CHECK(state IN('reserved','unknown') AND (inflight_key=request_sha256 AND inflight_key IS NOT NULL OR state IN('completed','cancelled')) AND inflight_key IS NULL)");
        $before=FactoryNumberSchema45Contract::snapshot($db,$p);foreach(['assertCompatible','apply']as$method){$reject(static fn()=>Migration::$method($db,$p),'INTENDED_RED ERP-SCHEMA45 logical grouping drift '.$method);assertSameValue($before,FactoryNumberSchema45Contract::snapshot($db,$p),'logical grouping drift no repair');}
        $db->query("DROP TABLE `$attemptTable`");$db->query($ddl['fm2_factory_paid_attempts']);
    }
    $checks=$db->query("SELECT CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='$attemptTable'")->fetch_all(MYSQLI_ASSOC);
    foreach($checks as$check)if(str_starts_with(FactoryNumberSchema45Contract::normalizeCheck($check['CHECK_CLAUSE']),'statein')){
        $constraint=$check['CONSTRAINT_NAME'];$changed=str_replace("'reserved'","'RESERVED'",$check['CHECK_CLAUSE']);$db->query("ALTER TABLE `$attemptTable` DROP CONSTRAINT `$constraint`,ADD CONSTRAINT `$constraint` CHECK($changed)");
        $before=FactoryNumberSchema45Contract::snapshot($db,$p);foreach(['assertCompatible','apply']as$method){$reject(static fn()=>Migration::$method($db,$p),'binary literal case drift '.$method);assertSameValue($before,FactoryNumberSchema45Contract::snapshot($db,$p),'literal drift no repair');}
        $db->query("DROP TABLE `$attemptTable`");$db->query($ddl['fm2_factory_paid_attempts']);
    }
    // A superficially present, weakened paid quota is incompatible.
    $table=$p.'fm2_factory_paid_batches';$checks=$db->query("SELECT CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='$table'")->fetch_all(MYSQLI_ASSOC);
    foreach($checks as$check)if(FactoryNumberSchema45Contract::normalizeCheck($check['CHECK_CLAUSE'])==='reserved_count<=request_cap'){
        $constraint=$check['CONSTRAINT_NAME'];$db->query("ALTER TABLE `$table` DROP CONSTRAINT `$constraint`,ADD CONSTRAINT `$constraint` CHECK(reserved_count<=request_cap OR 1=1)");$before=FactoryNumberSchema45Contract::snapshot($db,$p);foreach(['assertCompatible','apply']as$method){$reject(static fn()=>Migration::$method($db,$p),'weak quota '.$method);assertSameValue($before,FactoryNumberSchema45Contract::snapshot($db,$p),'weak quota no repair');}
    }
    echo "ERP-FACTORY-NUMBER-SCHEMA45 PASS\n";
} finally {$db->query("DROP DATABASE `$database`");$db->close();}
