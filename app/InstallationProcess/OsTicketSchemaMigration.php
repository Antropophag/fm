<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class OsTicketSchemaMigration
{
    private static function schema(string $p): array
    {
        if (!preg_match('/^[A-Za-z0-9_]{0,25}$/D', $p)) throw new \InvalidArgumentException('INVALID_TABLE_PREFIX');
        return [
            'fm2_osticket_versions' => [
                'id'=>'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', 'number'=>'VARCHAR(64) NOT NULL',
                'ticket_id'=>'BIGINT UNSIGNED NULL', 'category'=>'VARCHAR(255) NOT NULL',
                'status'=>'VARCHAR(255) NOT NULL', 'reason'=>'VARCHAR(2048) NOT NULL',
                'created_at'=>'DATETIME NOT NULL', 'updated_at'=>'DATETIME NULL', 'closed_at'=>'DATETIME NULL',
                'observed_at'=>'DATETIME(6) NOT NULL', 'origin'=>'VARCHAR(8) NOT NULL',
                'digest'=>'CHAR(64) NOT NULL',
                'PRIMARY KEY(id)', 'KEY by_number(number,id)', 'KEY by_remote(ticket_id,id)',
            ],
            'fm2_osticket_numbers' => [
                'version_id'=>'BIGINT UNSIGNED NOT NULL', 'factory_number'=>'CHAR(8) NOT NULL',
                'PRIMARY KEY(version_id,factory_number)', 'KEY by_factory(factory_number,version_id)',
                "FOREIGN KEY(version_id) REFERENCES `{$p}fm2_osticket_versions`(id)",
            ],
            'fm2_osticket_sync' => [
                'id'=>'TINYINT UNSIGNED NOT NULL', 'through_at'=>'DATETIME NULL',
                'last_success'=>'DATETIME NULL', 'failure'=>'VARCHAR(64) NULL',
                'recheck_cursor'=>'BIGINT UNSIGNED NOT NULL DEFAULT 0', 'PRIMARY KEY(id)',
            ],
            'fm2_osticket_decisions' => [
                'id'=>'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT', 'installation_case_id'=>'BIGINT UNSIGNED NOT NULL',
                'version_id'=>'BIGINT UNSIGNED NOT NULL','normalized_number_sha256'=>'CHAR(64) NOT NULL',
                'revision'=>'INT UNSIGNED NOT NULL', 'delay_days'=>'SMALLINT UNSIGNED NOT NULL',
                'note'=>'VARCHAR(500) NOT NULL', 'actor_user_id'=>'BIGINT UNSIGNED NOT NULL',
                'request_id'=>'CHAR(36) NOT NULL', 'request_fingerprint'=>'CHAR(64) NOT NULL',
                'recorded_at'=>'DATETIME(6) NOT NULL', 'PRIMARY KEY(id)',
                'UNIQUE KEY by_request(actor_user_id,request_id)',
                'UNIQUE KEY by_revision(installation_case_id,normalized_number_sha256,revision)',
                "FOREIGN KEY(installation_case_id) REFERENCES `{$p}fm2_installation_cases`(id)",
                "FOREIGN KEY(actor_user_id) REFERENCES `{$p}fm2_pilot_users`(user_id)",
                "FOREIGN KEY(version_id) REFERENCES `{$p}fm2_osticket_versions`(id)",
            ],
        ];
    }

    public static function apply(\mysqli $db, string $prefix=''): array
    {
        // MariaDB DDL commits implicitly: validate all existing parts before creating any missing table.
        if (!self::compatible($db,$prefix,true)) return ['applied'=>false,'schemaVersion'=>49,'reason'=>'SCHEMA_MIGRATION_CONFLICT'];
        $created=[];
        foreach (self::schema($prefix) as $name=>$parts) {
            $table=$prefix.$name;
            $s=$db->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
            $s->execute([$table]);
            if ($s->get_result()->fetch_column()) continue;
            $ddl=[];
            foreach ($parts as $key=>$part) $ddl[]=is_int($key)?$part:"`$key` $part";
            $db->query("CREATE TABLE `$table` (".implode(',', $ddl).') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');
            $created[]=$table;
        }
        if (!self::isCompleteCompatible($db,$prefix)) return ['applied'=>false,'schemaVersion'=>49,'reason'=>'SCHEMA_MIGRATION_CONFLICT'];
        return ['applied'=>$created!==[], 'schemaVersion'=>49,'tablesCreated'=>$created,'tablesUpgraded'=>[]];
    }

    public static function isCompleteCompatible(\mysqli $db,string $prefix=''): bool
    {
        return self::compatible($db,$prefix,false);
    }

    private static function compatible(\mysqli $db,string $prefix,bool $allowMissing):bool
    {
        return self::compatibleUsing(static function(string $sql,array $args) use ($db):array {
            $s=$db->prepare($sql);$s->execute($args);return $s->get_result()->fetch_all(MYSQLI_ASSOC);
        },$prefix,$allowMissing);
    }

    public static function compatibleUsing(\Closure $read,string $prefix,bool $allowMissing=false):bool
    {
        $schema=self::schema($prefix);
        $tables=array_map(fn($name)=>$prefix.$name,array_keys($schema));
        $filter='TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (?,?,?,?)';
        $columns=$indexes=$references=[];
        foreach ($read("SELECT ENGINE FROM information_schema.TABLES WHERE $filter",$tables) as $row) {
            if ($row['ENGINE']!=='InnoDB') return false;
        }
        foreach ($read("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,EXTRA,COLLATION_NAME FROM information_schema.COLUMNS WHERE $filter",$tables) as $r) {
            $type=strtoupper(preg_replace('/^(bigint|int|smallint|tinyint)\\(\\d+\\)/','$1',$r['COLUMN_TYPE']));
            if ($r['COLLATION_NAME']!==null && $r['COLLATION_NAME']!=='utf8mb4_bin') return false;
            $columns[$r['TABLE_NAME']][$r['COLUMN_NAME']]=$type.($r['IS_NULLABLE']==='YES'?' NULL':' NOT NULL').($r['EXTRA']?' '.strtoupper($r['EXTRA']):'');
        }
        foreach ($read("SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols FROM information_schema.STATISTICS WHERE $filter GROUP BY TABLE_NAME,INDEX_NAME,NON_UNIQUE",$tables) as $r) {
            $indexes[$r['TABLE_NAME']][]=($r['INDEX_NAME']==='PRIMARY'?'PRIMARY KEY':((int)$r['NON_UNIQUE']?'KEY ':'UNIQUE KEY ').$r['INDEX_NAME']).'('.$r['cols'].')';
        }
        foreach ($read("SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE $filter AND REFERENCED_TABLE_NAME IS NOT NULL",$tables) as $r) {
            $references[$r['TABLE_NAME']][]="FOREIGN KEY({$r['COLUMN_NAME']}) REFERENCES `{$r['REFERENCED_TABLE_NAME']}`({$r['REFERENCED_COLUMN_NAME']})";
        }
        foreach ($schema as $name=>$parts) {
            $table=$prefix.$name;
            if ($allowMissing && !isset($columns[$table])) continue;
            if (count($columns[$table]??[])!==count(array_filter(array_keys($parts),'is_string'))) return false;
            foreach ($parts as $key=>$part) {
                if (is_int($key)) {
                    if (!in_array($part,[...($indexes[$table]??[]),...($references[$table]??[])],true)) return false;
                } elseif (($columns[$table][$key]??null)!==str_replace(' DEFAULT 0','',$part)) return false;
            }
        }
        return true;
    }
}
