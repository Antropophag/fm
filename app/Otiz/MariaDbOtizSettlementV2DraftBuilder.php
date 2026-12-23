<?php declare(strict_types=1);
namespace FMonitor2\Otiz;
if(!class_exists(\yii\db\Connection::class,false))require_once dirname(__DIR__,2).'/vendor/yiisoft/yii2/Yii.php';
use yii\db\Connection;
class MariaDbOtizSettlementV2DraftBuilder
{
 private \Closure$clock;
 private array$frontiers=[];
 private array$identities=[];
 private ?MariaDbOtizDraftRows$rows=null;
 private array$extraTabs=[];
 private ?int$replacementId=null;
 public function __construct(private Connection$db,private string$prefix,private string$legacyPrefix,?\Closure$clock=null){$this->clock=$clock??static fn():string=>(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Moscow')))->format(\DateTimeImmutable::ATOM);}
 public function build(int$actor,string$date):array{return$this->capture(fn():array=>$this->buildCaptured($actor,$date));}
 public function buildReplacement(int$actor,string$date,int$id):array{return$this->capture(fn():array=>$this->buildReplacementCaptured($actor,$date,$id));}
 public function assertCurrent(array$input,string$code,bool$checkWorkforce):void
 {
  $canonicalObjects=[];
  foreach($input['objects']??[]as$o){$selected=array_filter($o['entitlements']??[],static fn($r)=>preg_match('/^case-\d+-item-\d+$/D',(string)($r['sourceId']??''))===1||str_starts_with((string)($r['sourceId']??''),'completion-'));if($selected)$canonicalObjects[(int)$o['objectId']]=true;}
  if(!$canonicalObjects)return;
  $this->capture(function()use($input,$code,$checkWorkforce,$canonicalObjects):void{$this->assertCurrentCaptured($input,$code,$checkWorkforce,$canonicalObjects);});
 }
 private function capture(\Closure$read):mixed
 {
  $original=$this->db;$clock=$this->clock;
  return MariaDbOtizReadCapture::run($original,function(Connection$connection)use($read,$original,$clock):mixed{
   $this->db=$connection;$this->frontiers=[];$this->identities=[];$this->extraTabs=[];$this->replacementId=null;
   try{$at=$clock();$this->clock=static fn():string=>$at;return$read();}
   finally{$this->db=$original;$this->clock=$clock;$this->rows=null;$this->frontiers=[];$this->identities=[];$this->extraTabs=[];$this->replacementId=null;}
  });
 }
 private function buildCaptured(int$actor,string$date):array{$this->authorize($actor);$facts=$this->facts($date);$canonical=[];$allRights=[];foreach($facts as$f){$o=$this->canonical($f,$date);$canonical[]=$o;array_push($allRights,...$o['entitlements']);}$this->frontiers=$this->rows->frontiers($allRights);$objects=[];foreach($facts as$index=>$f){$o=$canonical[$index];$rights=[];$weights=[];$acceptedBp=0;$acceptedGross=0;$newBp=0;foreach($o['entitlements']as$r){$prior=$this->frontier($r['rightKey']);if($prior>0){$acceptedBp+=(int)($r['basisBp']??0);$acceptedGross+=$prior;continue;}$r['baselineClaimedCents']=0;$r['grossCents']=$r['cumulativeGrossCents'];$rights[]=$r;$newBp+=(int)($r['basisBp']??0);$this->merge($weights,$r['recipientWeights']);}$o['acceptedBp']=$acceptedBp;$o['recognizedBeforeGrossCents']=$acceptedGross;$o['newBp']=$newBp;$o['entitlements']=$this->strip($rights);$o['recipients']=$this->recipients($weights,$date);$gross=array_sum(array_column($o['entitlements'],'grossCents'));if($this->legacy((int)$o['objectId'],(int)$f['caseId'])){$o['issues'][]=['code'=>'AGGREGATE_RIGHT_DECOMPOSITION_UNKNOWN','message'=>'Прежнее агрегированное право нельзя доказуемо разложить по работам','owner'=>'ОТиЗ'];$o['calculationState']='blocked';}elseif($gross>0&&!$o['recipients'])$o['calculationState']='blocked';$objects[]=$o;}return['reportDate'=>$date,'sourceMode'=>'canonical','recipientPolicyVersion'=>'reserved-shares-v1','objects'=>$objects];}
 private function buildReplacementCaptured(int$actor,string$date,int$id):array{$this->authorize($actor);$saved=$this->db->createCommand("SELECT input_json FROM `{$this->prefix}fm2_otiz_calculation_revisions` WHERE id=:id AND status='accepted'",[':id'=>$id])->queryOne();if($saved===false)throw new \DomainException('CALCULATION_IMMUTABLE');$old=json_decode($saved['input_json'],true,flags:JSON_THROW_ON_ERROR);$this->replacementId=$id;$available=[];$allRights=[];foreach($this->facts($date,array_column($old['objects']??[],'objectId'))as$f){$o=$this->canonical($f,$date);$available[(int)$f['id']]=[$f,$o];array_push($allRights,...$o['entitlements']);}$this->frontiers=$this->rows->frontiers($allRights);$objects=[];foreach($old['objects']??[]as$oldObject){$oid=(int)$oldObject['objectId'];if(!isset($available[$oid]))throw new \DomainException('INCOMPLETE_REPLACEMENT');[$f,$o]=$available[$oid];if($this->legacy($oid,(int)$f['caseId']))throw new \DomainException('AGGREGATE_RIGHT_DECOMPOSITION_UNKNOWN');$canonical=[];foreach($o['entitlements']as$r)$canonical[$r['rightKey']]=$r;$rights=[];$weights=[];$claims=$this->rows->claims[$oid]??[];foreach($claims as$c){$key=implode('|',[$oid,$c['source_kind'],$c['source_id'],$c['entitlement_kind']]);$r=$canonical[$key]??null;if(!$r)throw new \DomainException('INCOMPLETE_REPLACEMENT');$r['baselineClaimedCents']=$this->frontier($key);$r['grossCents']=$r['cumulativeGrossCents'];$rights[]=$r;$this->merge($weights,$r['recipientWeights']);unset($canonical[$key]);}$acceptedGross=0;foreach($canonical as$r){$prior=$this->frontier($r['rightKey']);if($prior>0){$acceptedGross+=$prior;continue;}$r['baselineClaimedCents']=0;$r['grossCents']=$r['cumulativeGrossCents'];$rights[]=$r;$this->merge($weights,$r['recipientWeights']);}$o['entitlements']=$this->strip($rights);$o['recipients']=$this->recipients($weights,$date);$o['calculationState']=$o['recipients']?'ready':'blocked';$o['recognizedBeforeGrossCents']=$acceptedGross;$objects[]=$o;}return['reportDate'=>$date,'sourceMode'=>'canonical-replacement','recipientPolicyVersion'=>'reserved-shares-v1','objects'=>$objects];}
 private function canonical(array$f,string$date):array{$oid=(int)$f['id'];$case=(int)$f['caseId'];$fund=intdiv((int)$f['premium']*(int)$f['shaft']+5000,10000);$e=$f['sourceEvidence'];$calc=is_array($f['deadlineOperands']??null)?PremiumCalculationV2::deadline($f['deadlineOperands']):null;$rights=[];$bp=0;$cents=0;$works=$e['progress']['works']??[];usort($works,static fn($a,$b)=>(int)$a['itemId']<=>(int)$b['itemId']);foreach($works as$w){$bp+=(int)$w['shareBp'];$next=intdiv($fund*$bp+5000,10000);$gross=$next-$cents;$cents=$next;$id=(string)$w['sourceId'];$rights[]=['rightKey'=>implode('|',[$oid,'checklist',$id,'progress']),'sourceKind'=>'checklist','sourceId'=>$id,'sourceRevision'=>(string)$w['sourceRevision'],'kind'=>'progress','basisBp'=>(int)$w['shareBp'],'recognitionDate'=>(string)$w['recognitionDate'],'cumulativeGrossCents'=>$gross,'grossCents'=>$gross,'recipientWeights'=>$this->proportional($this->equal((array)$w['installerTabIds'],(int)$w['shareBp']),$gross)];}$documentaryBasis=[];foreach($works as$work){$tabs=array_values(array_unique(array_map('strval',$work['installerTabIds']??[])));sort($tabs,SORT_STRING);$documentaryBasis[]=['sourceId'=>(string)$work['sourceId'],'sourceRevision'=>(string)$work['sourceRevision'],'shareBp'=>(int)$work['shareBp'],'installerTabIds'=>$tabs,'recipientWeights'=>$this->equal($tabs,(int)$work['shareBp'])];}$docWeights=[];foreach($e['progress']['contributions']??[]as$tab=>$weight)if((int)$weight>0)$docWeights[(string)$tab]=(int)$weight;ksort($docWeights);$documents=['pto_act'=>$this->document($case,'pto_act',$date),'declaration'=>$this->document($case,'declaration',$date)];if($documents['pto_act']!==null&&$documents['declaration']!==null)foreach(['pto_act'=>['pto',1000],'declaration'=>['declaration',500]]as$type=>[$kind,$share]){$doc=$documents[$type];$gross=intdiv($fund*$share+5000,10000);$id='completion-'.$doc['root_id'];$rights[]=['rightKey'=>implode('|',[$oid,$type,$id,$kind]),'sourceKind'=>$type,'sourceId'=>$id,'sourceRevision'=>hash('sha256',json_encode(['document'=>$doc,'attributionBasis'=>$documentaryBasis],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),'kind'=>$kind,'basisBp'=>$share,'attributionBasis'=>$documentaryBasis,'recognitionDate'=>$doc['fact_date'],'cumulativeGrossCents'=>$gross,'grossCents'=>$gross,'recipientWeights'=>$this->proportional($docWeights,$gross)];}$meta=$this->meta($case,$oid);$docs=(bool)array_filter($rights,static fn($r)=>$r['kind']!=='progress');$kss=$docs?$this->documentaryKss($oid,$calc['kssBp']??null):($calc['kssBp']??null);return['objectId'=>$oid,'caseId'=>$case,'regnumber'=>(string)$f['reg'],'address'=>(string)$f['address'],'fundCents'=>$fund,'plannedPremiumCents'=>(int)$f['premium'],'shaftBp'=>(int)$f['shaft'],'kssBp'=>$kss,'deadlineBp'=>$kss,'daysLate'=>$calc['daysLate']??null,'paidBeforeCents'=>$this->paidBefore($oid),'responsibleName'=>$meta['responsibleName'],'objectStatus'=>$meta['objectStatus'],'change'=>$meta['change'],'changeDate'=>$meta['changeDate'],'confirmedBp'=>(int)$f['progress'],'acceptedBp'=>0,'calculationState'=>$f['issues']?'blocked':'ready','entitlements'=>$rights,'recipients'=>[],'sourceEvidence'=>$e,'issues'=>$f['issues']];}
 private function equal(array$tabs,int$gross):array{$tabs=array_values(array_unique(array_map('strval',$tabs)));sort($tabs,SORT_STRING);$out=[];$n=count($tabs);if(!$n)return[];$each=intdiv($gross,$n);$rem=$gross%$n;foreach($tabs as$i=>$tab)$out[$tab]=$each+($i<$rem?1:0);return$out;}
 private function proportional(array$weights,int$gross):array{if(!$weights)return[];$sum=array_sum($weights);$out=[];$remainders=[];$used=0;foreach($weights as$tab=>$weight){$product=$gross*$weight;$out[$tab]=intdiv($product,$sum);$remainders[$tab]=$product%$sum;$used+=$out[$tab];}uksort($remainders,static function($a,$b)use($remainders):int{$cmp=$remainders[$b]<=>$remainders[$a];return$cmp!==0?$cmp:strcmp((string)$a,(string)$b);});foreach(array_keys($remainders)as$tab){if($used++ >= $gross)break;$out[$tab]++;}ksort($out,SORT_STRING);return$out;}
 private function merge(array&$to,array$from):void{foreach($from as$tab=>$weight)$to[(string)$tab]=($to[(string)$tab]??0)+(int)$weight;}
 // Current dismissal vetoes automatic payment, never the historical contribution.
 private function currentDismissal(string $tab): ?array
 {
  $row=$this->rows->catalog[$tab][0]??null;
  if (($row['employment_status']??null)!=='dismissed') return null;
  return ['catalogUpdatedAt'=>$row['workforce_source_updated_at'],
          'dismissalEffectiveAt'=>$row['dismissal_effective_at'],
          'dismissalTimeQuality'=>$row['dismissal_time_quality']];
 }
 private function recipients(array$weights,string$date):array{ksort($weights,SORT_STRING);$out=[];foreach($weights as$tab=>$weight){if($weight<=0)continue;$tab=(string)$tab;$i=$this->identity($tab,$date);$dismissal=$this->currentDismissal($tab);if($dismissal!==null)$i['evidence']['currentDismissal']=$dismissal;$out[]=['employeeId'=>$tab,'tabNumber'=>$tab,'name'=>$i['name'],'weight'=>$weight,'employment'=>$i['employment'],'employmentSource'=>$i['source'],'employmentAsOf'=>$i['asOf'],'employmentEvidence'=>$i['evidence'],'position'=>$i['position'],'attributionBasis'=>'Доказанная атрибуция конкретных работ'];}return$out;}
 private function identity(string$tab,?string$date=null):array{
  $key=$tab.'|'.($date??'current');if(isset($this->identities[$key]))return$this->identities[$key];
  $catalog=$this->rows->catalog[$tab][0]??false;
  if($date!==null){
   $zone=new \DateTimeZone('Europe/Moscow');$cutoff=new \DateTimeImmutable($date.' 23:59:59.999999',$zone);$candidates=[];
   foreach($this->rows->observations[$tab]??[]as$observation){
    $observed=$this->workforceInstant((string)$observation['observed_at'],$zone);$effective=$this->workforceDate($observation['dismissal_effective_at']??null,$zone);
    if($effective!==null&&($observation['dismissal_time_quality']??'')==='effective_from_source'&&$effective<=$cutoff)$candidates[]=$this->workforceCandidate($observation,$effective,'dismissed','observation_effective_date');
    if($observed!==null&&$observed<=$cutoff)$candidates[]=$this->workforceCandidate($observation,$observed,(string)$observation['employment_status'],'observation');
   }
   if($catalog!==false){$updated=$this->workforceInstant((string)$catalog['workforce_source_updated_at'],$zone);$effective=$this->workforceDate($catalog['dismissal_effective_at']??null,$zone);if($effective!==null&&($catalog['dismissal_time_quality']??'')==='effective_from_source'&&$effective<=$cutoff)$candidates[]=$this->workforceCandidate($catalog,$effective,'dismissed','catalog_effective_date');if($updated!==null&&$updated<=$cutoff)$candidates[]=$this->workforceCandidate($catalog,$updated,(string)$catalog['employment_status'],'catalog');}
   usort($candidates,static fn(array$a,array$b):int=>$b['instant']<=>$a['instant']);if($candidates!==[]){$winner=$candidates[0];$reconciliation=(string)($winner['row']['reconciliation_state']??'');$employment=$reconciliation==='missing_from_delivery'?'unknown':$winner['employment'];$row=$winner['row'];return$this->identities[$key]=['name'=>(string)($row['full_name']??$row['fio']??$tab),'position'=>(string)($row['position']??''),'employment'=>$employment,'source'=>(string)($row['authority_system']??$row['workforce_source']??'workforce').' via '.(string)($row['delivery_system']??'catalog'),'asOf'=>$winner['asOf'],'evidence'=>['kind'=>$winner['kind'],'observedAt'=>$row['observed_at']??null,'catalogUpdatedAt'=>$row['workforce_source_updated_at']??null,'dismissalEffectiveAt'=>$row['dismissal_effective_at']??null,'dismissalTimeQuality'=>$row['dismissal_time_quality']??null,'reconciliationState'=>$reconciliation,'sourceModifiedAt'=>$row['source_modified_at']??null]];}
   $name=$catalog===false?$tab:(string)$catalog['fio'];$position=$catalog===false?'':(string)$catalog['position'];return$this->identities[$key]=['name'=>$name,'position'=>$position,'employment'=>'unknown','source'=>'workforce_history','asOf'=>null,'evidence'=>['observedAt'=>null,'reason'=>'NO_WORKFORCE_EVIDENCE_ON_OR_BEFORE_REPORT_DATE']];
  }
  if($catalog!==false)return$this->identities[$key]=['name'=>(string)$catalog['fio'],'position'=>(string)$catalog['position'],'employment'=>(string)$catalog['employment_status'],'source'=>(string)$catalog['workforce_source'],'asOf'=>$catalog['workforce_source_updated_at'],'evidence'=>null];$r=$this->db->createCommand("SELECT fio_snapshot,position_snapshot,employment_status_snapshot,assignment_source,workforce_source_updated_at_snapshot FROM `{$this->prefix}fm2_checklist_operation_installers` WHERE installer_tab_id=:t ORDER BY client_operation_id DESC LIMIT 1",[':t'=>$tab])->queryOne();return$this->identities[$key]=['name'=>(string)($r['fio_snapshot']??$tab),'position'=>(string)($r['position_snapshot']??''),'employment'=>(string)($r['employment_status_snapshot']??'unknown'),'source'=>(string)($r['assignment_source']??'checklist_attribution_snapshot'),'asOf'=>$r['workforce_source_updated_at_snapshot']??null,'evidence'=>null];
 }
 private function workforceCandidate(array$row,\DateTimeImmutable$instant,string$employment,string$kind):array{return['row'=>$row,'instant'=>$instant->getTimestamp(),'asOf'=>$instant->format(\DateTimeImmutable::ATOM),'employment'=>$employment,'kind'=>$kind];}
 private function workforceInstant(string$value,\DateTimeZone$default):?\DateTimeImmutable{if(trim($value)==='')return null;try{return new \DateTimeImmutable($value,$default);}catch(\Throwable){return null;}}
 private function workforceDate(mixed$value,\DateTimeZone$zone):?\DateTimeImmutable{if(!is_string($value)||preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)!==1)return null;$date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,$zone);return$date===false?null:$date;}
 private function strip(array$r):array{return array_map(static function($x){unset($x['recipientWeights']);return$x;},$r);}private function frontier(string$k):int{return$this->frontiers[$k]??0;}
 private function legacy(int$o,int$c):bool{return isset($this->rows->legacy[$o.'|case-'.$c.'-checklist']);}
 private function facts(string$d,?array$objectIds=null):array{
  $facts=(new MariaDbNativePremiumInputs($this->db,$this->prefix,$this->legacyPrefix,$this->clock))->forDate($d,$objectIds);
  $this->rows=new MariaDbOtizDraftRows($this->db,$this->prefix);$this->rows->load($facts,$d,($this->clock)(),$this->replacementId,$this->extraTabs);return$facts;
 }
 private function authorize(int$a):void{$this->frontiers=[];$this->identities=[];if(!(int)$this->db->createCommand("SELECT COUNT(*) FROM `{$this->prefix}fm2_pilot_users` u JOIN `{$this->prefix}fm2_pilot_user_roles` ur ON ur.user_id=u.user_id JOIN `{$this->prefix}fm2_pilot_roles` r ON r.role_id=ur.role_id JOIN `{$this->prefix}fm2_pilot_role_permissions` rp ON rp.role_id=r.role_id WHERE u.user_id=:u AND u.status=1 AND BINARY u.activation_state='active' AND r.status=1 AND BINARY rp.permission='otiz.manage'",[':u'=>$a])->queryScalar())throw new \DomainException('FORBIDDEN');}
 private function documentaryKss(int$o,mixed$c):?int{return$c===null?null:(int)$c;}
 private function document(int$c,string$t,string$d):?array{return$this->rows->documents[$c][$t]??null;}
 private function paidBefore(int$o):int{return(int)($this->rows->paid[$o]??0);}
 private function meta(int$c,int$o):array{return$this->rows->meta[$c];}
 private function assertCurrentCaptured(array$input,string$code,bool$checkWorkforce,array$canonicalObjects):void
 {
  $reportDate=(string)$input['reportDate'];$current=[];foreach($input['objects']??[]as$o)if(isset($canonicalObjects[(int)$o['objectId']]))foreach($o['recipients']??[]as$r)$this->extraTabs[]=(string)$r['employeeId'];
  foreach($this->facts($reportDate,array_keys($canonicalObjects))as$f)$current[(int)$f['id']]=$this->canonical($f,$reportDate);
  foreach($input['objects']??[]as$o){
   if(!isset($canonicalObjects[(int)$o['objectId']]))continue;
   $now=$current[(int)$o['objectId']]??null;if(!$now)throw new \DomainException($code);
   foreach(['fundCents','plannedPremiumCents','shaftBp','kssBp']as$field)if(array_key_exists($field,$o)&&($o[$field]??null)!==($now[$field]??null))throw new \DomainException($code);
   $savedDeadlineHash=$o['sourceEvidence']['deadlineAllowance']['source']['contentSha256']??null;
   $currentDeadlineHash=$now['sourceEvidence']['deadlineAllowance']['source']['contentSha256']??null;
   $currentReclamationDays=$now['sourceEvidence']['reclamations']['totalDays']??null;
   if(is_string($savedDeadlineHash)){
    if(!is_string($currentDeadlineHash)||!hash_equals($savedDeadlineHash,$currentDeadlineHash))throw new \DomainException($code);
   }elseif((int)$currentReclamationDays>0)throw new \DomainException($code);
   $rights=[];foreach($now['entitlements']as$r)$rights[$r['rightKey']]=$r;
   foreach($o['entitlements']??[]as$r){$key=implode('|',[(int)$o['objectId'],$r['sourceKind'],$r['sourceId'],$r['kind']]);$fresh=$rights[$key]??null;if(!$fresh||!hash_equals((string)$r['sourceRevision'],(string)$fresh['sourceRevision'])||(int)$r['grossCents']!==(int)$fresh['cumulativeGrossCents'])throw new \DomainException($code);}
   if($checkWorkforce)foreach($o['recipients']??[]as$r){$identity=$this->identity((string)$r['employeeId'],$reportDate);if(isset($r['employmentEvidence']['currentDismissal'])!==($this->currentDismissal((string)$r['employeeId'])!==null)||($r['employment']??'unknown')!==$identity['employment']||($r['employmentAsOf']??null)!==$identity['asOf'])throw new \DomainException($code);}
  }
 }
}
