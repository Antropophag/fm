<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class FactoryNumberCatalogSnapshot
{
    public function source(array$catalog,array$prior):array
    {
        if(($catalog['status']??null)!=='complete')throw new \InvalidArgumentException();$orders=[];foreach($catalog['orders']as$o){$number=$this->number($o['number']??null);if($number!==null)$orders[$number][]=['orderId'=>strtolower((string)$o['erp_id']),'deleted'=>$o['deleted'],'posted'=>$o['posted'],'statusRef'=>$o['status_ref'],'contractRef'=>$o['contract_ref'],'orderType'=>$o['order_type']];}
        // A pre-cutoff survey can disprove uniqueness, but cannot become a new candidate itself.
        $identity=(new FactoryNumberOrderIdentityQualifier(['8f438fb5-fbd9-cb9f-4711-d9e217f46797','0558d1b2-17b9-787e-45e9-91dfb027cbd4']))->qualify($catalog['survey'],$catalog['orders'],$catalog['orderLines']??[],$catalog['observedAt']);
        $rows=[];foreach($catalog['survey']as$r){
            if(!is_bool($r['history_only']??null))throw new \UnexpectedValueException('SURVEY_SCOPE_INVALID');
            if($r['history_only'])continue;
            $number=$this->number($r['number']??null);if($number===null||preg_match('/^[0-9]+\.[0-9]{2}$/D',$number)!==1)throw new \UnexpectedValueException('UNSCOPED_SOURCE_ROW');$c=$orders[$number]??[];usort($c,static fn($a,$b)=>$a['orderId']<=>$b['orderId']);$withdrawn=$this->truthy($r['deleted'])||$this->truthy($r['test_order']);$rows[]=['surveyId'=>(string)$r['survey_id'],'orderId'=>null,'unitId'=>null,'factoryNumber'=>$number,'rawAddress'=>$r['address'],'orderAddress'=>null,'acceptanceDate'=>null,'active'=>$withdrawn?false:null,'orderQualified'=>false,'capacityRef'=>$r['capacity_ref'],'speedRef'=>$r['speed_ref'],'stopsRef'=>$r['stops_ref'],'orderCandidates'=>$c,'readableAddress'=>$r['address'],'sourceAuthority'=>['deleted'=>$r['deleted'],'testOrder'=>$r['test_order'],'posted'=>$r['posted'],'modifiedAt'=>$r['modified_at'],'separateAddress'=>$r['separate_address'],'entrance'=>$r['entrance'],'addressRef'=>$r['address_ref'],'contractRef'=>$r['contract_ref'],'modelRef'=>$r['model_ref'],'project'=>$r['project']],'diagnosticNotes'=>$withdrawn?'withdrawn/test survey retained as diagnostic and excluded from active candidates':'order/unit authority unresolved; candidates are diagnostic only'];}
        foreach($rows as&$row){if(isset($identity['proven'][$row['surveyId']]))$row=array_replace($row,$identity['proven'][$row['surveyId']]);else{$diagnostic=$identity['diagnostics'][$row['factoryNumber']]??null;if($diagnostic!==null){$row['identityStatus']=$diagnostic['reason'];$row['identityEvidence']=$diagnostic;if($diagnostic['knownInactive'])$row['active']=false;}}}unset($row);
        if(count($rows)>100000)throw new \LengthException('FACTORY_NUMBER_DECLARED_SCOPE_TOO_LARGE');
        usort($rows,static fn($a,$b)=>[$a['factoryNumber'],$a['surveyId']]<=>[$b['factoryNumber'],$b['surveyId']]);
        $counts=$catalog['counts']??[];return['snapshotId'=>'erp-catalog-'.substr($catalog['fingerprint'],0,24),'observedAt'=>$catalog['observedAt'],'complete'=>true,'qualified'=>true,'scopeVersion'=>'surveys-since-2024-or-linked-moscow-or-unknown-v2','scopeStatistics'=>$counts+['historyOnly'=>count($catalog['survey'])-count($rows),'identityProven'=>$identity['counts']['identityProven'],'identityQualified'=>$identity['counts']['qualified'],'identityRejected'=>$identity['counts']['rejected']],'rows'=>$rows,'diagnosticNotes'=>['survey documents since 2024 or linked numbers; full number history checked; lifecycle requires explicit active status and exact order identity','invalidNumberRows='.(int)($counts['invalidNumber']??0),'outsideMoscowRows='.(int)($counts['outsideMoscow']??0),'no provider calls']];
    }
    private function number(mixed$v):?string{if(!is_string($v))return null;$v=rtrim($v,' ');return$v===''?null:$v;}
    private function truthy(mixed$v):bool{return in_array($v,[1,true,'1'],true);}
}
