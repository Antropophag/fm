<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Indexed, rebuildable read model; immutable input/results remain owned by schema45. */
final class FactoryNumberProjectionSchemaMigration
{
    public const TABLES=['fm2_factory_projection_meta','fm2_factory_projection_rows','fm2_factory_projection_houses'];
    private const DDL=[
        'fm2_factory_projection_meta'=>"(`run_id` char(36) NOT NULL,`metadata_json` longtext NOT NULL,PRIMARY KEY (`run_id`),CHECK (JSON_VALID(`metadata_json`)))",
        'fm2_factory_projection_rows'=>"(`run_id` char(36) NOT NULL,`view_kind` varchar(8) NOT NULL,`row_key` varchar(128) NOT NULL,`sort_priority` smallint(5) unsigned NOT NULL,`sort_id` bigint(20) unsigned NOT NULL,`status` varchar(64) NOT NULL,`display_status` varchar(32) NOT NULL,`reason` varchar(64) NOT NULL,`program` varchar(64) NOT NULL,`start_year` varchar(8) NOT NULL,`has_address` tinyint(3) unsigned NOT NULL,`number_missing` tinyint(3) unsigned NOT NULL,`search_text` text NOT NULL,`row_json` longtext NOT NULL,PRIMARY KEY (`run_id`,`view_kind`,`row_key`),KEY `page_order` (`run_id`,`view_kind`,`sort_priority`,`sort_id`,`row_key`),KEY `status_filter` (`run_id`,`view_kind`,`status`),KEY `display_filter` (`run_id`,`view_kind`,`display_status`),KEY `program_filter` (`run_id`,`view_kind`,`program`,`start_year`),KEY `reason_filter` (`run_id`,`view_kind`,`reason`),CHECK (JSON_VALID(`row_json`)))",
        'fm2_factory_projection_houses'=>"(`run_id` char(36) NOT NULL,`house_id` varchar(128) NOT NULL,`search_text` text NOT NULL,`house_json` longtext NOT NULL,PRIMARY KEY (`run_id`,`house_id`),CHECK (JSON_VALID(`house_json`)))",
    ];
    private const COLUMNS=[
        'fm2_factory_projection_meta'=>[['run_id','char(36)','NO'],['metadata_json','longtext','NO']],
        'fm2_factory_projection_rows'=>[['run_id','char(36)','NO'],['view_kind','varchar(8)','NO'],['row_key','varchar(128)','NO'],['sort_priority','smallint(5) unsigned','NO'],['sort_id','bigint(20) unsigned','NO'],['status','varchar(64)','NO'],['display_status','varchar(32)','NO'],['reason','varchar(64)','NO'],['program','varchar(64)','NO'],['start_year','varchar(8)','NO'],['has_address','tinyint(3) unsigned','NO'],['number_missing','tinyint(3) unsigned','NO'],['search_text','text','NO'],['row_json','longtext','NO']],
        'fm2_factory_projection_houses'=>[['run_id','char(36)','NO'],['house_id','varchar(128)','NO'],['search_text','text','NO'],['house_json','longtext','NO']],
    ];
    private const KEYS=[
        'fm2_factory_projection_meta'=>['PRIMARY'=>[0,'run_id']],
        'fm2_factory_projection_rows'=>['PRIMARY'=>[0,'run_id,view_kind,row_key'],'display_filter'=>[1,'run_id,view_kind,display_status'],'page_order'=>[1,'run_id,view_kind,sort_priority,sort_id,row_key'],'program_filter'=>[1,'run_id,view_kind,program,start_year'],'reason_filter'=>[1,'run_id,view_kind,reason'],'status_filter'=>[1,'run_id,view_kind,status']],
        'fm2_factory_projection_houses'=>['PRIMARY'=>[0,'run_id,house_id']],
    ];
    public static function apply(\mysqli$db,string$prefix):array
    {
        self::validPrefix($prefix);foreach(self::TABLES as$table)if(self::exists($db,$prefix.$table))self::assertTable($db,$prefix,$table);
        $created=[];foreach(self::TABLES as$table){if(self::exists($db,$prefix.$table))continue;$db->query("CREATE TABLE `{$prefix}{$table}` ".self::DDL[$table].' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');$created[]=$table;}
        self::assertCompatible($db,$prefix);return['applied'=>$created!==[],'schemaVersion'=>46,'tablesCreated'=>$created];
    }
    public static function assertCompatible(\mysqli$db,string$prefix):void
    {self::validPrefix($prefix);foreach(self::TABLES as$table)self::assertTable($db,$prefix,$table);}
    private static function assertTable(\mysqli$db,string$prefix,string$table):void
    {
        $name=$prefix.$table;$escaped=$db->real_escape_string($name);$properties=$db->query("SELECT ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}'")->fetch_assoc();if(!$properties||$properties['ENGINE']!=='InnoDB'||$properties['TABLE_COLLATION']!=='utf8mb4_bin')throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
        $columns=$db->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}' ORDER BY ORDINAL_POSITION")->fetch_all(MYSQLI_NUM);foreach($columns as&$row)if($row[3]==='NULL')$row[3]=null;unset($row);$expected=array_map(static fn(array$c):array=>[$c[0],$c[1],$c[2],null,''],self::COLUMNS[$table]);if($columns!==$expected)throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
        if((int)$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}' AND CHARACTER_SET_NAME IS NOT NULL AND COLLATION_NAME<>'utf8mb4_bin'")->fetch_column()!==0)throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
        $keys=[];foreach($db->query("SELECT INDEX_NAME,NON_UNIQUE,COLUMN_NAME,SUB_PART,INDEX_TYPE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}' ORDER BY BINARY INDEX_NAME,SEQ_IN_INDEX")->fetch_all(MYSQLI_NUM)as[$index,$nonUnique,$column,$part,$type]){if($part!==null||$type!=='BTREE')throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');$keys[$index]??=[(int)$nonUnique,''];$keys[$index][1].=($keys[$index][1]===''?'':',').$column;}$expectedKeys=self::KEYS[$table];ksort($expectedKeys,SORT_STRING);if($keys!==$expectedKeys)throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
        $field=$table==='fm2_factory_projection_meta'?'metadata_json':($table==='fm2_factory_projection_rows'?'row_json':'house_json');$checks=array_column($db->query("SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}'")->fetch_all(MYSQLI_NUM),0);if(count($checks)!==1||!str_contains(self::normalize((string)$checks[0]),self::normalize("json_valid({$field})")))throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
        if((int)$db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='{$escaped}'")->fetch_column()!==0)throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
    }
    private static function normalize(string$v):string{return strtolower((string)preg_replace('/[^a-z0-9_]+/i','',$v));}
    private static function exists(\mysqli$db,string$name):bool{$escaped=$db->real_escape_string($name);return(int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}'")->fetch_column()===1;}
    private static function validPrefix(string$prefix):void{if(preg_match('/^[A-Za-z0-9_]{0,25}$/D',$prefix)!==1)throw new \InvalidArgumentException('INVALID_TABLE_PREFIX');}
}
