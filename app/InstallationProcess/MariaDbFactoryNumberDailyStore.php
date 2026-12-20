<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class MariaDbFactoryNumberDailyStore
{
    public static function create(\mysqli $db, string $prefix):self{return new self($db,$prefix);}
    public readonly MariaDbFactoryNumberReconciliationStore$reconciliation;
    public function __construct(public readonly \mysqli$db,public readonly string$prefix)
    {FactoryNumberDailySchemaMigration::assertCompatible($db,$prefix);$this->reconciliation=MariaDbFactoryNumberReconciliationStore::create($db,$prefix);}
    public function cached(string$scope,bool$withSource=true):?array
    {
        $r=$this->rows("SELECT * FROM `{$this->prefix}fm2_factory_daily_state` WHERE scope_key=?",[$scope])[0]??null;if($r===null||$r['source_json']===null)return null;
        if(!hash_equals((string)$r['source_sha256'],hash('sha256',(string)$r['source_json'])))throw new \RuntimeException('FACTORY_NUMBER_SOURCE_CACHE_INVALID');
        $stored=json_decode($r['source_json'],true,64,JSON_THROW_ON_ERROR);if(!is_array($stored))throw new \RuntimeException('FACTORY_NUMBER_SOURCE_CACHE_INVALID');
        $run=null;if(array_keys($stored)===['publicationRunId']){$run=$stored['publicationRunId'];if(!is_string($run)||preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',$run)!==1)throw new \RuntimeException('FACTORY_NUMBER_SOURCE_CACHE_INVALID');$publication=$this->reconciliation->run($run);if($publication===null||!hash_equals($scope,(string)$publication['scope_key']))throw new \RuntimeException('FACTORY_NUMBER_SOURCE_CACHE_INVALID');}
        $result=['sourceFingerprint'=>$r['source_fingerprint'],'matchingFingerprint'=>$r['matching_fingerprint'],'observedAt'=>$r['source_observed_at']===null?null:self::utc($r['source_observed_at'])];if(!$withSource)return$result;
        if($run!==null){$source=$this->reconciliation->loadInput($run)['source']??null;if(!is_array($source))throw new \RuntimeException('FACTORY_NUMBER_SOURCE_CACHE_INVALID');}else$source=$stored;
        if($r['source_observed_at']!==null)$source['observedAt']=self::utc($r['source_observed_at']);$result['source']=$source;return$result;
    }
    public function successfulAttempt(string$attempt):?array
    {
        $rows=$this->rows("SELECT scope_key,status,result_json,result_sha256 FROM `{$this->prefix}fm2_factory_daily_attempts` WHERE attempt_id=?",[$attempt]);if($rows===[])return null;$row=$rows[0];
        if(!hash_equals((string)$row['result_sha256'],hash('sha256',(string)$row['result_json'])))throw new \RuntimeException('FACTORY_NUMBER_ATTEMPT_INVALID');
        if(!in_array($row['status'],['published','replayed','unchanged'],true))return null;$result=json_decode($row['result_json'],true,64,JSON_THROW_ON_ERROR);
        return['scopeKey'=>$row['scope_key'],'status'=>$row['status'],'result'=>$result];
    }
    public function record(string$attempt,string$scope,string$kind,int$requested,?string$sourceFingerprint,?string$matchingFingerprint,string$status,?string$failure,?string$observed,string$now,array$result,?array$sourcePayload=null,?string$cacheRunId=null):void
    {
        if(!in_array($kind,['daily','rematch'],true)||!in_array($status,['published','replayed','unchanged','failed','conflict'],true)||$requested<0)throw new \InvalidArgumentException();$json=self::json($result);
        if($cacheRunId!==null){$publication=$this->reconciliation->run($cacheRunId);if($publication===null||!hash_equals($scope,(string)$publication['scope_key']))throw new \InvalidArgumentException('FACTORY_NUMBER_CACHE_RUN_INVALID');$sourceJson=self::json(['publicationRunId'=>$cacheRunId]);}
        else $sourceJson=$sourcePayload===null?null:self::json($sourcePayload);if($sourceJson!==null&&strlen($sourceJson)>1048576)throw new \LengthException('FACTORY_NUMBER_SOURCE_CACHE_TOO_LARGE');
        $this->db->begin_transaction();try{$this->execute("INSERT INTO `{$this->prefix}fm2_factory_daily_attempts`(attempt_id,scope_key,kind,requested_revision,source_fingerprint,matching_fingerprint,status,failure_code,observed_at_utc,recorded_at_utc,result_json,result_sha256)VALUES(?,?,?,?,?,?,?,?,?,?,?,?)",[$attempt,$scope,$kind,$requested,$sourceFingerprint,$matchingFingerprint,$status,$failure,$observed===null?null:self::sql($observed),self::sql($now),$json,hash('sha256',$json)]);
            $success=in_array($status,['published','replayed','unchanged'],true);$this->execute("INSERT INTO `{$this->prefix}fm2_factory_daily_state`(scope_key,source_fingerprint,matching_fingerprint,source_observed_at,last_attempt_at_utc,last_success_at_utc,last_status,failure_code,source_json,source_sha256)VALUES(?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE source_fingerprint=IF(VALUES(last_success_at_utc) IS NULL,source_fingerprint,COALESCE(VALUES(source_fingerprint),source_fingerprint)),matching_fingerprint=IF(VALUES(last_success_at_utc) IS NULL,matching_fingerprint,COALESCE(VALUES(matching_fingerprint),matching_fingerprint)),source_observed_at=IF(VALUES(last_success_at_utc) IS NULL,source_observed_at,COALESCE(VALUES(source_observed_at),source_observed_at)),last_attempt_at_utc=VALUES(last_attempt_at_utc),last_success_at_utc=COALESCE(VALUES(last_success_at_utc),last_success_at_utc),last_status=VALUES(last_status),failure_code=VALUES(failure_code),source_json=IF(VALUES(last_success_at_utc) IS NULL,source_json,COALESCE(VALUES(source_json),source_json)),source_sha256=IF(VALUES(last_success_at_utc) IS NULL,source_sha256,COALESCE(VALUES(source_sha256),source_sha256))",[$scope,$success?$sourceFingerprint:null,$success?$matchingFingerprint:null,$success&&$observed!==null?self::sql($observed):null,self::sql($now),$success?self::sql($now):null,$status,$failure,$success?$sourceJson:null,$success&&$sourceJson!==null?hash('sha256',$sourceJson):null]);$this->db->commit();}catch(\Throwable$e){$this->db->rollback();throw$e;}
    }
    public function acquire(string$scope):bool{self::hash($scope);return(int)($this->rows('SELECT GET_LOCK(?,0) acquired',['fm2-factory-daily-'.substr($scope,0,40)])[0]['acquired']??0)===1;}
    public function release(string$scope):void{try{$this->rows('SELECT RELEASE_LOCK(?) released',['fm2-factory-daily-'.substr($scope,0,40)]);}catch(\Throwable){/* A lost connection already releases its advisory locks. */}}
    public function rematchState(string$scope):?array{$r=$this->rows("SELECT requested_revision,completed_revision FROM `{$this->prefix}fm2_factory_match_rematch` WHERE scope_key=?",[$scope])[0]??null;return$r===null?null:['requestedRevision'=>(int)$r['requested_revision'],'completedRevision'=>(int)$r['completed_revision']];}
    public function pendingRematches(string$now,string$owner,int$leaseSeconds=120,int$limit=20):array
    {
        if($leaseSeconds<1||$leaseSeconds>900||$limit<1||$limit>100||preg_match('/^[A-Za-z0-9_.:-]{1,120}$/D',$owner)!==1)throw new \InvalidArgumentException();$until=(new \DateTimeImmutable($now))->modify('+'.$leaseSeconds.' seconds')->format('Y-m-d\TH:i:s.u\Z');$table="`{$this->prefix}fm2_factory_match_rematch`";
        $this->db->begin_transaction();try{$rows=$this->rows("SELECT scope_key,requested_revision FROM {$table} WHERE requested_revision>completed_revision AND(lease_until_utc IS NULL OR lease_until_utc<?) ORDER BY scope_key LIMIT {$limit} FOR UPDATE",[self::sql($now)]);foreach($rows as$r)$this->execute("UPDATE {$table} SET lease_owner=?,lease_until_utc=? WHERE scope_key=?",[$owner,self::sql($until),$r['scope_key']]);$this->db->commit();return array_map(static fn($r)=>['scopeKey'=>$r['scope_key'],'requestedRevision'=>(int)$r['requested_revision']],$rows);}catch(\Throwable$e){$this->db->rollback();throw$e;}
    }
    public function releaseRematch(string$scope,string$owner,int$revision,bool$complete):void
    {$table="`{$this->prefix}fm2_factory_match_rematch`";$sql=$complete?"UPDATE {$table} SET completed_revision=GREATEST(completed_revision,?),lease_owner=NULL,lease_until_utc=NULL WHERE scope_key=? AND lease_owner=?":"UPDATE {$table} SET lease_owner=NULL,lease_until_utc=NULL WHERE scope_key=? AND lease_owner=?";$this->execute($sql,$complete?[$revision,$scope,$owner]:[$scope,$owner]);}
    private function rows(string$sql,array$args):array{$s=$this->db->prepare($sql);$s->execute($args);return$s->get_result()->fetch_all(MYSQLI_ASSOC);}
    private function execute(string$sql,array$args):void{$s=$this->db->prepare($sql);$s->execute($args);}
    private static function hash(string$v):void{if(preg_match('/^[0-9a-f]{64}$/D',$v)!==1)throw new \InvalidArgumentException();}
    private static function json(mixed$v):string{return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
    private static function sql(string$v):string{return str_replace('T',' ',rtrim($v,'Z'));}
    private static function utc(string$v):string{return str_replace(' ','T',$v).'Z';}
}
