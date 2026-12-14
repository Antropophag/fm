<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class FactoryNumberCandidatePublicationApplication
{
    public function __construct(private MariaDbFactoryNumberReconciliationStore $store,private FactoryNumberMatchApplication $matcher,private mixed $clock,private mixed$syntaxLoader=null,private mixed$syntaxWriter=null){}
    public function publish(string$scopeKey,string$runId,int$expectedScopeRevision,array$input):array
    {
        $input['matchingRulesVersion']=FactoryNumberMatchApplication::MATCHING_RULES_VERSION;
        if(!$this->validId($runId)||preg_match('/^[0-9a-f]{64}$/D',$scopeKey)!==1||$expectedScopeRevision<0||!$this->bounded($input))return['status'=>'invalid'];
        $semantic=$input;unset($semantic['now']);$semantic['corrections']=[];$hash=hash('sha256',MariaDbFactoryNumberReconciliationStore::json([$scopeKey,$expectedScopeRevision,$semantic]));
        if($prior=$this->store->run($runId))return hash_equals((string)$prior['input_sha256'],$hash)&&$prior['scope_key']===$scopeKey?['status'=>'replayed']:['status'=>'conflict'];
        $head=$this->store->head($scopeKey);if(($head?(int)$head['revision']:0)!==$expectedScopeRevision)return['status'=>'conflict'];
        $input['now']=($this->clock)();$input['corrections']=$this->store->evidence($scopeKey,$input);$matcher=$this->matcher;
        if(is_callable($this->syntaxLoader)){$raw=array_values(array_map(static fn(array$r):string=>(string)($r['rawAddress']??''),$input['source']['rows']));$matcher=new FactoryNumberMatchApplication(($this->syntaxLoader)($raw,FactoryNumberMatchApplication::SYNTAX_RULES_VERSION),FactoryNumberMatchApplication::SYNTAX_RULES_VERSION);}
        $preview=$matcher->preview($input);$result=$this->store->persistPublication($scopeKey,$runId,$expectedScopeRevision,$hash,$input,$preview,$input['now']);
        if(($result['status']??null)==='applied'&&is_callable($this->syntaxWriter)&&$matcher->newSyntaxCache()!==[])try{($this->syntaxWriter)($matcher->newSyntaxCache(),$matcher->syntaxRulesVersion());}catch(\Throwable){}
        return$result;
    }
    private function validId(string$v):bool{return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',$v)===1;}
    private function bounded(array$input):bool
    {
        if(($input['corrections']??null)!==[])return false;
        foreach(['source','targets','dictionary']as$k)if(!is_array($input[$k]??null))return false;
        foreach([[$input['source'],'rows',100000],[$input['targets'],'objects',100000],[$input['targets'],'houses',20000]]as[$owner,$key,$max])if(!is_array($owner[$key]??null)||!array_is_list($owner[$key])||count($owner[$key])>$max)return false;
        foreach(['capacity','speed','stops']as$k)if(!is_array($input['dictionary'][$k]??null))return false;
        foreach([$input['source']['rows'],$input['targets']['objects'],$input['targets']['houses']]as$list)foreach($list as$item)if(!is_array($item)||strlen(MariaDbFactoryNumberReconciliationStore::json([$item]))>4194304)return false;
        return true;
    }
}
