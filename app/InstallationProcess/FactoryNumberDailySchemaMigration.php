<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class FactoryNumberDailySchemaMigration
{
    public static function apply(\mysqli$db,string$prefix):array
    {
        self::prefix($prefix);$existing=[];foreach(['fm2_factory_daily_state','fm2_factory_daily_attempts']as$t){$q=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$prefix.$t]);if((int)$q->get_result()->fetch_column()===1)$existing[]=$t;}$state="`{$prefix}fm2_factory_daily_state`";$attempts="`{$prefix}fm2_factory_daily_attempts`";
        $db->query("CREATE TABLE IF NOT EXISTS {$state}(scope_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,source_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,matching_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,source_observed_at DATETIME(6) NULL,last_attempt_at_utc DATETIME(6) NOT NULL,last_success_at_utc DATETIME(6) NULL,last_status VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,failure_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,source_json LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,source_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,PRIMARY KEY(scope_key),CONSTRAINT chk_factory_daily_state_source CHECK((source_json IS NULL AND source_sha256 IS NULL)OR(source_json IS NOT NULL AND source_sha256 IS NOT NULL)))ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
        $db->query("CREATE TABLE IF NOT EXISTS {$attempts}(attempt_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,scope_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,kind VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,requested_revision BIGINT UNSIGNED NOT NULL,source_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,matching_fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,status VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,failure_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,observed_at_utc DATETIME(6) NULL,recorded_at_utc DATETIME(6) NOT NULL,result_json LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,result_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,PRIMARY KEY(attempt_id),KEY ix_factory_daily_attempt_scope(scope_key,recorded_at_utc),CONSTRAINT chk_factory_daily_attempt_kind CHECK(kind IN('daily','rematch')),CONSTRAINT chk_factory_daily_attempt_status CHECK(status IN('published','replayed','unchanged','failed','conflict')))ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin");
        self::assertCompatible($db,$prefix);$created=array_values(array_diff(['fm2_factory_daily_state','fm2_factory_daily_attempts'],$existing));return['applied'=>$created!==[],'tablesCreated'=>$created,'schemaVersion'=>46];
    }
    public static function assertCompatible(\mysqli$db,string$prefix):void
    {
        self::prefix($prefix);foreach(['fm2_factory_daily_state'=>['scope_key','source_fingerprint','matching_fingerprint','source_observed_at','last_attempt_at_utc','last_success_at_utc','last_status','failure_code','source_json','source_sha256'],'fm2_factory_daily_attempts'=>['attempt_id','scope_key','kind','requested_revision','source_fingerprint','matching_fingerprint','status','failure_code','observed_at_utc','recorded_at_utc','result_json','result_sha256']]as$table=>$expected){$rows=$db->query("SHOW COLUMNS FROM `{$prefix}{$table}`")->fetch_all(MYSQLI_ASSOC);if(array_column($rows,'Field')!==$expected)throw new \RuntimeException('FACTORY_NUMBER_DAILY_SCHEMA_INCOMPATIBLE');}
    }
    private static function prefix(string$p):void{if(strlen($p)>25||preg_match('/^[A-Za-z0-9_]*$/D',$p)!==1)throw new \InvalidArgumentException();}
}
