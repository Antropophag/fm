<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Proves one ordered lift from exact survey/order/customer-line cardinality; never fabricates an equipment UUID. */
final class FactoryNumberOrderIdentityQualifier
{
    public function __construct(private array$eligibleStatusRefs)
    {if(count($eligibleStatusRefs)!==2)throw new \InvalidArgumentException('ORDER_IDENTITY_POLICY_INVALID');$normalized=[];foreach($eligibleStatusRefs as$r){if(!self::sourceId($r))throw new \InvalidArgumentException('ORDER_IDENTITY_POLICY_INVALID');$normalized[]=strtolower($r);}$this->eligibleStatusRefs=$normalized;}
    public function qualify(array$surveys,array$orders,array$lines,string$observedAt):array
    {
        if($this->observedDate($observedAt)===null)throw new \InvalidArgumentException('ORDER_IDENTITY_OBSERVATION_INVALID');
        $surveyBy=[];foreach($surveys as$s){$number=$this->number($s['number']??null);if($number!==null&&$this->explicitBoolean($s['deleted']??null)&&$this->explicitBoolean($s['test_order']??null))$surveyBy[$number][]=$s;}$orderBy=[];foreach($orders as$o){$number=$this->number($o['number']??null);if($number!==null)$orderBy[$number][]=$o;}$lineBy=[];foreach($lines as$l){$id=strtolower((string)($l['order_id']??''));if(self::sourceId($id)&&$this->explicitBoolean($l['cancelled']??null))$lineBy[$id][]=$l;}
        $qualified=[];$proven=[];$diagnostics=[];ksort($surveyBy,SORT_STRING);foreach($surveyBy as$number=>$surveyRows){$active=array_values(array_filter($surveyRows,fn($s)=>!$this->truthy($s['deleted']??null)&&!$this->truthy($s['test_order']??null)));$allOrders=$orderBy[$number]??[];$eligible=array_values(array_filter($allOrders,$this->structuralOrder(...)));$reason=null;if(count($active)!==1)$reason='survey_identity_conflict';elseif(count($eligible)!==1)$reason='order_identity_conflict';else{$order=$eligible[0];$oid=strtolower((string)$order['erp_id']);$orderLines=$lineBy[$oid]??[];if(count($orderLines)!==1)$reason='order_line_cardinality_conflict';else{$line=$orderLines[0];if($this->truthy($line['cancelled']??null)||!$this->one($line['quantity']??null)||!self::sourceId((string)($line['line_id']??'')))$reason='order_line_not_qualified';else{$unit='erp_customer_order_line_v1:'.$oid.':'.strtolower((string)$line['line_id']);$survey=$active[0];
                $address=$order['address']??null;
                $entry=['surveyId'=>(string)$survey['survey_id'],'orderId'=>$oid,'unitId'=>$unit,'factoryNumber'=>$number,'active'=>true,'orderQualified'=>true,
                    'orderAddress'=>is_string($address)&&trim($address)!==''?$address:null,
                    'acceptanceDate'=>$this->acceptanceDate($order['acceptance_date']??null),
                    'identityEvidence'=>['kind'=>'exact_single_current_customer_order_line_v1','surveyPosted'=>$survey['posted']??null,'orderStatusRef'=>strtolower((string)$order['status_ref']),'orderStatusLabel'=>$order['status_label']??null,'orderType'=>$order['order_type'],'plannedProductionAt'=>$order['planned_production_at']??null,'shipmentAt'=>$order['shipment_at']??null,'lineId'=>strtolower((string)$line['line_id']),'quantity'=>(string)$line['quantity'],'itemId'=>$line['item_id']??($line['nomenclature_ref']??null),'characteristicId'=>$line['characteristic_id']??($line['characteristic_ref']??null),'rawOrderCompetitors'=>count($allOrders),'lifecycleAuthority'=>'explicit_active_status']];$proven[(string)$survey['survey_id']]=$entry;$qualified[(string)$survey['survey_id']]=$entry;}}}
            if($reason!==null)$diagnostics[$number]=['reason'=>$reason,'knownInactive'=>$this->knownInactiveOrders($allOrders),'surveys'=>count($surveyRows),'activeSurveys'=>count($active),'orders'=>count($allOrders),'eligibleOrders'=>count($eligible)];}
        return['qualified'=>$qualified,'proven'=>$proven,'diagnostics'=>$diagnostics,'counts'=>['identityProven'=>count($proven),'qualified'=>count($qualified),'rejected'=>count($diagnostics)]];
    }
    private function structuralOrder(array$o):bool{return$this->explicitFalse($o['deleted']??null)&&$this->truthy($o['posted']??null)&&($o['order_type']??null)==='ЛифтовоеОборудование'&&in_array(strtolower((string)($o['status_ref']??'')),$this->eligibleStatusRefs,true);}
    private function knownInactiveOrders(array$orders):bool
    {
        if($orders===[])return false;foreach($orders as$o){if($this->truthy($o['deleted']??null)||$this->explicitFalse($o['posted']??null))continue;if(!$this->explicitFalse($o['deleted']??null)||!$this->truthy($o['posted']??null)||!is_string($o['order_type']??null)||!is_string($o['status_ref']??null))return false;if($o['order_type']==='ЛифтовоеОборудование'&&in_array(strtolower($o['status_ref']),$this->eligibleStatusRefs,true))return false;}return true;
    }
    private function acceptanceDate(mixed $value):?string
    {
        if(!is_string($value)||$value==='0001-01-01'||preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$parts)!==1)return null;
        return checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])?$value:null;
    }
    private function observedDate(mixed$v):?string{if(!is_string($v))return null;try{return(new \DateTimeImmutable($v))->setTimezone(new \DateTimeZone('Europe/Moscow'))->format('Y-m-d');}catch(\Throwable){return null;}}
    private function number(mixed$v):?string{if(!is_string($v))return null;$v=rtrim($v,' ');return preg_match('/^[0-9]+\.[0-9]{2}$/D',$v)===1?$v:null;}
    private function truthy(mixed$v):bool{return in_array($v,[1,true,'1'],true);}
    private function explicitFalse(mixed$v):bool{return in_array($v,[0,false,'0'],true);}
    private function explicitBoolean(mixed$v):bool{return$this->truthy($v)||$this->explicitFalse($v);}
    private function one(mixed$v):bool{return(is_int($v)||is_float($v)||is_string($v))&&is_numeric((string)$v)&&(float)$v===1.0;}
    private static function sourceId(string$v):bool{return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/Di',$v)===1&&str_replace(['0','-'],'',$v)!=='';}
}
