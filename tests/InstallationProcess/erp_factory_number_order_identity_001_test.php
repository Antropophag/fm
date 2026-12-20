<?php
declare(strict_types=1);require dirname(__DIR__).'/bootstrap.php';
use FMonitor2\InstallationProcess\FactoryNumberOrderIdentityQualifier;
// ERP-ADDRESS-RECOVERY-001 R1: dates never expire an unmatched order.
$id=static fn(int$n)=>sprintf('00000000-0000-0000-0000-%012d',$n);
$q=new FactoryNumberOrderIdentityQualifier([$id(1),$id(2)]);
$s=['survey_id'=>$id(10),'number'=>'100.26','deleted'=>0,'test_order'=>0,'posted'=>0];
$o=['erp_id'=>$id(20),'number'=>'100.26','deleted'=>0,'posted'=>1,'status_ref'=>$id(1),'status_label'=>'КОбеспечению','order_type'=>'ЛифтовоеОборудование','planned_production_at'=>'2020-01-01','shipment_at'=>'2020-02-01'];
$l=['order_id'=>$id(20),'line_id'=>$id(30),'cancelled'=>0,'quantity'=>'1','item_id'=>$id(80),'characteristic_id'=>$id(81)];
foreach([['2020-01-01','2020-02-01'],[null,null],['bad','bad'],['2030-01-01',null],[null,'2020-01-01']]as[$production,$shipment]){
 $order=array_replace($o,['planned_production_at'=>$production,'shipment_at'=>$shipment]);
 foreach(['2026-12-14T12:00:00Z','2026-12-15T21:30:00Z']as$now){
  $r=$q->qualify([$s],[$order],[$l],$now);assertSameValue(1,$r['counts']['qualified'],'dates do not expire otherwise qualified order');$v=$r['qualified'][$id(10)];assertSameValue('erp_customer_order_line_v1:'.$id(20).':'.$id(30),$v['unitId'],'composite identity unchanged');assertSameValue($production,$v['identityEvidence']['plannedProductionAt'],'production date retained as evidence');assertSameValue($shipment,$v['identityEvidence']['shipmentAt'],'shipment date retained as evidence');
 }
}
foreach(['survey_deleted','survey_test','order_deleted','order_unposted','bad_status','wrong_type','cancelled','quantity','multiple_lines','multiple_orders']as$case){
 $ss=$s;$oo=$o;$ll=$l;$os=[];$ls=[];
 if($case==='survey_deleted')$ss['deleted']=1;if($case==='survey_test')$ss['test_order']=1;if($case==='order_deleted')$oo['deleted']=1;if($case==='order_unposted')$oo['posted']=0;if($case==='bad_status')$oo['status_ref']=$id(99);if($case==='wrong_type')$oo['order_type']='Иное';if($case==='cancelled')$ll['cancelled']=1;if($case==='quantity')$ll['quantity']='2';
 if($case==='multiple_lines')$ls[]=array_replace($l,['line_id'=>$id(31)]);
 if($case==='multiple_orders'){$os[]=array_replace($o,['erp_id'=>$id(21),'planned_production_at'=>'2030-01-01']);$ls[]=array_replace($l,['order_id'=>$id(21),'line_id'=>$id(31)]);}
 $os[]=$oo;$ls[]=$ll;$r=$q->qualify([$ss],$os,$ls,'2026-12-20T12:00:00Z');assertSameValue(0,$r['counts']['qualified'],'independent identity protection: '.$case);$reason=match($case){'survey_deleted','survey_test'=>'survey_identity_conflict','cancelled','quantity'=>'order_line_not_qualified','multiple_lines'=>'order_line_cardinality_conflict',default=>'order_identity_conflict'};assertSameValue($reason,$r['diagnostics']['100.26']['reason'],'specific rejection: '.$case);
}
$failed=false;try{$q->qualify([$s],[$o],[$l],'not-a-date');}catch(InvalidArgumentException $e){$failed=$e->getMessage()==='ORDER_IDENTITY_OBSERVATION_INVALID';}assertSameValue(true,$failed,'invalid observation rejected');
$r=$q->qualify([$s,array_replace($s,['survey_id'=>$id(11)])],[$o],[$l],'2026-12-20T12:00:00Z');assertSameValue('survey_identity_conflict',$r['diagnostics']['100.26']['reason'],'duplicate survey identity rejected');
echo "PASS ERP-ADDRESS-RECOVERY-001 date-independent order identity\n";
