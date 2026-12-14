<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Additive notification state owned by the factory reconciliation application. */
final class FactoryNumberNotificationSchemaMigration
{
    public const TABLE = 'fm2_factory_notification_states';

    public static function apply(\mysqli $db, string $prefix): array
    {
        self::validPrefix($prefix);
        if (!self::exists($db, $prefix.self::TABLE)) {
            $table = self::table($prefix);
            $db->query("CREATE TABLE {$table} (
              `scope_key` char(64) NOT NULL,
              `problem_key` char(64) NOT NULL,
              `category` varchar(16) NOT NULL,
              `problem_fingerprint` char(64) NOT NULL,
              `generation` bigint(20) unsigned NOT NULL,
              `active` tinyint(1) unsigned NOT NULL,
              `first_seen_at_utc` datetime(6) NOT NULL,
              `last_seen_at_utc` datetime(6) NOT NULL,
              `resolved_at_utc` datetime(6) NULL,
              PRIMARY KEY (`scope_key`,`problem_key`),
              KEY `active_category` (`scope_key`,`active`,`category`),
              CHECK (`scope_key` REGEXP '^[0-9a-f]{64}$'),
              CHECK (`problem_key` REGEXP '^[0-9a-f]{64}$'),
              CHECK (`problem_fingerprint` REGEXP '^[0-9a-f]{64}$'),
              CHECK (`category` IN ('object','source')),
              CHECK (`generation` > 0),
              CHECK (`active` IN (0,1)),
              CHECK ((`active`=1 AND `resolved_at_utc` IS NULL) OR (`active`=0 AND `resolved_at_utc` IS NOT NULL)),
              CHECK (`last_seen_at_utc` >= `first_seen_at_utc`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
            self::assertCompatible($db, $prefix);
            return ['applied'=>true,'tablesCreated'=>[self::TABLE]];
        }
        self::assertCompatible($db, $prefix);
        return ['applied'=>false,'tablesCreated'=>[]];
    }

    public static function assertCompatible(\mysqli $db, string $prefix): void
    {
        self::validPrefix($prefix);$name=$prefix.self::TABLE;$escaped=$db->real_escape_string($name);
        $table=$db->query("SELECT ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}'")->fetch_assoc();
        if(!$table||$table['ENGINE']!=='InnoDB'||$table['TABLE_COLLATION']!=='utf8mb4_bin')throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
        $actual=array_column($db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}' ORDER BY ORDINAL_POSITION")->fetch_all(MYSQLI_ASSOC),'COLUMN_NAME');
        $expected=['scope_key','problem_key','category','problem_fingerprint','generation','active','first_seen_at_utc','last_seen_at_utc','resolved_at_utc'];
        if($actual!==$expected)throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
        $primary=$db->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}' AND INDEX_NAME='PRIMARY'")->fetch_column();
        if($primary!=='scope_key,problem_key')throw new \RuntimeException('SCHEMA_MIGRATION_CONFLICT');
    }

    private static function exists(\mysqli $db,string $name):bool
    { $escaped=$db->real_escape_string($name);return(int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$escaped}'")->fetch_column()===1; }
    private static function validPrefix(string $prefix):void
    { if(preg_match('/^[A-Za-z0-9_]{0,25}$/D',$prefix)!==1)throw new \InvalidArgumentException('INVALID_TABLE_PREFIX'); }
    private static function table(string $prefix):string{return'`'.$prefix.self::TABLE.'`';}
}
