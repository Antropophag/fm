<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class FactoryNumberAddressCorrectionApplication
{
    public function __construct(private MariaDbFactoryNumberReconciliationStore$store,private FactoryNumberMatchApplication$matcher,private mixed$clock){}
    public function scopes(int$actor):array
    {
        if(!$this->store->authorized($actor))return['status'=>'rejected'];$rows=$this->store->rows('SELECT scope_key,revision,run_id FROM '.$this->store->table('fm2_factory_match_heads').' ORDER BY BINARY scope_key');$scopes=[];
        foreach($rows as$r){$m=$this->store->rows('SELECT metadata_json FROM '.$this->store->table('fm2_factory_projection_meta').' WHERE run_id=?',[$r['run_id']]);$meta=$m===[]?[]:json_decode($m[0]['metadata_json'],true);$scopes[]=['scopeKey'=>$r['scope_key'],'label'=>$meta['label']??'ФКР Москвы','revision'=>(int)$r['revision']];}return['status'=>'ok','scopes'=>$scopes];
    }
    public function read(int$actor,string$scope,array$filters):array
    {
        if(!$this->store->authorized($actor))return['status'=>'rejected'];
        $result=(new MariaDbFactoryNumberProjection($this->store))->read($scope,$filters);
        if(($result['status']??'')==='ok'&&($filters['view']??'objects')==='objects'){
            $editable=$this->editableObjectIds($actor,array_column($result['rows'],'objectId'));
            foreach($result['rows']as&$row)$row['canEditFm']=isset($editable[(string)$row['objectId']]);unset($row);
        }
        return$result;
    }
    public function houses(int$actor,string$scope,string$q):array
    {if(!$this->store->authorized($actor))return['status'=>'rejected'];return(new MariaDbFactoryNumberProjection($this->store))->houses($scope,$q);}
    public function preview(int$actor,string$scope,array$command):array
    {if(!$this->store->authorized($actor))return['status'=>'rejected'];$c=$this->context($scope);if($c===null)return['status'=>'not_found'];return$this->prepare($actor,$scope,$command,$c);}
    public function execute(int$actor,string$scope,string$requestId,array$command,string$fingerprint):array
    {
        if(!$this->store->authorized($actor))return['status'=>'rejected'];if(!$this->uuid($requestId)||preg_match('/^[0-9a-f]{64}$/D',$fingerprint)!==1)return['status'=>'invalid'];
        $requestFingerprint=hash('sha256',MariaDbFactoryNumberReconciliationStore::json([$actor,$scope,$requestId,$command,$fingerprint]));
        if($receipt=$this->store->receipt($actor,$requestId)){if(!hash_equals($receipt['fingerprint'],$requestFingerprint))return['status'=>'conflict','reasonCode'=>'request_id_conflict'];$out=json_decode($receipt['outcome_json'],true,32,JSON_THROW_ON_ERROR);$out['status']='replayed';return$out;}
        $c=$this->context($scope);if($c===null)return['status'=>'not_found'];$p=$this->prepare($actor,$scope,$command,$c);if(($p['status']??null)!=='ready')return$p;
        if(!hash_equals($p['fingerprint'],$fingerprint))return['status'=>'conflict','reasonCode'=>(($p['revision']??-1)!==($command['expectedRevision']??-2)?'revision_changed':'input_changed')];
        $event=$p['_event'];unset($p['_event']);return$this->store->applyCorrection($actor,$scope,$requestId,$requestFingerprint,$p['subjectKey'],$command['expectedRevision'],(int)$c['head']['revision'],$command['action'],$event,($this->clock)());
    }
    private function prepare(int$actor,string$scope,array$command,array$c):array
    {
        $keys=['action','surveyId','eventId','expectedRevision','houseId','entrance','entranceKind','reason'];$actual=array_keys($command);sort($actual);$sorted=$keys;sort($sorted);if($actual!==$sorted)return['status'=>'invalid'];
        if(!in_array($command['action'],['correct','alias','revoke'],true)||!is_int($command['expectedRevision'])||$command['expectedRevision']<0||!is_string($command['reason'])||trim($command['reason'])===''||mb_strlen($command['reason'])>2000)return['status'=>'invalid'];
        $events=$this->store->currentEvents($scope);$row=null;$affected=[];$subject='';$mode='';$current=null;
        if($command['action']==='revoke'){
            if($command['surveyId']!==null||$command['houseId']!==null||$command['entrance']!==null||$command['entranceKind']!==null||!is_string($command['eventId']))return['status'=>'invalid'];foreach($events as$key=>$e)if($e['_eventId']===$command['eventId']){$subject=$key;$current=$e;break;}if($current===null)return['status'=>'invalid'];$affected=$current['affectedRows']??[];$mode=$current['mode'];
        }else{
            if(!is_string($command['surveyId'])||$command['surveyId']===''||$command['eventId']!==null||!is_string($command['houseId'])||!is_string($command['entrance'])||$command['entrance']===''||mb_strlen($command['entrance'])>80||!in_array($command['entranceKind'],['entrance','lift'],true))return['status'=>'invalid'];
            $row=$this->find($c['input']['source']['rows'],'surveyId',$command['surveyId']);$house=$this->find($c['input']['targets']['houses'],'id',$command['houseId']);if($row===null||$house===null)return['status'=>'invalid'];
            if($command['action']==='correct'){$mode='private';$affected=[$row];$subject=hash('sha256','private-v1|'.$scope.'|'.$command['surveyId']);}else{$mode='alias';$affected=array_values(array_filter($c['input']['source']['rows'],fn($r)=>($r['rawAddress']??null)===$row['rawAddress']));$subject=hash('sha256','alias-v1|'.$scope.'|'.$row['rawAddress']);}
            $current=$events[$subject]??null;
        }
        $revision=(int)($current['_revision']??0);if($revision!==$command['expectedRevision'])return['status'=>'conflict','reasonCode'=>'revision_changed','revision'=>$revision];
        usort($affected,fn($a,$b)=>(string)$a['surveyId']<=>(string)$b['surveyId']);$affectedRows=array_map(fn($r)=>['surveyId'=>$r['surveyId'],'rawAddress'=>$r['rawAddress'],'sourceAddressSha256'=>hash('sha256',(string)$r['rawAddress'])],$affected);
        $event=$command['action']==='revoke'?array_merge($current,['revokedEventId'=>$current['_eventId']]):['mode'=>$mode,'surveyId'=>$mode==='private'?$command['surveyId']:null,'rawAddress'=>$row['rawAddress'],'affectedSurveyIds'=>array_column($affectedRows,'surveyId'),'affectedRows'=>$affectedRows,'sourceAddressSha256'=>hash('sha256',(string)$row['rawAddress']),'catalogRevision'=>$c['input']['targets']['catalogRevision'],'houseId'=>$command['houseId'],'entrance'=>$command['entrance'],'entranceKind'=>$command['entranceKind']];
        foreach(['_kind','_revision','_eventId']as$k)unset($event[$k]);$event['actorId']=$actor;$event['reason']=$command['reason'];$event['recordedAt']=($this->clock)();$event['action']=$command['action'];
        $binding=[$actor,$scope,$c['head']['revision'],$c['head']['epoch'],$c['head']['run_id'],$subject,$revision,$command,$affectedRows,$c['input']['targets']['catalogRevision']];$fingerprint=hash('sha256',MariaDbFactoryNumberReconciliationStore::json($binding));
        return['status'=>'ready','fingerprint'=>$fingerprint,'subjectKey'=>$subject,'revision'=>$revision,'scopeRevision'=>(int)$c['head']['revision'],'affectedRows'=>$affectedRows,'before'=>$current,'after'=>$event,'_event'=>$event];
    }
    private function context(string$scope):?array{$head=$this->store->head($scope);if(!$head||!is_string($head['run_id']))return null;$input=$this->store->loadInput($head['run_id']);$input['corrections']=$this->store->evidence($scope,$input);$input['now']=($this->clock)();return['head'=>$head,'input'=>$input,'preview'=>$this->matcher->preview($input)];}
    private function sourceRows(string$scope,array$c):array{$hist=$this->store->histories($scope);$current=$this->store->currentEvents($scope);$rawMap=[];foreach($c['input']['source']['rows']as$raw)$rawMap[(string)$raw['surveyId']]=$raw;$historyMap=[];$currentMap=[];foreach($hist as$list)foreach($list as$e)foreach(array_unique(array_merge(isset($e['surveyId'])&&$e['surveyId']!==null?[$e['surveyId']]:[],$e['affectedSurveyIds']??[]))as$id)$historyMap[(string)$id][]=$e;foreach($current as$e)foreach(array_unique(array_merge(isset($e['surveyId'])&&$e['surveyId']!==null?[$e['surveyId']]:[],$e['affectedSurveyIds']??[]))as$id)$currentMap[(string)$id]=$e;$out=[];foreach($c['preview']['sourceRows']as$r){$id=(string)$r['surveyId'];$r=array_merge($rawMap[$id]??[],$r);$r['correction']=$currentMap[$id]??null;$r['history']=$historyMap[$id]??[];$out[]=$r;}return$out;}
    private function editableObjectIds(int$actor,array$ids):array{if($ids===[])return[];$ids=array_values(array_unique(array_map('intval',$ids)));$marks=implode(',',array_fill(0,count($ids),'?'));$sql="SELECT DISTINCT c.legacy_installation_object_id object_id FROM `{$this->store->prefix}fm2_installation_cases`c JOIN `{$this->store->prefix}fm2_pilot_users`u ON u.user_id=? AND u.status=1 AND BINARY u.activation_state='active' JOIN `{$this->store->prefix}fm2_pilot_user_roles`ur ON ur.user_id=u.user_id JOIN `{$this->store->prefix}fm2_pilot_roles`r ON r.role_id=ur.role_id AND r.status=1 JOIN `{$this->store->prefix}fm2_pilot_role_permissions`rp ON rp.role_id=r.role_id WHERE c.legacy_installation_object_id IN($marks) AND BINARY r.code IN('fkr_operator','manager') AND BINARY rp.permission='objects.details.edit'";$out=[];foreach($this->store->rows($sql,array_merge([$actor],$ids))as$r)$out[(string)$r['object_id']]=true;return$out;}
    private function find(array$rows,string$key,mixed$value):?array{foreach($rows as$r)if(($r[$key]??null)===$value)return$r;return null;}
    private function uuid(string$v):bool{return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',$v)===1;}
}
