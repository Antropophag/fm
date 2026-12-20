<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class MariaDbFactoryNumberReconciliationStore
{
    public static function create(\mysqli $db, string $prefix):self{return new self($db,$prefix);}
    public function __construct(public readonly \mysqli $db, public readonly string $prefix)
    {
        if(strlen($prefix)>25||preg_match('/^[A-Za-z0-9_]*$/D',$prefix)!==1)throw new \InvalidArgumentException();
        FactoryNumberReconciliationSchemaMigration::assertCompatible($db,$prefix);
    }
    public function table(string $name):string{return '`'.$this->prefix.$name.'`';}
    public function rows(string $sql,array $args=[]):array{$s=$this->db->prepare($sql);$s->execute($args);return$s->get_result()->fetch_all(MYSQLI_ASSOC);}
    public function authorized(int $actor):bool
    {
        if($actor<1)return false;$p=$this->prefix;
        $sql="SELECT COUNT(DISTINCT BINARY rp.permission) n FROM `{$p}fm2_pilot_users`u JOIN `{$p}fm2_pilot_user_roles`ur ON ur.user_id=u.user_id JOIN `{$p}fm2_pilot_roles`r ON r.role_id=ur.role_id AND r.status=1 JOIN `{$p}fm2_pilot_role_permissions`rp ON rp.role_id=r.role_id WHERE u.user_id=? AND u.status=1 AND BINARY u.activation_state='active' AND BINARY rp.permission IN('erp.factory_number.reconcile','objects.read')";
        return(int)($this->rows($sql,[$actor])[0]['n']??0)===2;
    }
    public function head(string$scope,bool$lock=false):?array
    {$r=$this->rows('SELECT * FROM '.$this->table('fm2_factory_match_heads').' WHERE scope_key=?'.($lock?' FOR UPDATE':''),[$scope]);return$r[0]??null;}
    public function run(string$run):?array
    {$r=$this->rows('SELECT * FROM '.$this->table('fm2_factory_match_runs').' WHERE run_id=?',[$run]);return$r[0]??null;}
    public function loadInput(string$run,bool$withSource=true):array
    {
        $publication=$this->run($run);if($publication===null)throw new \RuntimeException('FACTORY_NUMBER_PUBLICATION_NOT_FOUND');$manifest=json_decode((string)$publication['manifest_json'],true,64,JSON_THROW_ON_ERROR);$collections=['source'=>[],'targets'=>[],'houses'=>[],'dictionary'=>[]];
        foreach(['source','targets','houses','dictionary']as$kind){if(!$withSource&&$kind==='source')continue;$statement=$this->db->prepare('SELECT payload_json FROM '.$this->table('fm2_factory_match_chunks').' WHERE run_id=? AND kind=? ORDER BY ordinal');$statement->bind_param('ss',$run,$kind);$statement->execute();$statement->bind_result($payload);while($statement->fetch()){$page=json_decode($payload,true,512,JSON_THROW_ON_ERROR);foreach($page as$entry)$collections[$kind][]=$entry;}$statement->close();}
        $input=$manifest['envelope'];$input['source']['rows']=$collections['source'];$input['targets']['objects']=$collections['targets'];$input['targets']['houses']=$collections['houses'];$input['dictionary']=$collections['dictionary'][0]??[];$input['corrections']=[];return$input;
    }
    public function loadCorrectionInput(string$run):array
    {
        $publication=$this->run($run);if($publication===null)throw new \RuntimeException('FACTORY_NUMBER_PUBLICATION_NOT_FOUND');$manifest=json_decode((string)$publication['manifest_json'],true,64,JSON_THROW_ON_ERROR);$input=$manifest['envelope'];$input['source']['rows']=[];$input['targets']['houses']=[];
        $statement=$this->db->prepare('SELECT kind,payload_json FROM '.$this->table('fm2_factory_match_chunks')." WHERE run_id=? AND kind IN('source','houses') ORDER BY kind,ordinal");$statement->bind_param('s',$run);$statement->execute();$statement->bind_result($kind,$payload);
        try{while($statement->fetch()){$page=json_decode($payload,true,512,JSON_THROW_ON_ERROR);foreach($page as$entry){if($kind==='source')$input['source']['rows'][]=['surveyId'=>$entry['surveyId']??null,'rawAddress'=>$entry['rawAddress']??null];else$input['targets']['houses'][]=$entry;}}}finally{$statement->close();}
        return$input;
    }
    public function histories(string$scope):array
    {
        $out=[];foreach($this->rows('SELECT * FROM '.$this->table('fm2_factory_address_events').' WHERE scope_key=? ORDER BY subject_key,revision',[$scope])as$r){$e=json_decode($r['event_json'],true,64,JSON_THROW_ON_ERROR);$e['eventId']=$r['event_id'];$e['revision']=(int)$r['revision'];$e['kind']=$r['kind'];$out[$r['subject_key']][]=$e;}return$out;
    }
    public function currentEvents(string$scope):array
    {
        $sql='SELECT e.* FROM '.$this->table('fm2_factory_address_current').'c JOIN '.$this->table('fm2_factory_address_events').'e ON e.scope_key=c.scope_key AND e.subject_key=c.subject_key AND e.revision=c.revision AND e.event_id=c.event_id WHERE c.scope_key=?';
        $out=[];foreach($this->rows($sql,[$scope])as$r){$e=json_decode($r['event_json'],true,64,JSON_THROW_ON_ERROR);$e['_kind']=$r['kind'];$e['_revision']=(int)$r['revision'];$e['_eventId']=$r['event_id'];$out[$r['subject_key']]=$e;}return$out;
    }
    public function receipt(int$actor,string$request):?array{$r=$this->rows('SELECT * FROM '.$this->table('fm2_factory_match_receipts').' WHERE actor_user_id=? AND request_id=?',[$actor,$request]);return$r[0]??null;}
    public function applyCorrection(int$actor,string$scope,string$request,string$requestFingerprint,string$subject,int$expectedSubjectRevision,int$expectedScopeRevision,string$kind,array$event,string$now):array
    {
        $this->db->begin_transaction();try{
            $receipt=$this->rows('SELECT * FROM '.$this->table('fm2_factory_match_receipts').' WHERE actor_user_id=? AND request_id=? FOR UPDATE',[$actor,$request]);
            if($receipt!==[]){$this->db->rollback();if(hash_equals($receipt[0]['fingerprint'],$requestFingerprint)){$o=json_decode($receipt[0]['outcome_json'],true,32,JSON_THROW_ON_ERROR);$o['status']='replayed';return$o;}return['status'=>'conflict','reasonCode'=>'request_id_conflict'];}
            $head=$this->head($scope,true);if(!$head||(int)$head['revision']!==$expectedScopeRevision){$this->db->rollback();return['status'=>'conflict','reasonCode'=>'input_changed'];}
            $current=$this->rows('SELECT revision FROM '.$this->table('fm2_factory_address_current').' WHERE scope_key=? AND subject_key=? FOR UPDATE',[$scope,$subject]);$actual=$current===[]?0:(int)$current[0]['revision'];
            if($actual!==$expectedSubjectRevision){$this->db->rollback();return['status'=>'conflict','reasonCode'=>'revision_changed'];}
            $revision=$actual+1;$scopeRevision=(int)$head['revision']+1;$eventId=self::uuid();$event['eventId']=$eventId;$event['revision']=$revision;$eventJson=self::json($event);
            $s=$this->db->prepare('INSERT INTO '.$this->table('fm2_factory_address_events').'(event_id,scope_key,subject_key,revision,actor_user_id,kind,raw_address_sha256,recorded_at_utc,event_json,event_sha256)VALUES(?,?,?,?,?,?,?,?,?,?)');$s->execute([$eventId,$scope,$subject,$revision,$actor,$kind,$event['sourceAddressSha256']??str_repeat('0',64),self::sqlTime($now),$eventJson,hash('sha256',$eventJson)]);
            $s=$this->db->prepare('INSERT INTO '.$this->table('fm2_factory_address_current').'(scope_key,subject_key,revision,event_id)VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE revision=VALUES(revision),event_id=VALUES(event_id)');$s->execute([$scope,$subject,$revision,$eventId]);
            $attempt=self::json(['status'=>'pending_rematch','at'=>$now,'eventId'=>$eventId]);$s=$this->db->prepare('UPDATE '.$this->table('fm2_factory_match_heads').' SET revision=?,attempt_json=?,attempt_sha256=? WHERE scope_key=?');$s->execute([$scopeRevision,$attempt,hash('sha256',$attempt),$scope]);
            $s=$this->db->prepare('INSERT INTO '.$this->table('fm2_factory_match_rematch').'(scope_key,requested_revision,completed_revision,lease_owner,lease_until_utc)VALUES(?,?,0,NULL,NULL) ON DUPLICATE KEY UPDATE requested_revision=VALUES(requested_revision)');$s->execute([$scope,$scopeRevision]);
            $outcome=['status'=>'applied','eventId'=>$eventId,'revision'=>$revision,'scopeRevision'=>$scopeRevision];$json=self::json($outcome);$s=$this->db->prepare('INSERT INTO '.$this->table('fm2_factory_match_receipts').'(actor_user_id,request_id,scope_key,fingerprint,outcome_json,outcome_sha256,recorded_at_utc)VALUES(?,?,?,?,?,?,?)');$s->execute([$actor,$request,$scope,$requestFingerprint,$json,hash('sha256',$json),self::sqlTime($now)]);
            $this->db->commit();return$outcome;
        }catch(\Throwable$e){$this->db->rollback();return['status'=>'failed','reasonCode'=>'persistence_unavailable'];}
    }
    public function evidence(string$scope,array$input):array
    {
        $events=$this->currentEvents($scope);$out=[];$rows=$input['source']['rows']??[];
        foreach($events as$e){if($e['_kind']==='revoke')continue;if(($e['mode']??'')==='private'){foreach($rows as$r)if(($r['surveyId']??null)===($e['surveyId']??null))$out[$r['surveyId']]=$this->evidenceEntry($e);}
            elseif(($e['mode']??'')==='alias'){$members=[];foreach($rows as$r)if(($r['rawAddress']??null)===($e['rawAddress']??null))$members[]=(string)$r['surveyId'];sort($members,SORT_STRING);$approved=$e['affectedSurveyIds']??[];sort($approved,SORT_STRING);if($members===$approved)foreach($rows as$r)if(in_array((string)$r['surveyId'],$members,true))$out[$r['surveyId']]=$this->evidenceEntry($e);}}
        foreach($events as$e)if($e['_kind']!=='revoke'&&($e['mode']??'')==='private')foreach($rows as$r)if(($r['surveyId']??null)===($e['surveyId']??null))$out[$r['surveyId']]=$this->evidenceEntry($e);
        return$out;
    }
    private function evidenceEntry(array$e):array{return['eventId'=>$e['_eventId'],'revision'=>$e['_revision'],'sourceAddressSha256'=>$e['sourceAddressSha256'],'catalogRevision'=>$e['catalogRevision'],'houseId'=>$e['houseId'],'entrance'=>$e['entrance'],'entranceKind'=>$e['entranceKind'],'method'=>($e['mode']==='alias'?'confirmed_alias':'manual_address'),'actorId'=>$e['actorId'],'reason'=>$e['reason'],'recordedAt'=>$e['recordedAt']];}
    public function persistPublication(string$scope,string$run,int$expected,string$inputHash,array$input,array$preview,string$now):array
    {
        $this->db->begin_transaction();try{$head=$this->head($scope,true);$revision=$head?(int)$head['revision']:0;if($revision!==$expected){$this->db->rollback();return['status'=>'conflict'];}$new=$revision+1;$epoch=$head['epoch']??self::uuid();
            $envelope=$input;unset($envelope['source']['rows'],$envelope['targets']['objects'],$envelope['targets']['houses']);$envelope['dictionary']=[];$envelope['corrections']=[];$manifest=['version'=>1,'envelope'=>$envelope,'inputSha256'=>$inputHash,'previewSourceStatus'=>$preview['sourceStatus']];$mj=self::json($manifest);
            $s=$this->db->prepare('INSERT INTO '.$this->table('fm2_factory_match_runs').'(run_id,scope_key,input_sha256,observed_at_utc,created_at_utc,manifest_json,manifest_sha256)VALUES(?,?,?,?,?,?,?)');$s->execute([$run,$scope,$inputHash,self::sqlTime($input['source']['observedAt']),self::sqlTime($now),$mj,hash('sha256',$mj)]);
            foreach(['source'=>$input['source']['rows'],'targets'=>$input['targets']['objects'],'houses'=>$input['targets']['houses'],'dictionary'=>[$input['dictionary']],'results'=>$preview['objects']]as$kind=>$items)$this->pages($run,$kind,$items);
            (MariaDbFactoryNumberProjection::create($this))->publish($scope,$run,$input,$preview,$now);
            $attempt=self::json(['status'=>'published','runId'=>$run,'revision'=>$new,'at'=>$now]);
            $s=$this->db->prepare('INSERT INTO '.$this->table('fm2_factory_match_heads').'(scope_key,revision,run_id,epoch,attempt_json,attempt_sha256)VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE revision=VALUES(revision),run_id=VALUES(run_id),attempt_json=VALUES(attempt_json),attempt_sha256=VALUES(attempt_sha256)');$s->execute([$scope,$new,$run,$epoch,$attempt,hash('sha256',$attempt)]);
            $s=$this->db->prepare('INSERT INTO '.$this->table('fm2_factory_match_rematch').'(scope_key,requested_revision,completed_revision,lease_owner,lease_until_utc)VALUES(?,?,?,NULL,NULL) ON DUPLICATE KEY UPDATE requested_revision=VALUES(requested_revision),completed_revision=VALUES(completed_revision),lease_owner=NULL,lease_until_utc=NULL');$s->execute([$scope,$expected,$expected]);$this->db->commit();return['status'=>'applied','revision'=>$new];
        }catch(\Throwable$e){$this->db->rollback();return['status'=>'failed'];}}
    private function pages(string$run,string$kind,array$items):void{foreach(array_chunk($items,128)as$i=>$page){$json=self::json($page);if(strlen($json)>4194304)throw new\LengthException();$s=$this->db->prepare('INSERT INTO '.$this->table('fm2_factory_match_chunks').'(run_id,kind,ordinal,item_count,payload_json,payload_sha256)VALUES(?,?,?,?,?,?)');$s->execute([$run,$kind,$i,count($page),$json,hash('sha256',$json)]);}}
    public static function json(mixed$v):string{return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
    public static function uuid():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-8'.substr($h,17,3).'-'.substr($h,20,12);}
    public static function sqlTime(string$v):string{return str_replace('T',' ',rtrim($v,'Z'));}
    public function scopes():array
    {
        $rows=$this->rows('SELECT scope_key,revision,run_id FROM '.$this->table('fm2_factory_match_heads').' ORDER BY BINARY scope_key');$scopes=[];
        foreach($rows as$r){$m=$this->rows('SELECT metadata_json FROM '.$this->table('fm2_factory_projection_meta').' WHERE run_id=?',[$r['run_id']]);$meta=$m===[]?[]:json_decode($m[0]['metadata_json'],true);$scopes[]=['scopeKey'=>$r['scope_key'],'label'=>$meta['label']??'ФКР Москвы','revision'=>(int)$r['revision']];}return['status'=>'ok','scopes'=>$scopes];
    }
    public function editableObjectIds(int$actor,array$ids):array{if($ids===[])return[];$ids=array_values(array_unique(array_map('intval',$ids)));$marks=implode(',',array_fill(0,count($ids),'?'));$sql="SELECT DISTINCT c.legacy_installation_object_id object_id FROM `{$this->prefix}fm2_installation_cases`c JOIN `{$this->prefix}fm2_pilot_users`u ON u.user_id=? AND u.status=1 AND BINARY u.activation_state='active' JOIN `{$this->prefix}fm2_pilot_user_roles`ur ON ur.user_id=u.user_id JOIN `{$this->prefix}fm2_pilot_roles`r ON r.role_id=ur.role_id AND r.status=1 JOIN `{$this->prefix}fm2_pilot_role_permissions`rp ON rp.role_id=r.role_id WHERE c.legacy_installation_object_id IN($marks) AND BINARY r.code IN('fkr_operator','manager') AND BINARY rp.permission='objects.details.edit'";$out=[];foreach($this->rows($sql,array_merge([$actor],$ids))as$r)$out[(string)$r['object_id']]=true;return$out;}
}
