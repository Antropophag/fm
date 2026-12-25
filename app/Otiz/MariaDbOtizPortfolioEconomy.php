<?php declare(strict_types=1);
namespace FMonitor2\Otiz;
if(!class_exists(\yii\db\Connection::class,false))require_once dirname(__DIR__,2).'/vendor/yiisoft/yii2/Yii.php';
use FMonitor2\InstallationProcess\MariaDbYiiObjectQueueProjection;
use yii\db\Connection;

class MariaDbOtizPortfolioEconomy
{
 public function __construct(private Connection$db,private string$prefix,private string$legacyPrefix){}
 public function read(int$actor,array$q):array
 {
  if(!(int)$this->db->createCommand("SELECT COUNT(*) FROM `{$this->prefix}fm2_pilot_user_roles` ur JOIN `{$this->prefix}fm2_pilot_role_permissions` rp ON rp.role_id=ur.role_id WHERE ur.user_id=:u AND BINARY rp.permission='otiz.manage'",[':u'=>$actor])->queryScalar())throw new \DomainException('REGISTER_FORBIDDEN');
  $year=(string)($q['year']??'all');$needle=mb_strtolower(trim((string)($q['q']??'')),'UTF-8');$page=max(1,(int)($q['page']??1));$size=min(100,max(1,(int)($q['pageSize']??25)));$params=[];$conditions=[];
  if($year!=='all'){$conditions[]=$year==='Без года'?'plan_finish_date IS NULL':'YEAR(plan_finish_date)=:year';if($year!=='Без года')$params[':year']=(int)$year;}
  $cte=$this->effectiveCte();
  if($needle!==''){$candidateRows=$this->db->createCommand("{$cte} SELECT object_id,address,entrance,regnumber FROM effective ORDER BY object_id")->queryAll();$ids=\FMonitor2\AddressRegister\Search::ids(array_map(static fn(array$r):array=>['id'=>(int)$r['object_id'],'address'=>(string)$r['address'],'entrance'=>(string)$r['entrance'],'extra'=>[(string)$r['regnumber']]],$candidateRows),$needle);$conditions[]='object_id IN('.($ids===[]?'0':implode(',',array_map('intval',$ids))).')';}
  $where=$conditions?' WHERE '.implode(' AND ',$conditions):'';
  // Membership does not depend on effective edits once the search has resolved IDs.
  // Only sort the page window; the summary needs IDs, not sorted display fields.
  $direction=($q['sort']??'')==='regnumber_desc'?'DESC':'ASC';
  $allIds=array_map('intval',$this->db->createCommand("SELECT object_id FROM (SELECT id object_id,plan_finish_date FROM `{$this->legacyPrefix}fm_maintable`) catalogue{$where}",$params)->queryColumn());
  $total=count($allIds);
  if($page>max(1,(int)ceil($total/$size)))throw new \DomainException('REGISTER_PAGE_NOT_FOUND');
  $offset=($page-1)*$size;
  $pageIds=array_map('intval',$this->db->createCommand("{$cte} SELECT object_id FROM effective{$where} ORDER BY regnumber {$direction},object_id {$direction} LIMIT {$size} OFFSET {$offset}",$params)->queryColumn());
  $rows=$this->hydrate($pageIds);$payables=$this->payables($pageIds);$reserves=$this->reserves($allIds);$caseByObject=[];if($pageIds!==[]){$in=implode(',',$pageIds);foreach($this->db->createCommand("SELECT id,legacy_installation_object_id FROM `{$this->prefix}fm2_installation_cases` WHERE legacy_installation_object_id IN({$in})")->queryAll()as$case)$caseByObject[(int)$case['legacy_installation_object_id']]=(int)$case['id'];}$installerCounts=(new MariaDbYiiObjectQueueProjection($this->db,$this->prefix))->installerCounts(array_values($caseByObject));$out=[];
  foreach($rows as$r){$id=(int)$r['object_id'];$details=$this->overlay($this->decode((string)($r['payload_json']??'')),$this->decode((string)($r['values_json']??'')));$fund=$this->fund($details);$objectPayables=$payables[$id]??[];$payable=array_sum(array_column($objectPayables,'remainingCents'));$approved=array_sum(array_column($objectPayables,'approvedContributionCents'));$paid=array_sum(array_column($objectPayables,'paidContributionCents'));$reserve=$reserves[$id]??['savedReservedCents'=>0,'reservedCents'=>0];$legacy=(int)$r['legacy_cents'];$caseId=$caseByObject[$id]??null;$out[]=['objectId'=>$id,'regnumber'=>(string)$r['regnumber'],'address'=>(string)$r['address'],'year'=>$r['plan_finish_date']?substr((string)$r['plan_finish_date'],0,4):'Без года','installerCount'=>$caseId===null?0:($installerCounts[$caseId]??0),'fundCents'=>$fund,'approvedCents'=>$approved,'paidCents'=>$paid,'payableCents'=>$payable,'savedReservedCents'=>$reserve['savedReservedCents'],'reservedCents'=>$reserve['reservedCents'],'payableCalculations'=>array_values(array_filter($objectPayables,static fn($x)=>$x['remainingCents']>0)),'unlinkedLegacyCents'=>$legacy,'diagnostic'=>$legacy>0&&$payable===0?'Не найдено основание задолженности':null];}
  $years=$this->db->createCommand("SELECT DISTINCT COALESCE(CAST(YEAR(plan_finish_date) AS CHAR),'Без года') FROM `{$this->legacyPrefix}fm_maintable` ORDER BY 1")->queryColumn();return['rows'=>$out,'total'=>$total,'page'=>$page,'pageSize'=>$size,'facets'=>['years'=>$years],'summary'=>$this->summary($allIds,$reserves),'globalPayableCents'=>$this->globalPayable()];
 }
 public function payableForObject(int$actor,int$objectId):array{return$this->payables([$objectId])[$objectId]??[];}
 public function fingerprint(int$actor):string{$ids=array_map('intval',$this->db->createCommand($this->effectiveCte().' SELECT object_id FROM effective ORDER BY object_id')->queryColumn());return hash('sha256',json_encode($this->summary($ids),JSON_THROW_ON_ERROR));}
 // Current edits have PRIMARY KEY(object_id); only the separate event log has history.
 private function effectiveCte():string{return"WITH effective AS (SELECT m.id object_id,COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(e.values_json,'$.regnumber')),'null'),m.regnumber) regnumber,COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(e.values_json,'$.address')),'null'),m.ordadr_address) address,COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(e.values_json,'$.entrance')),'null'),m.entrance) entrance,m.plan_finish_date,e.values_json FROM `{$this->legacyPrefix}fm_maintable` m LEFT JOIN `{$this->prefix}fm2_object_detail_edits` e ON e.object_id=m.id)";}
 private function hydrate(array$ids):array{if($ids===[])return[];$in=implode(',',array_map('intval',$ids));return$this->db->createCommand($this->effectiveCte()." SELECT e.*,d.payload_json,COALESCE(u.amount_cents,0) legacy_cents FROM effective e LEFT JOIN `{$this->prefix}fm2_pilot_object_details` d ON d.object_id=e.object_id LEFT JOIN (SELECT object_id,SUM(amount_cents) amount_cents FROM `{$this->prefix}fm2_otiz_unlinked_legacy_totals` GROUP BY object_id)u ON u.object_id=e.object_id WHERE e.object_id IN({$in}) ORDER BY FIELD(e.object_id,{$in})")->queryAll();}
 private function payables(array$ids):array{if($ids===[])return[];$in=implode(',',array_map('intval',$ids));$rows=$this->db->createCommand("SELECT o.object_id,c.id calculation_id,c.report_date,SUM(o.amount_cents) object_amount,COALESCE(SUM((SELECT SUM(a.amount_cents) FROM `{$this->prefix}fm2_otiz_payment_allocations` a JOIN `{$this->prefix}fm2_otiz_payment_facts` p ON p.id=a.payment_id WHERE a.obligation_id=o.id AND NOT EXISTS(SELECT 1 FROM `{$this->prefix}fm2_otiz_payment_reversals` r WHERE r.payment_id=p.id))),0) paid,(SELECT SUM(x.amount_cents) FROM `{$this->prefix}fm2_otiz_recipient_obligations` x WHERE x.calculation_id=c.id) calculation_total,(SELECT COALESCE(SUM(a.amount_cents),0) FROM `{$this->prefix}fm2_otiz_payment_allocations` a JOIN `{$this->prefix}fm2_otiz_recipient_obligations` x ON x.id=a.obligation_id JOIN `{$this->prefix}fm2_otiz_payment_facts` p ON p.id=a.payment_id WHERE x.calculation_id=c.id AND NOT EXISTS(SELECT 1 FROM `{$this->prefix}fm2_otiz_payment_reversals` r WHERE r.payment_id=p.id)) calculation_paid,(SELECT COUNT(DISTINCT x.object_id) FROM `{$this->prefix}fm2_otiz_recipient_obligations` x WHERE x.calculation_id=c.id) object_count FROM `{$this->prefix}fm2_otiz_calculation_revisions` c JOIN `{$this->prefix}fm2_otiz_recipient_obligations` o ON o.calculation_id=c.id WHERE c.status='accepted' AND o.object_id IN({$in}) GROUP BY o.object_id,c.id,c.report_date ORDER BY c.id")->queryAll();$out=[];foreach($rows as$r){$remaining=max(0,(int)$r['object_amount']-(int)$r['paid']);$calculationRemaining=max(0,(int)$r['calculation_total']-(int)$r['calculation_paid']);$out[(int)$r['object_id']][]=['calculationId'=>(int)$r['calculation_id'],'remainingCents'=>$remaining,'objectContributionCents'=>$remaining,'approvedContributionCents'=>(int)$r['object_amount'],'paidContributionCents'=>(int)$r['paid'],'calculationRemainingCents'=>$calculationRemaining,'calculationObjectCount'=>(int)$r['object_count'],'reportDate'=>$r['report_date']];}foreach($out as&$items)usort($items,static fn($a,$b)=>(int)($b['remainingCents']>0)<=>(int)($a['remainingCents']>0));return$out;}
 private function reserves(array$ids):array
 {
  if($ids===[])return[];
  $wanted=array_fill_keys($ids,true);
  // Both maps are additive. Ordering by id makes MariaDB scan deleted draft blobs
  // in primary-key order instead of reading accepted rows via status_report.
  $rows=$this->db->createCommand("SELECT id,
      release_json reserve_release_json,recipients_json,
      JSON_EXTRACT(register_json,'$.totalCents') total_cents_json
    FROM `{$this->prefix}fm2_otiz_calculation_revisions`
    WHERE status='accepted'")->queryAll();
  $consumed=[];$sources=[];
  foreach($rows as$row){
   $release=json_decode((string)($row['reserve_release_json']??'null'),true);
   if(is_array($release)){
    if(!isset($wanted[(int)($release['objectId']??0)]))continue;
    $key=(int)$release['sourceCalculationId'].'|'.(int)$release['objectId'].'|'.(string)$release['sourceEmployeeId'];
    $consumed[$key]=($consumed[$key]??0)+(int)(json_decode((string)($row['total_cents_json']??'null'),true)??0);
    continue;
   }
   $recipients=json_decode((string)($row['recipients_json']??'null'),true);
   foreach(is_array($recipients)?$recipients:[]as$recipient){
    $object=(int)($recipient['objectId']??0);$saved=(int)($recipient['reservedCents']??0);
    if($saved<=0||!isset($wanted[$object]))continue;
    $key=(int)$row['id'].'|'.$object.'|'.(string)$recipient['employeeId'];
    $sources[]=['objectId'=>$object,'saved'=>$saved,'key'=>$key];
   }
  }
  $out=[];foreach($sources as$source){$object=$source['objectId'];$out[$object]??=['savedReservedCents'=>0,'reservedCents'=>0];$out[$object]['savedReservedCents']+=$source['saved'];$out[$object]['reservedCents']+=max(0,$source['saved']-($consumed[$source['key']]??0));}
  return$out;
 }
 /** Reuse the exact catalogue membership, including holes, across all three sums.
  * Both callers pass integer IDs. Bound the number of OR terms for sparse searches. */
 private function membership(array $ids): \Closure
 {
    if (count($ids) >= 100) {
        sort($ids, SORT_NUMERIC);
        $runs = [];
        $first = $last = $ids[0];
        foreach ($ids as $id) {
            if ($id === $last) continue;
            if ($id !== $last + 1) {
                $runs[] = "BETWEEN $first AND $last";
                if (count($runs) >= 32) break;
                $first = $id;
            }
            $last = $id;
        }
        if (count($runs) < 32) {
            $runs[] = "BETWEEN $first AND $last";
            return static fn(string $column): string => $column.' '.implode(" OR $column ", $runs);
        }
    }
    $list = implode(',', $ids);
    return static fn(string $column): string => "$column IN ($list)";
 }
 private function summary(array$ids,?array$reserves=null):array{if($ids===[])return['fundCents'=>0,'fundIncomplete'=>false,'approvedCents'=>0,'paidCents'=>0,'payableCents'=>0,'savedReservedCents'=>0,'reservedCents'=>0];$membership=$this->membership($ids);$obligations=$membership('o.object_id');[$fund,$incomplete]=$this->fundSummary($membership('d.object_id'),count($ids),$reserves!==null);$approved=(int)$this->db->createCommand("SELECT COALESCE(SUM(o.amount_cents),0) FROM `{$this->prefix}fm2_otiz_recipient_obligations` o JOIN `{$this->prefix}fm2_otiz_calculation_revisions` c ON c.id=o.calculation_id WHERE c.status='accepted' AND ($obligations)")->queryScalar();$paid=(int)$this->db->createCommand("SELECT COALESCE(SUM(a.amount_cents),0) FROM `{$this->prefix}fm2_otiz_payment_allocations` a JOIN `{$this->prefix}fm2_otiz_recipient_obligations` o ON o.id=a.obligation_id JOIN `{$this->prefix}fm2_otiz_payment_facts` p ON p.id=a.payment_id WHERE ($obligations) AND NOT EXISTS(SELECT 1 FROM `{$this->prefix}fm2_otiz_payment_reversals` r WHERE r.payment_id=p.id)")->queryScalar();$reserves??=$this->reserves($ids);return['fundCents'=>$fund,'fundIncomplete'=>$incomplete,'approvedCents'=>$approved,'paidCents'=>$paid,'payableCents'=>max(0,$approved-$paid),'savedReservedCents'=>array_sum(array_column($reserves,'savedReservedCents')),'reservedCents'=>array_sum(array_column($reserves,'reservedCents'))];}
 private function globalPayable():int{$approved=(int)$this->db->createCommand("SELECT COALESCE(SUM(o.amount_cents),0) FROM `{$this->prefix}fm2_otiz_recipient_obligations` o JOIN `{$this->prefix}fm2_otiz_calculation_revisions` c ON c.id=o.calculation_id WHERE c.status='accepted'")->queryScalar();$paid=(int)$this->db->createCommand("SELECT COALESCE(SUM(p.amount_cents),0) FROM `{$this->prefix}fm2_otiz_payment_facts` p WHERE NOT EXISTS(SELECT 1 FROM `{$this->prefix}fm2_otiz_payment_reversals` r WHERE r.payment_id=p.id)")->queryScalar();return max(0,$approved-$paid);}
 private function fundSummary(string $cards,int $expected,bool $display):array
 {
    // Fingerprints retain the original card read. Lists need just four inputs;
    // live edits are applied after reading the snapshot in either path.
    $select=$display?'f.inputs_json':'d.payload_json';
    $join=$display?" JOIN `{$this->prefix}fm2_otiz_fund_inputs` f ON f.object_id=d.object_id":'';
    $rows=$this->db->createCommand("SELECT $select AS details,e.values_json
        FROM `{$this->prefix}fm2_pilot_object_details` d $join
        LEFT JOIN `{$this->prefix}fm2_object_detail_edits` e ON e.object_id=d.object_id
        WHERE ($cards)")->queryAll();
    $fund=0;$incomplete=count($rows)!==$expected;$known=[];
    foreach($rows as $row){
        $raw=(string)$row['details'];
        if($display && $row['values_json']===null && array_key_exists($raw,$known)){
            $value=$known[$raw];
        }else{
            $details=$this->decode($raw);
            if($display){
                $details=['fields'=>[
                    'stops'=>['raw'=>$details['stops']??null], 'weight'=>['raw'=>$details['weight']??null],
                    'lift_type'=>['display'=>$details['lift_type']??null], 'pitmaterial'=>['display'=>$details['pitmaterial']??null],
                ]];
            }
            $value=$this->fund($this->overlay($details,$this->decode((string)$row['values_json'])));
            if($display && $row['values_json']===null)$known[$raw]=$value;
        }
        if($value===null)$incomplete=true;else $fund+=$value;
    }
    return [$fund,$incomplete];
 }
 private function overlay(array$d,array$values):array{foreach(['floors','stops','weight','lift_type','pitmaterial']as$key)if(array_key_exists($key,$values)){$value=$values[$key];$display=$value;if(in_array($key,['lift_type','pitmaterial'],true)&&$value!==null){try{$display=\FMonitor2\InstallationProcess\ObjectDetailsReferenceCatalogue::display($key,(string)$value);}catch(\InvalidArgumentException){$display=$value;}}$d['fields'][$key]=['raw'=>$value,'display'=>$display];}return$d;}
 private function fund(array$details):?int{$fields=$details['fields']??[];$stops=filter_var($fields['stops']['raw']??null,FILTER_VALIDATE_INT);$capacity=filter_var($fields['weight']['raw']??null,FILTER_VALIDATE_INT);$typeText=mb_strtolower((string)($fields['lift_type']['display']??''),'UTF-8');$material=(string)($fields['pitmaterial']['display']??'');if($stops===false||$capacity===false)return null;$type=str_contains($typeText,'груз')||$typeText==='cargo'?'cargo':(str_contains($typeText,'пассаж')||$typeText==='passenger'?'passenger':null);if($type===null&&trim($typeText)!=='')return null;$norms=new NativePremiumNorms();$premium=$norms->premiumCents($type,(int)$stops,(int)$capacity);$shaft=$norms->shaftBasisPoints($material);return$premium===null||$shaft===null?null:intdiv($premium*$shaft,10000);}
 private function decode(string$json):array{if($json===''||!json_validate($json))return[];return json_decode($json,true,flags:JSON_THROW_ON_ERROR);}
}
