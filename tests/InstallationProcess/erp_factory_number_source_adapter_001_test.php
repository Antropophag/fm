<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use FMonitor2\InstallationProcess\{ErpFactoryNumberCatalogQueries,FactoryNumberCatalogSnapshot,FactoryNumberSnapshotPreparation,NativeErpFactoryNumberCatalogSource};

$survey=array_fill_keys(['survey_id','number','deleted','test_order','posted','modified_at','address','separate_address','entrance','address_ref','capacity_ref','speed_ref','stops_ref','contract_ref','model_ref','project','shaft_width','shaft_depth','rise','tflex_key','in_period'],null);$survey['in_period']=1;$survey['survey_id']='survey-1';$survey['number']='123.19';$survey['address']='Москва, ул Тестовая, д 1';
$order=array_fill_keys(['erp_id','number','deleted','posted','status_ref','status_label','order_date','shipment_at','planned_production_at','acceptance_date','contract_ref','address','address_fields','address_value','order_type'],null);
$survey=array_replace($survey,['deleted'=>0,'test_order'=>0,'posted'=>1]);
$order=array_replace($order,[
    'erp_id'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','number'=>'123.19','deleted'=>0,'posted'=>1,
    'status_ref'=>'8f438fb5-fbd9-cb9f-4711-d9e217f46797','order_type'=>'ЛифтовоеОборудование',
    'acceptance_date'=>'2024-02-29','address'=>'Москва, ул Тестовая, д 2',
]);
$line=['order_id'=>$order['erp_id'],'line_id'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb','item_id'=>null,'characteristic_id'=>null,'quantity'=>'1','cancelled'=>0,'cancellation_reason_ref'=>null,'line_number'=>1,'line_code'=>null];
$model=array_fill_keys(['id','name','erp_name','capacity_ref','speed_ref'],null);$model['id']='model-1';$calls=[];
$transport=static function(string$sql,array$params,array$options)use(&$calls,$survey,$order,$line,$model):array{$calls[]=[$sql,$params,$options];return match($sql){ErpFactoryNumberCatalogQueries::surveyCount()=>[['n'=>'1']],ErpFactoryNumberCatalogQueries::ordersCount(),ErpFactoryNumberCatalogQueries::orderLinesCount()=>[['n'=>1]],ErpFactoryNumberCatalogQueries::survey()=>[$survey],ErpFactoryNumberCatalogQueries::orders()=>[$order],ErpFactoryNumberCatalogQueries::orderLines()=>[$line],ErpFactoryNumberCatalogQueries::models()=>[$model],default=>throw new RuntimeException()};};
$source=new NativeErpFactoryNumberCatalogSource($transport,static fn()=>'2026-12-14T12:00:00Z');$first=$source->fetch();$second=$source->fetch();
assertSameValue(['complete',false,'unknown',1,1,1],[$first['status'],$first['qualified'],$first['authority'],count($first['survey']),count($first['orders']),count($first['models'])],'fresh complete diagnostic catalog');
assertSameValue($first['fingerprint'],$second['fingerprint'],'unchanged source has stable content fingerprint');
foreach($calls as[$sql,$params,$options]){assertSameValue($sql===ErpFactoryNumberCatalogQueries::models()?[]:['[]'],$params,'only the scoped queries bind linked numbers');assertSameValue(true,$options['readOnly'],'transport forced read-only');assertSameValue(false,preg_match('/\b(?:INSERT|UPDATE|DELETE|MERGE|EXEC(?:UTE)?)\b/iu',$sql)===1,'source query is read-only');}
assertSameValue(true,str_contains(ErpFactoryNumberCatalogQueries::survey(),'BI_DОпросный_листID')&&str_contains(ErpFactoryNumberCatalogQueries::orders(),'BI_DЗаказКлиентаID'),'owned queries use surveyed catalog and orders');

assertSameValue(true,str_contains(ErpFactoryNumberCatalogQueries::orders(),'CONVERT(varchar(10),s.shlz_ДатаАктаПриемкиОборудования,23) acceptance_date'),'order acceptance calendar date in ISO format');
assertSameValue(true,str_contains(ErpFactoryNumberCatalogQueries::orders(),'s.АдресДоставки address,'),'delivery address, not structured address metadata');

$builder=new FactoryNumberCatalogSnapshot();
$input=['source'=>$builder->source($first,[]),'targets'=>['objects'=>[],'houses'=>[]]];
$input=(new FactoryNumberSnapshotPreparation())->prepare($input,[],[],[],$first['orders']);
$proven=$input['source']['rows'][0];
assertSameValue([true,$survey['address'],$order['address'],'2024-02-29'],[$proven['orderQualified'],$proven['rawAddress'],$proven['orderAddress'],$proven['acceptanceDate']],'distinct survey and proven order facts reach preview input');
$competing=$first;
array_unshift($competing['orders'],array_replace($order,['erp_id'=>'cccccccc-cccc-4ccc-8ccc-cccccccccccc','deleted'=>1,'address'=>'other','acceptance_date'=>'2023-01-01']));
$chosen=$builder->source($competing,[])['rows'][0];
assertSameValue([$order['address'],'2024-02-29'],[$chosen['orderAddress'],$chosen['acceptanceDate']],'never use a different order with the same number');
$competing['orders'][0]['deleted']=0;
$ambiguous=$builder->source($competing,[])['rows'][0];
assertSameValue([false,null,null],[$ambiguous['orderQualified'],$ambiguous['orderAddress'],$ambiguous['acceptanceDate']],'ambiguous order yields no delivery facts');
foreach([null,'0001-01-01','2025-02-29','2024-02-29bad'] as $date){
    $missing=$first;
    $missing['orders'][0]['acceptance_date']=$date;
    $missing['orders'][0]['address']='   ';
    if($date===null)unset($missing['orders'][0]['acceptance_date'],$missing['orders'][0]['address']);
    $unknown=$builder->source($missing,$input['source'])['rows'][0];
    assertSameValue([true,null,null],[$unknown['orderQualified'],$unknown['orderAddress'],$unknown['acceptanceDate']],'no invented or inherited facts for old or empty order fields');
}

// The transport inserts TOP after the first SELECT. Count and stream queries must scope the same numbers.
foreach(['survey','orders','orderLines'] as $name){
    $count=$name.'Count';
    $sql=ErpFactoryNumberCatalogQueries::$name();
    $countSql=ErpFactoryNumberCatalogQueries::$count();
    assertSameValue(true,str_starts_with($sql,'SELECT ')&&str_starts_with($countSql,'SELECT COUNT(*)'),'TOP bounds outer select: '.$name);
    assertSameValue(1,substr_count($sql,'?'),'one parameter even for a large list: '.$name);
    $filter=explode(' ORDER BY ',explode(' WHERE ',$sql,2)[1])[0];
    assertSameValue($filter,explode(' WHERE ',$countSql,2)[1],'scope matches count: '.$name);
    assertSameValue(true,str_contains($filter,"doc.Дата >= '20240101' UNION ALL SELECT CONVERT(nvarchar(128),[value]) FROM OPENJSON(CAST(? AS nvarchar(max)))"),'inclusive survey document date or linked numbers: '.$name);
    assertSameValue(true,str_contains($filter,'IN (SELECT RTRIM(doc.Номер)'),'complete number group, not only documents since cutoff: '.$name);
}
assertSameValue(true,str_contains(ErpFactoryNumberCatalogQueries::survey(),"CASE WHEN o.Дата >= '20240101' THEN 1 ELSE 0 END in_period"),'use document date, not modified date or number suffix');

$truncated=new NativeErpFactoryNumberCatalogSource(static function(string$sql)use($survey,$order,$line,$model):array{return match($sql){ErpFactoryNumberCatalogQueries::surveyCount()=>[['n'=>2]],ErpFactoryNumberCatalogQueries::ordersCount(),ErpFactoryNumberCatalogQueries::orderLinesCount()=>[['n'=>1]],ErpFactoryNumberCatalogQueries::survey()=>[$survey],ErpFactoryNumberCatalogQueries::orders()=>[$order],ErpFactoryNumberCatalogQueries::orderLines()=>[$line],default=>[$model]};},static fn()=>'2026-12-14T12:00:00Z');
assertSameValue(['failed','SOURCE_TRUNCATED'],array_values($truncated->fetch()),'count mismatch is not a complete snapshot');
$duplicate=$survey;$invalid=new NativeErpFactoryNumberCatalogSource(static function(string$sql)use($survey,$duplicate,$order,$line,$model):array{return match($sql){ErpFactoryNumberCatalogQueries::surveyCount()=>[['n'=>2]],ErpFactoryNumberCatalogQueries::ordersCount(),ErpFactoryNumberCatalogQueries::orderLinesCount()=>[['n'=>1]],ErpFactoryNumberCatalogQueries::survey()=>[$survey,$duplicate],ErpFactoryNumberCatalogQueries::orders()=>[$order],ErpFactoryNumberCatalogQueries::orderLines()=>[$line],default=>[$model]};},static fn()=>'2026-12-14T12:00:00Z');
assertSameValue(['failed','SOURCE_INVALID'],array_values($invalid->fetch()),'duplicate source identity rejected');
$unavailable=new NativeErpFactoryNumberCatalogSource(static fn()=>throw new RuntimeException('offline'),static fn()=>'2026-12-14T12:00:00Z');
assertSameValue(['failed','SOURCE_UNAVAILABLE'],array_values($unavailable->fetch()),'transport failure classified without fabricated snapshot');
$catalog=$first;$catalog['survey'][0]=array_replace($catalog['survey'][0],['deleted'=>1,'test_order'=>0,'posted'=>1,'modified_at'=>'2026-12-14T10:00:00','separate_address'=>'Москва, ул Тестовая, д 1','entrance'=>'1','address_ref'=>'address-ref','contract_ref'=>'contract-ref','model_ref'=>'model-ref','project'=>'P']);$catalog['orders'][0]=array_replace($catalog['orders'][0],['deleted'=>0,'posted'=>1,'status_ref'=>'status-ref','contract_ref'=>'contract-ref','order_type'=>'ЛифтовоеОборудование']);
$prepared=(new FactoryNumberCatalogSnapshot())->source($catalog,[]);assertSameValue([true,true,1],[$prepared['complete'],$prepared['qualified'],count($prepared['rows'])],'complete qualified identity policy narrows declared Moscow/unknown scope');$row=$prepared['rows'][0];assertSameValue([false,false,1,'status-ref'],[$row['active'],$row['orderQualified'],$row['sourceAuthority']['deleted'],$row['orderCandidates'][0]['statusRef']],'withdrawn/source authority fields retained without an eligible proposal');
// The same parameter must reach a streaming transport, including both rounds of counts.
$active=array_replace($survey,['deleted'=>0,'test_order'=>0,'posted'=>1]);
$history=array_replace($active,['survey_id'=>'old-duplicate','number'=>'123.19  ','in_period'=>'0','address'=>null]);
$linked=array_replace($active,['survey_id'=>'old-linked','number'=>'0007.23','in_period'=>0]);
$stream=new class([$active,$history,$linked]) {
    public array $calls=[];
    public function __construct(public array $surveys){}
    public function __invoke(string $sql,array $params,array $options):array
    {
        $this->calls[]=[$sql,$params];
        return [['n'=>$sql===ErpFactoryNumberCatalogQueries::surveyCount()?count($this->surveys):0]];
    }
    public function stream(string $sql,array $params,array $options):iterable
    {
        $this->calls[]=[$sql,$params];
        if($sql===ErpFactoryNumberCatalogQueries::survey())yield from $this->surveys;
    }
};
$reader=new NativeErpFactoryNumberCatalogSource($stream,static fn()=>'2026-12-14T12:00:00Z');
$scoped=$reader->fetch(['0007.23 ','0007.23','0','invalid']);
assertSameValue('complete',$scoped['status'],'scoped stream succeeds');
assertSameValue(10,count($stream->calls),'three counts twice and four streams');
foreach($stream->calls as [$sql,$params]){
    assertSameValue($sql===ErpFactoryNumberCatalogQueries::models()?[]:['["0007.23"]'],$params,'deduplicated exact linked numbers bound throughout scan');
}
$snapshot=(new FactoryNumberCatalogSnapshot())->source($scoped,[]);
assertSameValue(['old-linked','survey-1'],array_column($snapshot['rows'],'surveyId'),'retain old linked number but not unlinked history as a new candidate');
assertSameValue('survey_identity_conflict',$snapshot['rows'][1]['identityStatus'],'historical active duplicate still blocks current eligibility');
assertSameValue(2,$snapshot['rows'][1]['identityEvidence']['activeSurveys'],'all duplicate evidence counted even without an address');
assertSameValue(1,$snapshot['scopeStatistics']['historyOnly'],'excluded history is visible in scope statistics');
$bothLinked=$reader->fetch(['0007.23','123.19']);
assertSameValue(false,$scoped['fingerprint']===$bothLinked['fingerprint'],'scope change invalidates cached snapshot even if ERP rows are unchanged');
assertSameValue(3,count((new FactoryNumberCatalogSnapshot())->source($bothLinked,[])['rows']),'all surveys on an existing binding remain visible');
$stream->surveys=[array_replace($active,['deleted'=>1]),$history];
$withdrawn=(new FactoryNumberCatalogSnapshot())->source($reader->fetch(),[]);
assertSameValue(['survey-1'],array_column($withdrawn['rows'],'surveyId'),'withdrawn current document cannot bring an old candidate back into scope');
$stream->surveys=[array_replace($active,['in_period'=>null])];
assertSameValue(['failed','SOURCE_INVALID'],array_values($reader->fetch()),'missing period evidence fails closed');
echo "PASS: ERP-FACTORY-NUMBER-SOURCE-001 bounded read-only adapter\n";
