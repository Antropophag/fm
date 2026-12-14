<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

use FMonitor2\Jobs\MariaDbOutbox;

/** Records problem transitions and appends at most one durable email intent per call. */
final class FactoryNumberReconciliationNotificationApplication
{
    private const VOLATILE = ['runId'=>true,'observedAt'=>true,'observedAtUtc'=>true,'generatedAt'=>true,'generatedAtUtc'=>true,'createdAt'=>true,'createdAtUtc'=>true];
    public function __construct(private \mysqli $db,private string $prefix,private MariaDbOutbox $outbox,private ?\Closure $clock=null)
    { if(preg_match('/^[A-Za-z0-9_]{0,25}$/D',$prefix)!==1)throw new \InvalidArgumentException('INVALID_TABLE_PREFIX'); }

    /** mode=complete receives the full current object problem set; mode=failure changes only source failure state. */
    public function publish(string $scopeKey,string $mode,array $problems,?array $sourceFailure,string $recipientEmail):array
    {
        if((int)$this->db->query('SELECT @@in_transaction')->fetch_column()!==1)throw new \LogicException('NOTIFICATION_TRANSACTION_REQUIRED');
        if(preg_match('/^[0-9a-f]{64}$/D',$scopeKey)!==1||!in_array($mode,['complete','failure'],true))throw new \InvalidArgumentException('INVALID_NOTIFICATION_COMMAND');
        if(filter_var($recipientEmail,FILTER_VALIDATE_EMAIL)===false||strlen($recipientEmail)>254)throw new \InvalidArgumentException('INVALID_OWNER_EMAIL');
        if(($mode==='failure')!==($sourceFailure!==null)||($mode==='failure'&&$problems!==[]))throw new \InvalidArgumentException('INVALID_NOTIFICATION_COMMAND');
        $now=$this->now();$current=[];
        if($mode==='complete')foreach($problems as $problem)$current[]=$this->problem('object',$problem);
        else $current[]=$this->problem('source',$sourceFailure);
        usort($current,static fn(array$a,array$b):int=>$a['key']<=>$b['key']);
        for($i=1;$i<count($current);$i++)if($current[$i-1]['key']===$current[$i]['key'])throw new \InvalidArgumentException('DUPLICATE_PROBLEM_KEY');
        $table='`'.$this->prefix.FactoryNumberNotificationSchemaMigration::TABLE.'`';
        $rows=$this->db->query("SELECT * FROM {$table} WHERE scope_key='".$this->db->real_escape_string($scopeKey)."' FOR UPDATE")->fetch_all(MYSQLI_ASSOC);
        $prior=[];foreach($rows as$row)$prior[$row['problem_key']]=$row;
        $transitions=[];$seen=[];
        foreach($current as$item){$seen[$item['key']]=true;$old=$prior[$item['key']]??null;
            $changed=$old===null||(int)$old['active']!==1||!hash_equals($old['problem_fingerprint'],$item['fingerprint']);
            $generation=$old===null?1:((int)$old['generation']+($changed?1:0));
            if($old===null)$this->execute("INSERT INTO {$table}(scope_key,problem_key,category,problem_fingerprint,generation,active,first_seen_at_utc,last_seen_at_utc,resolved_at_utc)VALUES(?,?,?,?,?,1,?,?,NULL)",[$scopeKey,$item['key'],$item['category'],$item['fingerprint'],$generation,$now,$now]);
            else $this->execute("UPDATE {$table} SET category=?,problem_fingerprint=?,generation=?,active=1,last_seen_at_utc=?,resolved_at_utc=NULL WHERE scope_key=? AND problem_key=?",[$item['category'],$item['fingerprint'],$generation,$now,$scopeKey,$item['key']]);
            if($changed)$transitions[]=$item+['generation'=>$generation];
        }
        foreach($prior as$key=>$old){if((int)$old['active']!==1||isset($seen[$key]))continue;
            if($mode==='failure'&&$old['category']==='object')continue;
            $this->execute("UPDATE {$table} SET active=0,resolved_at_utc=? WHERE scope_key=? AND problem_key=?",[$now,$scopeKey,$key]);
        }
        if($transitions===[])return['status'=>'unchanged','intentId'=>null,'notified'=>0];
        $message=FactoryNumberReconciliationNotificationRenderer::render($transitions);
        $identity=hash('sha256',json_encode([$scopeKey,array_map(static fn(array$p):array=>[$p['key'],$p['fingerprint'],$p['generation']],$transitions)],JSON_THROW_ON_ERROR));
        $intent=$this->outbox->append(['eventId'=>'factory-problems/v1/'.$identity,'channel'=>'email','template'=>'factory-reconciliation-problems','version'=>1,'data'=>['recipientEmail'=>$recipientEmail]+$message]);
        if($intent['status']==='conflict')throw new \RuntimeException('NOTIFICATION_OUTBOX_CONFLICT');
        return['status'=>$intent['status'],'intentId'=>$intent['intentId'],'notified'=>count($transitions)];
    }

    private function problem(string $category,mixed $value):array
    {
        if(!is_array($value))throw new \InvalidArgumentException('INVALID_PROBLEM');$stable=$this->canonical($value);
        $kind=$stable['kind']??null;$subject=$stable['subjectKey']??($stable['objectId']??($stable['sourceKey']??null));
        if(!is_string($kind)||preg_match('/^[a-z][a-z0-9_.-]{0,63}$/D',$kind)!==1||(!is_string($subject)&&!is_int($subject)))throw new \InvalidArgumentException('INVALID_PROBLEM');
        $key=hash('sha256',json_encode([$category,$kind,(string)$subject],JSON_THROW_ON_ERROR));
        return['key'=>$key,'category'=>$category,'fingerprint'=>hash('sha256',json_encode($stable,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),'data'=>$stable];
    }
    private function canonical(mixed $value):mixed
    {
        if(is_array($value)){$list=array_is_list($value);$out=[];foreach($value as$key=>$item){if(!$list&&isset(self::VOLATILE[(string)$key]))throw new \InvalidArgumentException('VOLATILE_PROBLEM_FIELD');$out[$key]=$this->canonical($item);}if(!$list)ksort($out,SORT_STRING);return$out;}
        if(is_string($value)||is_int($value)||is_float($value)||is_bool($value)||$value===null)return$value;
        throw new \InvalidArgumentException('INVALID_PROBLEM_VALUE');
    }
    private function execute(string$sql,array$values):void{$statement=$this->db->prepare($sql);$types='';foreach($values as$v)$types.=is_int($v)?'i':'s';$statement->bind_param($types,...$values);$statement->execute();}
    private function now():string{$value=$this->clock===null?gmdate('Y-m-d H:i:s.000000'):($this->clock)();if(!is_string($value)||preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}\.\d{6}Z?$/D',$value)!==1)throw new \RuntimeException('INVALID_CLOCK');return str_replace(['T','Z'],[' ',''],$value);}
}
