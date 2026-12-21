<?php
declare(strict_types=1);
// OTIZ-CALCULATION-PERFORMANCE-001 P1–P3/P5: public capture, bounded queries and snapshot ownership.
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';
use FMonitor2\Otiz\{MariaDbNativePremiumInputs,OtizSettlementV2DraftBuilder};

final class PerformanceStatement extends mysqli_stmt
{
    public function __construct(private PerformanceConnection $connection, private string $sql) { parent::__construct($connection,$sql); }
    public function execute(?array $params=null):bool
    {
        $ok=parent::execute($params);$this->connection->record($this->sql,$params);return $ok;
    }
}
final class PerformanceConnection extends mysqli
{
    public array $queries=[];
    public ?Closure $after=null;
    public function prepare(string $query):mysqli_stmt|false { return new PerformanceStatement($this,$query); }
    public function query(string $query,int $result_mode=MYSQLI_STORE_RESULT):mysqli_result|bool { $r=parent::query($query,$result_mode);$this->record($query,null);return $r; }
    public function record(string $sql,?array $params):void { $this->queries[]=$sql;if($this->after!==null)($this->after)($sql,$params); }
}
final class PerformanceYiiCommand extends yii\db\Command
{
    public static array $sql=[];
    public static ?Closure $after=null;
    protected function queryInternal($method,$fetchMode=null) { $result=parent::queryInternal($method,$fetchMode);self::$sql[]=$this->getSql();if(self::$after!==null)(self::$after)($this->getSql());return $result; }
}
$failures=[];
$check=static function(string $name,callable $test)use(&$failures):void {try{$test();echo "PASS $name\n";}catch(TestFailure $e){$failures[]=$name.': '.$e->getMessage();}};
$h=null;$fixture=null;$native=null;$yii=null;
try {
    $fixture=new InspectionFixture(dirname(__DIR__,2));$fixture->open();$h=$fixture->http;$p=$h->p;$db=$h->db;
    $csrf=InspectionFixture::csrf($fixture->page());$operation=InspectionFixture::operation();InspectionFixture::result($fixture->send($operation,$csrf),200,'accepted');
    // The HTTP fixture uses wall-clock receipt time; pin this isolated source fact
    // before the fixed calculation cutoff so the scenario survives calendar changes.
    $db->prepare("UPDATE {$p}fm2_checklist_operations SET server_received_at='2026-12-19T10:00:00+03:00' WHERE client_operation_id=?")->execute([$operation['clientOperationId']]);
    $db->query("UPDATE {$p}fm2_installation_cases SET process_state='working',actual_start_date='2026-09-02' WHERE id=6101");
    $payload=json_decode($db->query("SELECT payload_json FROM {$p}fm2_pilot_object_details WHERE object_id=4512")->fetch_column(),true,flags:JSON_THROW_ON_ERROR);
    foreach(['stops'=>9,'weight'=>630,'lift_type'=>'пассажирский','pitmaterial'=>'41']as$key=>$value)$payload['fields'][$key]=['raw'=>$value,'display'=>(string)$value];
    $json=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512")->execute([$json,hash('sha256',$json)]);
    FMonitor2\Tests\Support\ContractNormFixture::amend($db,$p,50);
    $env=$h->environment();
    $native=new PerformanceConnection($env['FMONITOR_DB_HOST'],$env['FMONITOR_DB_USER'],$env['FMONITOR_DB_PASSWORD'],$h->database,(int)$env['FMONITOR_DB_PORT']);$native->set_charset('utf8mb4');
    $yii=new yii\db\Connection(['dsn'=>'mysql:host='.$env['FMONITOR_DB_HOST'].';port='.$env['FMONITOR_DB_PORT'].';dbname='.$h->database,'username'=>$env['FMONITOR_DB_USER'],'password'=>$env['FMONITOR_DB_PASSWORD'],'charset'=>'utf8mb4','commandClass'=>PerformanceYiiCommand::class]);$yii->open();
    $clock=static fn()=>'2026-12-20T12:00:00+03:00';$date='2026-12-20';
    $reader=new MariaDbNativePremiumInputs($native,$p,$p,$clock);$before=$reader->forDate($date);
    assertSameValue(1,count($before),'reachable native fixture');
    assertSameValue(true,(int)$before[0]['premium']>0,'nonzero financial input');
    $case=$db->query("SELECT * FROM {$p}fm2_installation_cases WHERE id=6101")->fetch_assoc();$object=$db->query("SELECT * FROM {$p}fm_maintable WHERE id=4512")->fetch_assoc();
    for($i=1;$i<24;$i++) { $o=$object;$o['id']=20000+$i;$o['regnumber']='PERF-'.$i;$h->insert($p.'fm_maintable',$o);$c=$case;$c['id']=10000+$i;$c['legacy_installation_object_id']=$o['id'];$h->insert($p.'fm2_installation_cases',$c); }
    $native->queries=[];$rows=$reader->forDate($date);$count=count($native->queries);
    $check('bounded-native-24',static function()use($rows,$count,$before):void {assertSameValue(24,count($rows),'all objects');assertSameValue($before[0],$rows[0],'batch preserves complete base object');assertSameValue(true,$count<=80,"INTENDED_RED native SQL count $count exceeds80");});
    $check('coherent-capture',function()use($reader,$native,$db,$p,$payload,$json,$date):void {
        $expected=$reader->forDate($date);$changed=$payload;$changed['fields']['stops']=['raw'=>12,'display'=>'12'];$next=json_encode($changed,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$fired=false;
        $native->after=function(string$sql)use(&$fired,$db,$p,$next):void {if(!$fired&&str_contains($sql,'case_id')&&str_contains($sql,'fm2_installation_cases')){$fired=true;$db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512")->execute([$next,hash('sha256',$next)]);}};
        try{$during=$reader->forDate($date);$native->after=null;$after=$reader->forDate($date);assertSameValue(true,$fired,'concurrent commit injected after selection');assertSameValue(true,$expected===$during,'INTENDED_RED one capture must not mix source states');assertSameValue(false,$expected[0]['premium']===$after[0]['premium'],'next capture sees newly committed facts');}finally{$native->after=null;$db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512")->execute([$json,hash('sha256',$json)]);}
    });
    $builder=new OtizSettlementV2DraftBuilder($yii,$p,$p,$clock);
    $check('bounded-complete-builder',function()use($builder,$date):void {
        PerformanceYiiCommand::$sql=[];$built=$builder->build(96,$date);$queries=PerformanceYiiCommand::$sql;
        assertSameValue(24,count($built['objects']),'builder keeps all24objects');
        assertSameValue(true,count($queries)<=120,'INTENDED_RED complete builder query count '.count($queries).' exceeds120');
        assertSameValue(true,(bool)array_filter($queries,static fn($sql)=>str_contains($sql,'case_id')&&str_contains($sql,'fm2_installation_cases')),'native reads use the configured capture connection');
    });
    $check('native-and-supplement-share-snapshot',function()use($builder,$date,$db,$p):void {
        $baseline=$builder->build(96,$date);$original=$db->query("SELECT * FROM {$p}fm2_workforce_catalog WHERE installer_tab_id=7001")->fetch_assoc();$fired=false;
        PerformanceYiiCommand::$after=function(string$sql)use(&$fired,$db,$p):void {if(!$fired&&str_contains($sql,'case_id')&&str_contains($sql,'fm2_installation_cases')){$fired=true;$db->query("UPDATE {$p}fm2_workforce_catalog SET employment_status='dismissed',workforce_source_updated_at='2026-12-19T10:00:00+03:00' WHERE installer_tab_id=7001");}};
        try{$during=$builder->build(96,$date);PerformanceYiiCommand::$after=null;$after=$builder->build(96,$date);assertSameValue(true,$fired,'INTENDED_RED native selection traverses configured capture');assertSameValue(true,$baseline===$during,'all native and supplemental values share one capture');$statuses=array_column($after['objects'][0]['recipients'],'employment','employeeId');assertSameValue('dismissed',$statuses[7001]??null,'next capture sees workforce change');}
        finally{PerformanceYiiCommand::$after=null;$db->prepare("UPDATE {$p}fm2_workforce_catalog SET employment_status=?,workforce_source_updated_at=? WHERE installer_tab_id=7001")->execute([$original['employment_status'],$original['workforce_source_updated_at']]);}
    });
    $check('failed-capture-cleanup',function()use($reader,$native,$date):void {
        $baseline=$reader->forDate($date);$native->after=static function(string$sql):void {if(str_contains($sql,'case_id')&&str_contains($sql,'fm2_installation_cases'))throw new RuntimeException('INJECTED_READ_FAILURE');};
        try{try{$reader->forDate($date);throw new TestFailure('injected read did not fail');}catch(RuntimeException$e){assertSameValue('INJECTED_READ_FAILURE',$e->getMessage(),'exact injected failure');}}finally{$native->after=null;}
        assertSameValue(0,(int)$native->query('SELECT @@in_transaction')->fetch_column(),'owned failed capture rolled back');assertSameValue(true,$baseline===$reader->forDate($date),'next call has no partial state');
    });
    $check('caller-transaction-and-fresh-capture',function()use($builder,$yii,$db,$p,$payload,$json,$date):void {
        $expected=$builder->build(96,$date);assertSameValue(true,count($expected['objects'][0]['entitlements'])>0,'real canonical entitlement reaches freshness');$tx=$yii->beginTransaction();$old=$yii->createCommand("SELECT regnumber FROM {$p}fm_maintable WHERE id=4512")->queryScalar();
        $yii->createCommand("UPDATE {$p}fm_maintable SET regnumber='UNCOMMITTED_SENTINEL' WHERE id=20001")->execute();
        $changed=$payload;$changed['fields']['stops']=['raw'=>12,'display'=>'12'];$next=json_encode($changed,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512")->execute([$next,hash('sha256',$next)]);
        try{$built=$builder->build(96,$date);assertSameValue(true,$tx->isActive,'caller tx not committed');assertSameValue('UNCOMMITTED_SENTINEL',$yii->createCommand("SELECT regnumber FROM {$p}fm_maintable WHERE id=20001")->queryScalar(),'caller uncommitted write survives');assertSameValue(false,$expected['objects'][0]['fundCents']===$built['objects'][0]['fundCents'],'fresh capture not caller stale RR view');try{$builder->assertCurrent($expected,'STALE_CALCULATION',true);throw new TestFailure('stale canonical facts accepted');}catch(DomainException$e){assertSameValue('STALE_CALCULATION',$e->getMessage(),'freshness observes commit after caller snapshot');}try{$builder->build(95,$date);throw new TestFailure('forbidden actor accepted');}catch(DomainException$e){assertSameValue('FORBIDDEN',$e->getMessage(),'authorization preserved');}assertSameValue(true,$tx->isActive,'failed capture leaves caller tx active');}finally{if($tx->isActive)$tx->rollBack();$db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512")->execute([$json,hash('sha256',$json)]);}
        assertSameValue('PERF-1',$db->query("SELECT regnumber FROM {$p}fm_maintable WHERE id=20001")->fetch_column(),'caller rollback retained');
    });
    $check('fresh-supplement-after-caller-snapshot',function()use($builder,$yii,$db,$p,$date):void {
        $baseline=$builder->build(96,$date);$original=$db->query("SELECT employment_status,workforce_source_updated_at FROM {$p}fm2_workforce_catalog WHERE installer_tab_id=7001")->fetch_assoc();$tx=$yii->beginTransaction();$yii->createCommand("SELECT employment_status FROM {$p}fm2_workforce_catalog WHERE installer_tab_id=7001")->queryScalar();
        $db->query("UPDATE {$p}fm2_workforce_catalog SET employment_status='dismissed',workforce_source_updated_at='2026-12-19T10:00:00+03:00' WHERE installer_tab_id=7001");
        try{$reason=null;try{$builder->assertCurrent($baseline,'STALE_CALCULATION',true);}catch(DomainException$e){$reason=$e->getMessage();}assertSameValue('STALE_CALCULATION',$reason,'INTENDED_RED freshness must see committed workforce beyond caller RR view');assertSameValue(true,$tx->isActive,'freshness does not finish caller transaction');}
        finally{if($tx->isActive)$tx->rollBack();$db->prepare("UPDATE {$p}fm2_workforce_catalog SET employment_status=?,workforce_source_updated_at=? WHERE installer_tab_id=7001")->execute([$original['employment_status'],$original['workforce_source_updated_at']]);}
    });
    $check('schema-validation-not-cached-between-calls',function()use($reader,$db,$p,$date):void {
        $original=$reader->forDate($date);$db->query("ALTER TABLE {$p}fm2_equipment_reclamations DROP INDEX ix_equipment_reclamation_case");
        try{$bad=$reader->forDate($date);assertSameValue(true,in_array('RECLAMATION_EVIDENCE_INVALID',array_column($bad[0]['issues'],'code'),true),'incompatible schema remains unknown');}finally{$db->query("ALTER TABLE {$p}fm2_equipment_reclamations ADD INDEX ix_equipment_reclamation_case(installation_case_id,id)");}
        assertSameValue($original,$reader->forDate($date),'restored schema is rechecked');
    });
    echo json_encode(['objects'=>24,'nativeQueries'=>$count]),"\n";
}finally{if($native instanceof mysqli)$native->close();if($yii instanceof yii\db\Connection)$yii->close();if($h!==null)$h->close();}
if($failures){fwrite(STDERR,"REGRESSION_FAILURE\n".implode("\n",$failures)."\n");exit(1);}echo "calculation_performance_001_test: OK\n";
