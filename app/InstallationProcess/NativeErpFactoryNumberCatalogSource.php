<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Bounded read-only acquisition. Successful rows remain diagnostic until separately qualified. */
final class NativeErpFactoryNumberCatalogSource
{
    private \Closure$transport;
    private mixed$streamTransport;
    private \Closure$clock;
    public function __construct(callable$transport,callable$clock,private int$maxRows=150000,private int$timeoutSeconds=30)
    {
        if($maxRows<1||$maxRows>150000||$timeoutSeconds<1||$timeoutSeconds>60)throw new \InvalidArgumentException('CONFIGURATION_INVALID');
        $this->streamTransport=is_object($transport)&&method_exists($transport,'stream')?$transport:null;$this->transport=\Closure::fromCallable($transport);$this->clock=\Closure::fromCallable($clock);
    }
    public function fetch(array $linkedNumbers=[]):array
    {
        $options=['maxRows'=>$this->maxRows,'timeoutSeconds'=>$this->timeoutSeconds,'readOnly'=>true];
        try{
            $linked=[];
            foreach($linkedNumbers as $value){
                $number=is_string($value)?trim($value):'';
                if(preg_match('/^[0-9]+\.[0-9]{2}$/D',$number)===1)$linked[$number]=true;
            }
            $params=[json_encode(array_keys($linked),JSON_THROW_ON_ERROR)];
            $surveyCount=$this->count(($this->transport)(ErpFactoryNumberCatalogQueries::surveyCount(),$params,$options));
            $orderCount=$this->count(($this->transport)(ErpFactoryNumberCatalogQueries::ordersCount(),$params,$options));
            $lineCount=$this->count(($this->transport)(ErpFactoryNumberCatalogQueries::orderLinesCount(),$params,$options));
            if($surveyCount>$this->maxRows||$orderCount>$this->maxRows||$lineCount>$this->maxRows)return['status'=>'failed','reason'=>'SOURCE_TRUNCATED'];
            $hash=hash_init('sha256');[$survey,$surveyRead,$invalidNumbers,$outsideMoscow,$numbers]=$this->scanSurvey($this->iterate(ErpFactoryNumberCatalogQueries::survey(),$options,$params),$hash,$linked);if($surveyRead!==$surveyCount)return['status'=>'failed','reason'=>'SOURCE_TRUNCATED'];
            [$orders,$ordersRead]=$this->scan($this->iterate(ErpFactoryNumberCatalogQueries::orders(),$options,$params),$this->orderKeys(),'erp_id','orders',$hash,static fn($row)=>isset($numbers[rtrim((string)$row['number'],' ')]));if($ordersRead!==$orderCount)return['status'=>'failed','reason'=>'SOURCE_TRUNCATED'];
            $orderIds=array_fill_keys(array_map(static fn($o)=>strtolower((string)$o['erp_id']),$orders),true);[$lines,$linesRead]=$this->scanLines($this->iterate(ErpFactoryNumberCatalogQueries::orderLines(),$options,$params),$hash,$orderIds);if($linesRead!==$lineCount)return['status'=>'failed','reason'=>'SOURCE_TRUNCATED'];
            [$models]=$this->scan($this->iterate(ErpFactoryNumberCatalogQueries::models(),$options),['id','name','erp_name','capacity_ref','speed_ref'],'id','models',$hash,static fn()=>true);
            if($this->count(($this->transport)(ErpFactoryNumberCatalogQueries::surveyCount(),$params,$options))!==$surveyCount||$this->count(($this->transport)(ErpFactoryNumberCatalogQueries::ordersCount(),$params,$options))!==$orderCount||$this->count(($this->transport)(ErpFactoryNumberCatalogQueries::orderLinesCount(),$params,$options))!==$lineCount)return['status'=>'failed','reason'=>'SOURCE_CHANGED'];
            $observed=($this->clock)();if(!is_string($observed)||!$this->date($observed))throw new \UnexpectedValueException();
            return['status'=>'complete','observedAt'=>$observed,'fingerprint'=>hash_final($hash),'qualified'=>false,'authority'=>'unknown','survey'=>$survey,'orders'=>$orders,'orderLines'=>$lines,'models'=>$models,
                'counts'=>['surveyScanned'=>$surveyCount,'ordersScanned'=>$orderCount,'orderLinesScanned'=>$lineCount,'surveyRetained'=>count($survey),'ordersRetained'=>count($orders),'orderLinesRetained'=>count($lines),'invalidNumber'=>$invalidNumbers,'outsideMoscow'=>$outsideMoscow]];
        }catch(\LengthException|\UnexpectedValueException|\InvalidArgumentException){return['status'=>'failed','reason'=>'SOURCE_INVALID'];}
        catch(\Throwable){return['status'=>'failed','reason'=>'SOURCE_UNAVAILABLE'];}
    }
    private function count(mixed$rows):int
    {
        if(!is_array($rows)||count($rows)!==1||!is_array($rows[0])||array_keys($rows[0])!==['n'])throw new \UnexpectedValueException();
        $value=$rows[0]['n'];if(!(is_int($value)||(is_string($value)&&ctype_digit($value)))||(int)$value<0)return throw new \UnexpectedValueException();return(int)$value;
    }
    private function rows(mixed$rows,array$keys):array
    {
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>$this->maxRows)throw new \LengthException();
        foreach($rows as$row)if(!is_array($row)||array_keys($row)!==$keys)throw new \UnexpectedValueException();
        return$rows;
    }
    private function unique(array$rows,string$key):void
    {
        $seen=[];foreach($rows as$row){$value=$row[$key]??null;if(!is_string($value)||trim($value)===''||isset($seen[$value]))throw new \UnexpectedValueException();$seen[$value]=true;}
    }
    private function iterate(string$sql,array$options,array$params=[]):iterable
    {return$this->streamTransport!==null?$this->streamTransport->stream($sql,$params,$options):($this->transport)($sql,$params,$options);}
    private function scan(iterable$input,array$keys,string$identity,string$kind,mixed$hash,callable$retain):array
    {
        $out=[];$seen=[];$read=0;foreach($input as$row){$read++;if(!is_array($row)||array_keys($row)!==$keys)throw new \UnexpectedValueException();$id=$row[$identity]??null;if(!is_string($id)||trim($id)===''||isset($seen[$id]))throw new \UnexpectedValueException();$seen[$id]=true;hash_update($hash,MariaDbFactoryNumberReconciliationStore::json([$kind,$row]));if($retain($row))$out[]=$row;}return[$out,$read];
    }
    private function scanSurvey(iterable $input,mixed $hash,array $linked):array
    {
        $out=[];$seen=[];$numbers=[];$read=0;$invalid=0;$outside=0;$keys=$this->surveyKeys();
        foreach($input as $row){
            $read++;
            if(!is_array($row)||array_keys($row)!==$keys||!in_array($row['in_period'],[0,1,'0','1'],true))throw new \UnexpectedValueException();
            $id=$row['survey_id']??null;
            if(!is_string($id)||trim($id)===''||isset($seen[$id]))throw new \UnexpectedValueException();
            $seen[$id]=true;
            $number=is_string($row['number']??null)?rtrim($row['number'],' '):'';
            $row['history_only']=(int)$row['in_period']===0&&!isset($linked[$number]);
            hash_update($hash,MariaDbFactoryNumberReconciliationStore::json(['survey',$row]));
            if(preg_match('/^[0-9]+\.[0-9]{2}$/D',$number)!==1){$invalid++;continue;}
            if(FactoryNumberMoscowScope::classify((string)($row['address']??''))==='outside_moscow'){$outside++;continue;}
            $row['number']=$number;$numbers[$number]=true;$out[]=$row;
        }
        if(count($out)>100000)throw new \LengthException();
        return[$out,$read,$invalid,$outside,$numbers];
    }
    private function scanLines(iterable$input,mixed$hash,array$orderIds):array
    {
        $keys=['order_id','line_id','item_id','characteristic_id','quantity','cancelled','cancellation_reason_ref','line_number','line_code'];$out=[];$seen=[];$read=0;foreach($input as$row){$read++;if(!is_array($row)||array_keys($row)!==$keys)throw new \UnexpectedValueException();$lineNumber=$row['line_number']??null;if(!(is_int($lineNumber)||(is_string($lineNumber)&&ctype_digit($lineNumber))))throw new \UnexpectedValueException();$identity=strtolower((string)($row['order_id']??''))."\0".(string)$lineNumber;if($identity==="\0"||isset($seen[$identity]))throw new \UnexpectedValueException();$seen[$identity]=true;hash_update($hash,MariaDbFactoryNumberReconciliationStore::json(['orderLines',$row]));if(isset($orderIds[strtolower((string)$row['order_id'])]))$out[]=$row;}return[$out,$read];
    }
    private function declaredScope(array$rows):array
    {
        $retained=[];$invalid=0;$outside=0;foreach($rows as$row){$number=is_string($row['number']??null)?rtrim($row['number'],' '):'';if(preg_match('/^[0-9]+\.[0-9]{2}$/D',$number)!==1){$invalid++;continue;}if(FactoryNumberMoscowScope::classify((string)($row['address']??''))==='outside_moscow'){$outside++;continue;}$row['number']=$number;$retained[]=$row;}if(count($retained)>100000)throw new \LengthException();return[$retained,$invalid,$outside];
    }
    private function date(string$value):bool
    {
        if(preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z$/D',$value)!==1)return false;
        try{new \DateTimeImmutable($value);return true;}catch(\Throwable){return false;}
    }
    private function surveyKeys():array{return['survey_id','number','deleted','test_order','posted','modified_at','address','separate_address','entrance','address_ref','capacity_ref','speed_ref','stops_ref','contract_ref','model_ref','project','shaft_width','shaft_depth','rise','tflex_key','in_period'];}
    private function orderKeys():array{return['erp_id','number','deleted','posted','status_ref','status_label','order_date','shipment_at','planned_production_at','acceptance_date','contract_ref','address','address_fields','address_value','order_type'];}
}
