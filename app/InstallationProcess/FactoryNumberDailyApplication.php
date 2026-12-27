<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Runtime owner for one fresh daily catalog run or one coalesced local rematch. */
final class FactoryNumberDailyApplication
{
    private \Closure$source;
    private \Closure$prepare;
    private \Closure$clock;
    public function __construct(private MariaDbFactoryNumberDailyStore$store,callable$source,callable$prepare,callable$clock,private string$matchingRulesVersion=FactoryNumberMatchApplication::MATCHING_RULES_VERSION)
    {if(preg_match('/^[A-Za-z0-9_.-]{1,64}$/D',$matchingRulesVersion)!==1)throw new \InvalidArgumentException('INVALID_MATCHING_RULES_VERSION');$this->source=\Closure::fromCallable($source);$this->prepare=\Closure::fromCallable($prepare);$this->clock=\Closure::fromCallable($clock);}

    public function execute(array$payload):array
    {
        $scope=$payload['scopeKey']??null;$run=$payload['runId']??null;$attempt=$payload['attemptId']??$run;$kind=$payload['kind']??null;$requested=$payload['requestedRevision']??null;
        if(!is_string($scope)||preg_match('/^[0-9a-f]{64}$/D',$scope)!==1||!is_string($run)||!self::uuid($run)||!is_string($attempt)||!self::uuid($attempt)||!in_array($kind,['daily','rematch'],true)||!is_int($requested)||$requested<0)return['status'=>'invalid'];
        if(!$this->store->acquire($scope))return['status'=>'busy','scopeKey'=>$scope,'failureCode'=>'RUN_BUSY','runId'=>$run];
        try{return$this->executeOwned($payload,$scope,$run,$attempt,$kind,$requested);}finally{$this->store->release($scope);}
    }
    private function executeOwned(array$payload,string$scope,string$run,string$attempt,string$kind,int$requested):array
    {
        $prior=$this->store->successfulAttempt($attempt);if($prior!==null){if(!hash_equals($scope,(string)$prior['scopeKey']))return['status'=>'invalid'];return['status'=>'replayed','scopeKey'=>$scope,'runId'=>$run,'revision'=>(int)($prior['result']['revision']??0),'sourceStatus'=>'source_not_ready'];}
        $now=($this->clock)();$head=$this->store->reconciliation->head($scope);if($head===null||!is_string($head['run_id']??null))return$this->failure($attempt,$run,$scope,$kind,$requested,null,null,'SOURCE_INVALID',null,$now);
        if(hash_equals($run,(string)$head['run_id'])&&$this->store->reconciliation->run($run)!==null){try{$committed=$this->store->reconciliation->loadInput($run);$sourceFingerprint=hash('sha256',MariaDbFactoryNumberReconciliationStore::json($committed['source']));$matching=$this->matchingFingerprint($scope,$sourceFingerprint,$committed);$outcome=['status'=>'replayed','revision'=>(int)$head['revision'],'recoveredAfterPublication'=>true];$this->store->record($attempt,$scope,$kind,$requested,$sourceFingerprint,$matching,'replayed',null,$committed['source']['observedAt']??null,$now,$outcome,null,$run);return['status'=>'replayed','scopeKey'=>$scope,'sourceFingerprint'=>$sourceFingerprint,'matchingFingerprint'=>$matching,'runId'=>$run,'revision'=>(int)$head['revision'],'sourceStatus'=>(($committed['source']['qualified']??false)&&($committed['source']['complete']??false))?'ready':'source_not_ready'];}catch(\Throwable){return$this->failure($attempt,$run,$scope,$kind,$requested,null,null,'PERSISTENCE_UNAVAILABLE',null,$now);}}
        $expected=(int)$head['revision'];if($kind==='rematch'){$state=$this->store->rematchState($scope);if($state!==null&&$requested<=$state['completedRevision']){$outcome=['status'=>'unchanged','revision'=>$expected,'coalesced'=>true];$this->store->record($attempt,$scope,$kind,$requested,null,null,'unchanged',null,null,$now,$outcome);return['status'=>'unchanged','scopeKey'=>$scope,'runId'=>null,'revision'=>$expected,'sourceStatus'=>'source_not_ready'];}if($requested>$expected)return$this->failure($attempt,$run,$scope,$kind,$requested,null,null,'INPUT_CHANGED',null,$now,'conflict');}
        $sourceFingerprint=null;$catalog=null;
        try{$cached=$this->store->cached($scope,false);$input=$this->store->reconciliation->loadInput($head['run_id'],$kind!=='daily'&&$cached===null);}catch(\Throwable){return$this->failure($attempt,$run,$scope,$kind,$requested,null,null,'PERSISTENCE_UNAVAILABLE',null,$now);}
        if($kind==='daily'){
            try{$catalog=($this->source)();if(($catalog['status']??null)!=='complete')return$this->failure($attempt,$run,$scope,$kind,$requested,null,null,$this->sourceFailure($catalog['reason']??null),null,$now);
                $sourceFingerprint=$catalog['fingerprint'];if(!is_string($sourceFingerprint)||preg_match('/^[0-9a-f]{64}$/D',$sourceFingerprint)!==1)throw new \UnexpectedValueException('SOURCE_FINGERPRINT_INVALID');
            $input['source']=(new FactoryNumberCatalogSnapshot())->source($catalog,$input['source']??[]);unset($catalog['survey'],$catalog['orderLines']);
            }catch(\Throwable){return$this->failure($attempt,$run,$scope,$kind,$requested,$sourceFingerprint,null,'SOURCE_INVALID',null,$now);}
        }else{
            if($cached===null){$sourceFingerprint=hash('sha256',MariaDbFactoryNumberReconciliationStore::json($input['source']));}
            else{$fullCache=$this->store->cached($scope,true);if($fullCache===null)throw new \RuntimeException('FACTORY_NUMBER_SOURCE_CACHE_INVALID');$sourceFingerprint=$fullCache['sourceFingerprint'];$input['source']=$fullCache['source'];unset($fullCache);}
        }
        try{$input=($this->prepare)($input,$catalog);$input['corrections']=[];$matching=$this->matchingFingerprint($scope,$sourceFingerprint,$input);
            unset($catalog);
            if($kind==='daily'&&$cached!==null&&is_string($cached['matchingFingerprint']??null)&&hash_equals($cached['matchingFingerprint'],$matching)){
                $outcome=['status'=>'unchanged','revision'=>$expected];$this->store->record($attempt,$scope,$kind,$requested,$sourceFingerprint,$matching,'unchanged',null,$input['source']['observedAt']??null,$now,$outcome,null,(string)$head['run_id']);
                return['status'=>'unchanged','scopeKey'=>$scope,'sourceFingerprint'=>$sourceFingerprint,'matchingFingerprint'=>$matching,'runId'=>null,'revision'=>$expected,'sourceStatus'=>'source_not_ready'];
            }
            $outcome=ProductionFactoryNumberReconciliationFactory::publisher($this->store->db,$this->store->prefix,$this->clock)->publish($scope,$run,$expected,$input);
            $status=match($outcome['status']??null){'applied'=>'published','replayed'=>'replayed','conflict'=>'conflict',default=>'failed'};$failure=$status==='failed'?'PERSISTENCE_UNAVAILABLE':($status==='conflict'?'INPUT_CHANGED':null);
            $this->store->record($attempt,$scope,$kind,$requested,$sourceFingerprint,$matching,$status,$failure,$input['source']['observedAt']??null,$now,$outcome,null,in_array($status,['published','replayed'],true)?$run:null);
            return['status'=>$status,'scopeKey'=>$scope,'sourceFingerprint'=>$sourceFingerprint,'matchingFingerprint'=>$matching,'runId'=>$run,'revision'=>$outcome['revision']??$expected,'sourceStatus'=>($input['source']['qualified']??false)&&($input['source']['complete']??false)?'ready':'source_not_ready'];
        }catch(\Throwable){return$this->failure($attempt,$run,$scope,$kind,$requested,$sourceFingerprint,null,'PERSISTENCE_UNAVAILABLE',$input['source']['observedAt']??null,$now);}
    }
    public static function production(\mysqli$db,string$prefix,callable$source,callable$clock,?array$dictionaryEvidence=null,?callable$legacyHouseSource=null):self
    {
        $store=MariaDbFactoryNumberDailyStore::create($db,$prefix);$refresh=new FactoryNumberSnapshotRefresh($db,$prefix,$clock);
        $prepare=static function(array$input,?array$catalog)use($refresh,$dictionaryEvidence,$legacyHouseSource):array{$legacy=$catalog===null||$legacyHouseSource===null?[]:$legacyHouseSource();$input=$refresh->prepareCurrent($input,$catalog['orders']??null,$legacy);if($catalog!==null&&$dictionaryEvidence!==null)$input['dictionary']=(new FactoryNumberDictionaryBuilder())->build($dictionaryEvidence,$catalog['models']);return$input;};
        return new self($store,$source,$prepare,$clock);
    }
    private function matchingFingerprint(string$scope,string$source,array$input):string
    {
        $semantic=['projectionVersion'=>'existing-number-issues-v1','matchingRulesVersion'=>$this->matchingRulesVersion,'policyVersion'=>$input['policyVersion']??null,'scopeKey'=>$scope,'sourceFingerprint'=>$source,'sourceRows'=>$input['source']['rows'],'targets'=>$input['targets'],'dictionary'=>$input['dictionary'],'corrections'=>$this->store->reconciliation->currentEvents($scope)];return hash('sha256',MariaDbFactoryNumberReconciliationStore::json($semantic));
    }
    private function failure(string$attempt,string$run,string$scope,string$kind,int$requested,?string$source,?string$matching,string$code,?string$observed,string$now,string$status='failed'):array
    {
        try{$this->store->record($attempt,$scope,$kind,$requested,$source,$matching,$status,$code,$observed,$now,['status'=>$status,'failureCode'=>$code]);}catch(\Throwable){}
        return['status'=>$status,'scopeKey'=>$scope,'failureCode'=>$code,'runId'=>$run];
    }
    private function sourceFailure(mixed$v):string{return match($v){'SOURCE_INVALID','SOURCE_TRUNCATED','SOURCE_CHANGED'=>'SOURCE_INVALID',default=>'SOURCE_UNAVAILABLE'};}
    private static function uuid(string$v):bool{return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',$v)===1;}
}
