<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Additive schema owned by ERP-FACTORY-NUMBER-LINK-001. */
final class FactoryNumberLinkSchemaMigration
{
    private const TABLES=['fm2_factory_number_link_events','fm2_factory_number_link_receipts','fm2_factory_number_link_reservations'];

    public static function apply(\mysqli $db,string $prefix=''):array
    {
        MariaDbSchemaInspector::validateTablePrefix($prefix);
        $name='fm2-factory-link-schema-'.substr(hash('sha256',$prefix),0,24);$q=$db->prepare('SELECT GET_LOCK(?,10)');$q->execute([$name]);
        if((int)$q->get_result()->fetch_column()!==1)throw new \RuntimeException('Schema migration lock unavailable.');
        try{
            $created=[];$upgraded=[];
            $edit=$prefix.'fm2_object_detail_edits';$event=$prefix.'fm2_object_detail_edit_events';
            self::requireTable($db,$edit);self::requireTable($db,$event);self::requireTable($db,$prefix.'fm2_equipment_fact_current');self::requireTable($db,$prefix.'fm2_equipment_fact_history');
            if(!self::column($db,$edit,'updated_by_actor_kind')){
                $db->query("ALTER TABLE `$edit` MODIFY updated_by_user_id BIGINT UNSIGNED NULL,ADD updated_by_actor_kind VARCHAR(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT 'user' AFTER updated_by_user_id,ADD updated_by_system_identity VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL AFTER updated_by_actor_kind,ADD CONSTRAINT ck_ode_actor CHECK((updated_by_actor_kind='user' AND updated_by_user_id IS NOT NULL AND updated_by_system_identity IS NULL) OR (updated_by_actor_kind='system' AND updated_by_user_id IS NULL AND updated_by_system_identity IS NOT NULL))");$upgraded[]='fm2_object_detail_edits';
            }
            if(!self::column($db,$event,'actor_kind')){
                $db->query("ALTER TABLE `$event` MODIFY actor_user_id BIGINT UNSIGNED NULL,ADD actor_kind VARCHAR(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT 'user' AFTER actor_user_id,ADD actor_system_identity VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL AFTER actor_kind,ADD CONSTRAINT ck_odee_actor CHECK((actor_kind='user' AND actor_user_id IS NOT NULL AND actor_system_identity IS NULL) OR (actor_kind='system' AND actor_user_id IS NULL AND actor_system_identity IS NOT NULL))");$upgraded[]='fm2_object_detail_edit_events';
            }
            $current=$prefix.'fm2_equipment_fact_current';$history=$prefix.'fm2_equipment_fact_history';
            if(!self::column($db,$current,'binding_revision')){$db->query("ALTER TABLE `$current` ADD binding_revision INT UNSIGNED NULL AFTER object_id,ADD binding_number_sha256 CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL AFTER binding_revision,ADD KEY binding_lineage(object_id,binding_revision,binding_number_sha256),ADD CONSTRAINT ck_ef_current_binding CHECK((binding_revision IS NULL AND binding_number_sha256 IS NULL) OR (binding_revision IS NOT NULL AND binding_number_sha256 REGEXP '^[0-9a-f]{64}$'))");$upgraded[]='fm2_equipment_fact_current';}
            if(!self::column($db,$history,'binding_revision')){$db->query("ALTER TABLE `$history` ADD binding_revision INT UNSIGNED NULL AFTER object_id,ADD binding_number_sha256 CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL AFTER binding_revision,ADD CONSTRAINT ck_ef_history_binding CHECK((binding_revision IS NULL AND binding_number_sha256 IS NULL) OR (binding_revision IS NOT NULL AND binding_number_sha256 REGEXP '^[0-9a-f]{64}$'))");$upgraded[]='fm2_equipment_fact_history';}
            $ddl=[
                'fm2_factory_number_link_events'=>"CREATE TABLE `%s`(event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,installation_case_id BIGINT UNSIGNED NOT NULL,object_id BIGINT UNSIGNED NOT NULL,binding_revision INT UNSIGNED NOT NULL,event_type VARCHAR(24) NOT NULL,old_number VARCHAR(120) NULL,new_number VARCHAR(120) NULL,actor_kind VARCHAR(10) NOT NULL,actor_user_id BIGINT UNSIGNED NULL,actor_system_identity VARCHAR(80) NULL,scope_key CHAR(64) NULL,publication_revision INT UNSIGNED NULL,publication_run_id CHAR(36) NULL,qualified_unit_id VARCHAR(255) NULL,input_fingerprint CHAR(64) NOT NULL,evidence_json JSON NOT NULL,occurred_at_utc DATETIME(6) NOT NULL,request_id CHAR(36) NOT NULL,PRIMARY KEY(event_id),UNIQUE KEY object_binding_revision(object_id,binding_revision),UNIQUE KEY link_event_request(request_id),KEY case_link_history(installation_case_id,event_id),CONSTRAINT ck_fnle_type CHECK(event_type IN('auto_assign','manual_change','manual_clear')),CONSTRAINT ck_fnle_actor CHECK((actor_kind='user' AND actor_user_id IS NOT NULL AND actor_system_identity IS NULL) OR (actor_kind='system' AND actor_user_id IS NULL AND actor_system_identity IS NOT NULL)),CONSTRAINT ck_fnle_input CHECK(input_fingerprint REGEXP '^[0-9a-f]{64}$'),CONSTRAINT ck_fnle_evidence CHECK(JSON_VALID(evidence_json)))ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin",
                'fm2_factory_number_link_receipts'=>"CREATE TABLE `%s`(request_id CHAR(36) NOT NULL,request_fingerprint CHAR(64) NOT NULL,object_id BIGINT UNSIGNED NOT NULL,outcome_json JSON NOT NULL,outcome_sha256 CHAR(64) NOT NULL,created_at_utc DATETIME(6) NOT NULL,PRIMARY KEY(request_id),KEY object_link_receipts(object_id,created_at_utc),CONSTRAINT ck_fnlr_fingerprint CHECK(request_fingerprint REGEXP '^[0-9a-f]{64}$'),CONSTRAINT ck_fnlr_outcome_hash CHECK(outcome_sha256 REGEXP '^[0-9a-f]{64}$'),CONSTRAINT ck_fnlr_outcome CHECK(JSON_VALID(outcome_json)))ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin",
                'fm2_factory_number_link_reservations'=>"CREATE TABLE `%s`(object_id BIGINT UNSIGNED NOT NULL,installation_case_id BIGINT UNSIGNED NOT NULL,binding_revision INT UNSIGNED NOT NULL,factory_number VARCHAR(120) NOT NULL,source_system VARCHAR(40) NOT NULL,qualified_unit_id VARCHAR(255) NOT NULL,scope_key CHAR(64) NOT NULL,publication_revision INT UNSIGNED NOT NULL,publication_run_id CHAR(36) NOT NULL,input_fingerprint CHAR(64) NOT NULL,event_id BIGINT UNSIGNED NOT NULL,created_at_utc DATETIME(6) NOT NULL,PRIMARY KEY(object_id),UNIQUE KEY reserved_factory_number(factory_number),UNIQUE KEY reserved_source_unit(source_system,qualified_unit_id),KEY reservation_event(event_id),CONSTRAINT ck_fnlres_input CHECK(input_fingerprint REGEXP '^[0-9a-f]{64}$'))ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin",
            ];
            foreach($ddl as$n=>$sql){$table=$prefix.$n;if(!self::table($db,$table)){$db->query(sprintf($sql,$table));$created[]=$n;}}
            foreach(['fm2_factory_number_link_events','fm2_factory_number_link_receipts']as$n)foreach(['UPDATE','DELETE']as$verb){$trigger=$prefix.($n==='fm2_factory_number_link_events'?'factory_link_events':'factory_link_receipts').'_no_'.strtolower($verb);if(!self::trigger($db,$trigger))$db->query("CREATE TRIGGER `$trigger` BEFORE $verb ON `{$prefix}{$n}` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='FACTORY_LINK_APPEND_ONLY'");}
            self::assertCompatible($db,$prefix);
            return['applied'=>$created!==[]||$upgraded!==[],'schemaVersion'=>46,'tablesCreated'=>$created,'tablesUpgraded'=>$upgraded];
        }finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$name]);}
    }

    public static function assertCompatible(\mysqli $db,string $prefix=''):void
    {
        foreach(self::TABLES as$n)self::requireTable($db,$prefix.$n);
        foreach([[$prefix.'fm2_object_detail_edits','updated_by_actor_kind'],[$prefix.'fm2_object_detail_edits','updated_by_system_identity'],[$prefix.'fm2_object_detail_edit_events','actor_kind'],[$prefix.'fm2_object_detail_edit_events','actor_system_identity'],[$prefix.'fm2_equipment_fact_current','binding_revision'],[$prefix.'fm2_equipment_fact_current','binding_number_sha256'],[$prefix.'fm2_equipment_fact_history','binding_revision'],[$prefix.'fm2_equipment_fact_history','binding_number_sha256']]as[$t,$c])if(!self::column($db,$t,$c))throw new \RuntimeException('Incompatible factory number link schema.');
        $expected=['reserved_factory_number'=>'factory_number','reserved_source_unit'=>'source_system,qualified_unit_id'];foreach($expected as$i=>$columns){$s=$db->prepare('SELECT NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) columns_csv FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=? GROUP BY NON_UNIQUE');$s->execute([$prefix.'fm2_factory_number_link_reservations',$i]);$row=$s->get_result()->fetch_assoc();if($row===null||(int)$row['NON_UNIQUE']!==0||$row['columns_csv']!==$columns)throw new \RuntimeException('Incompatible factory number reservation uniqueness.');}
    }
    private static function requireTable(\mysqli$db,string$t):void{if(!self::table($db,$t))throw new \RuntimeException('Required schema missing: '.$t);}
    private static function table(\mysqli$db,string$t):bool{$s=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$s->execute([$t]);return(int)$s->get_result()->fetch_column()===1;}
    private static function column(\mysqli$db,string$t,string$c):bool{$s=$db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');$s->execute([$t,$c]);return(int)$s->get_result()->fetch_column()===1;}
    private static function trigger(\mysqli$db,string$t):bool{$s=$db->prepare('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=?');$s->execute([$t]);return(int)$s->get_result()->fetch_column()===1;}
}
