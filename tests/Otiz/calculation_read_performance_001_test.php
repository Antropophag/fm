<?php
declare(strict_types=1);
// OTIZ-CALCULATION-PERFORMANCE-001 P1/P4/P5 public read/create/replay.
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/Yii2/PreopeningFixture.php';
use FMonitor2\Otiz\OtizSettlementV2;
final class CalculationReadCommand extends yii\db\Command
{
    public static array $sql=[];
    protected function queryInternal($method,$fetchMode=null){self::$sql[]=$this->getSql();return parent::queryInternal($method,$fetchMode);}
}
$h=null;$yii=null;$failures=[];
$check=static function(string$name,callable$test)use(&$failures):void{try{$test();echo "PASS $name\n";}catch(TestFailure$e){$failures[]=$name.': '.$e->getMessage();}};
try{
    $h=new PreopeningFixture(dirname(__DIR__,2));$p=$h->p;$db=$h->db;$env=$h->environment();$clock=static fn()=>'2026-12-20T12:00:00+03:00';
    $yii=new yii\db\Connection(['dsn'=>'mysql:host='.$env['FMONITOR_DB_HOST'].';port='.$env['FMONITOR_DB_PORT'].';dbname='.$h->database,'username'=>$env['FMONITOR_DB_USER'],'password'=>$env['FMONITOR_DB_PASSWORD'],'charset'=>'utf8mb4','commandClass'=>CalculationReadCommand::class]);$yii->open();
    $owner=new OtizSettlementV2($yii,$p,$clock,static fn()=>'allow',$p);$recipients=[];
    for($i=0;$i<30;$i++)$recipients[]=['employeeId'=>'E'.$i,'tabNumber'=>'E'.$i,'name'=>'Synthetic '.$i,'weight'=>1,'employment'=>'dismissed'];
    $input=['reportDate'=>'2026-12-20','recipientPolicyVersion'=>'reserved-shares-v1','objects'=>[['objectId'=>4512,'regnumber'=>'PERF','fundCents'=>3000000,'kssBp'=>10000,'entitlements'=>[['sourceKind'=>'fixture','sourceId'=>'perf-reserve','sourceRevision'=>'1','kind'=>'progress','recognitionDate'=>'2026-12-20','grossCents'=>3000000]],'recipients'=>$recipients]]];
    $op='90000000-0000-4000-8000-000000000001';CalculationReadCommand::$sql=[];$created=$owner->createDraft(96,$input,$op);$createQueries=CalculationReadCommand::$sql;$id=$created['calculationId'];
    $check('compact-draft',static function()use($db,$p,$id,$owner,$yii):void{
        $dir=realpath(sys_get_temp_dir()).'/draft-'.bin2hex(random_bytes(8));mkdir($dir,0700);
        $old=[];foreach(['FMONITOR_OTIZ_DISPLAY_DIR','FMONITOR_OTIZ_DISPLAY_KEY','FMONITOR_OTIZ_HISTORY_CONTROL'] as $name)$old[$name]=getenv($name);
        putenv('FMONITOR_OTIZ_HISTORY_CONTROL');putenv('FMONITOR_OTIZ_DISPLAY_DIR='.$dir);putenv('FMONITOR_OTIZ_DISPLAY_KEY='.bin2hex(random_bytes(32)));
        try{
            $bytes=$db->query("SELECT projection_json FROM {$p}fm2_otiz_calculation_revisions WHERE id=$id")->fetch_column();
            $data=json_decode($bytes,true);$data['objects'][0]['sourceEvidence']=[str_repeat('x',1100000)];
            $db->prepare("INSERT INTO {$p}fm2_otiz_calculation_revisions (revision,status,report_date,actor_user_id,input_json,projection_json,created_at,updated_at) SELECT revision,status,report_date,actor_user_id,input_json,?,created_at,updated_at FROM {$p}fm2_otiz_calculation_revisions WHERE id=?")->execute([json_encode($data),$id]);
            $copy=(int)$db->insert_id;
            $db->query("UPDATE {$p}fm2_otiz_calculation_revisions SET input_json=JSON_SET(input_json,'$.reserveRelease',NULL) WHERE id=$copy");
            $full=$owner->read($copy);$expected=$full;
            unset($expected['objects'][0]['sourceEvidence'],$expected['objects'][0]['entitlements']);
            $index=FMonitor2\Otiz\OtizDisplayProjection::configured()->draft();
            $db->query("INSERT INTO {$p}fm2_otiz_calculation_revisions (revision,status,report_date,actor_user_id,input_json,projection_json,created_at,updated_at) SELECT revision,status,report_date,actor_user_id,input_json,projection_json,created_at,updated_at FROM {$p}fm2_otiz_calculation_revisions WHERE id=$copy");
            $latest=(int)$db->insert_id;
            $tmp=$dir.'/otiz-draft-v1.idx.building';file_put_contents($tmp,'abandoned');
            $lock=fopen($dir,'rb');flock($lock,LOCK_EX);
            $index->prepare($yii,$p);
            assertSameValue('abandoned',file_get_contents($tmp),'second writer cannot remove staging');
            fclose($lock);
            $index->prepare($yii,$p);CalculationReadCommand::$sql=[];
            assertSameValue(false,file_exists($tmp),'abandoned staging removed');
            assertSameValue(true,$expected===$owner->readCard($copy),'second draft uses compact copy with original hash');
            assertSameValue(false,str_contains(CalculationReadCommand::$sql[0],'JSON_VALID'),'validated input bound by digest');
            assertSameValue(false,isset($owner->readCard($latest)['objects'][0]['sourceEvidence']),'latest draft also accelerated');
            $db->query("UPDATE {$p}fm2_otiz_calculation_revisions SET input_json='broken' WHERE id=$latest");
            try {
                $owner->readCard($latest);
                throw new TestFailure('invalid input at unchanged revision must not hit');
            } catch (JsonException) {}
            $index->prepare($yii,$p);
            assertSameValue(1,count(glob($dir.'/otiz-draft-v2-*.idx')),'invalidated copy removed');
            $lookup=CalculationReadCommand::$sql[0];
            assertSameValue(true,str_contains($lookup,'d.draft_proof'),'same-row draft proof');
            $plan=$db->query('EXPLAIN '.str_replace(':id',(string)$copy,$lookup))->fetch_all(MYSQLI_ASSOC);
            $proof=array_column($plan,null,'table')['d'];
            assertSameValue('otiz_draft_proof',$proof['key'],'uses proof index');
            assertSameValue('ref',$proof['type'],'indexed lookup by draft id');
            assertSameValue(true,in_array('Using index',array_map('trim',explode(';',$proof['Extra'])),true),'proof alias is covered');
            assertSameValue(0,preg_match('/\b(input_json|projection_json|SHA2)\b/i',CalculationReadCommand::$sql[0]),'no large document on hits');
            assertSameValue($full,$owner->read($copy),'full read unchanged');
            $file=glob($dir.'/otiz-draft-v2-*.idx')[0];$saved=file_get_contents($file);file_put_contents($file,$saved.'!');
            assertSameValue($full,$owner->readCard($copy),'corruption falls back');file_put_contents($file,$saved);
            $prior=$db->query("SELECT register_json FROM {$p}fm2_otiz_calculation_revisions WHERE id=$copy")->fetch_column();
            $db->begin_transaction();
            try {
                $db->prepare("UPDATE {$p}fm2_otiz_calculation_revisions SET projection_json=CONCAT(' ',projection_json),register_json=? WHERE id=?")->execute([$prior,$copy]);
                assertSameValue(true,$expected===$owner->readCard($copy),'uncommitted proof invisible');
            } finally { $db->rollback(); }
            assertSameValue(true,$expected===$owner->readCard($copy),'rollback retains original copy');
            $db->prepare("UPDATE {$p}fm2_otiz_calculation_revisions SET projection_json=CONCAT(' ',projection_json),register_json=? WHERE id=?")->execute([$prior,$copy]);
            assertSameValue($owner->read($copy),$owner->readCard($copy),'changed bytes at same revision');
            // New drafts displace old copies even if their projections have identical bytes.
            $recent=[];
            for ($n=0;$n<5;$n++) {
                $db->query("INSERT INTO {$p}fm2_otiz_calculation_revisions (revision,status,report_date,actor_user_id,input_json,projection_json,created_at,updated_at) SELECT revision,status,report_date,actor_user_id,input_json,projection_json,created_at,updated_at FROM {$p}fm2_otiz_calculation_revisions WHERE id=$copy");
                $recent[]=(int)$db->insert_id;
            }
            file_put_contents($dir.'/otiz-draft-v1.idx','obsolete');
            $index->prepare($yii,$p);
            assertSameValue(5,count(glob($dir.'/otiz-draft-v2-*.idx')),'bounded draft window');
            assertSameValue(false,file_exists($file)||file_exists($dir.'/otiz-draft-v1.idx'),'old copies evicted');
            foreach ($recent as $draftId) {
                $owner->readCard($draftId,$metrics);
                assertSameValue(1,$metrics['hit'],'each recent draft has an independent copy');
            }
            $owner->readCard($copy,$metrics);
            assertSameValue(0,$metrics['hit'],'older draft uses original path');
            foreach (glob($dir.'/otiz-draft-v2-*.idx') as $path) unlink($path);
            // Valid JSON can still be malformed as a draft or too dense to decode safely.
            $db->query("UPDATE {$p}fm2_otiz_calculation_revisions SET projection_json=JSON_OBJECT('objects',JSON_ARRAY(REPEAT('x',1100000))) WHERE id={$recent[4]}");
            $db->query("UPDATE {$p}fm2_otiz_calculation_revisions SET projection_json=CONCAT('{\"objects\":[{\"sourceEvidence\":[',REPEAT('[0],',500000),'[0]]}]}') WHERE id={$recent[3]}");
            $index->prepare($yii,$p);
            assertSameValue(3,count(glob($dir.'/otiz-draft-v2-*.idx')),'bad and over-budget drafts do not prevent other copies');
        }finally{foreach($old as $name=>$value)putenv($value===false?$name:$name.'='.$value);foreach(glob($dir.'/*') as $path)unlink($path);rmdir($dir);}
    });
    $check('projection-content-hash',static function()use($db,$p,$id,$created,$owner):void{
        $bytes=$db->query("SELECT projection_json FROM {$p}fm2_otiz_calculation_revisions WHERE id=$id")->fetch_column();
        assertSameValue(hash('sha256',$bytes),$created['contentHash'],'create hashes the exact persisted projection');
        // A historical projection need not have the same whitespace as a fresh encoding.
        $historical="\n".$bytes."\n";
        $db->prepare("INSERT INTO {$p}fm2_otiz_calculation_revisions (revision,status,report_date,actor_user_id,input_json,projection_json,created_at,updated_at) SELECT revision,status,report_date,actor_user_id,input_json,?,created_at,updated_at FROM {$p}fm2_otiz_calculation_revisions WHERE id=?")->execute([$historical,$id]);
        $copy=$owner->read((int)$db->insert_id);
        assertSameValue(hash('sha256',$historical),$copy['contentHash'],'read hashes stored bytes, not a re-encoded projection');
    });
    $check('create-no-immediate-blob-reread',static function()use($createQueries):void{$n=count(array_filter($createQueries,static fn($sql)=>preg_match('/SELECT \* FROM .*fm2_otiz_calculation_revisions.*WHERE id=/',$sql)===1));assertSameValue(0,$n,'INTENDED_RED create should reuse its computed projection');});
    $check('register-does-not-fetch-event-payloads', static function() use ($yii,$p): void {
        CalculationReadCommand::$sql=[];
        $page=(new FMonitor2\Otiz\MariaDbOtizCalculationRegister($yii,$p))->read('drafts','2026',1);
        assertSameValue(true, count($page['rows'])>0, 'nonempty register');
        assertSameValue(false, str_contains(implode("\n",CalculationReadCommand::$sql),'fm2_otiz_v2_events'), 'no per-row stop event lookup');
        assertSameValue(true, is_int($page['rows'][0]['actor_user_id']), 'register keeps numeric author');
    });
    $check('create-read-and-replay',function()use($owner,$created,$input,$op,$id):void{assertSameValue($created,$owner->read($id),'create response equals public read');$owner->deleteDraft(96,$id,1,'test replay','90000000-0000-4000-8000-000000000002');assertSameValue($created,$owner->createDraft(96,$input,$op),'old operation result remains original after deletion');$different=$input;$different['reportDate']='2026-12-19';try{$owner->createDraft(96,$different,$op);throw new TestFailure('conflicting replay accepted');}catch(DomainException$e){assertSameValue('OPERATION_CONFLICT',$e->getMessage(),'conflicting replay remains refused');}});
    $source=$owner->createDraft(96,$input,'90000000-0000-4000-8000-000000000003');$source=$owner->accept(96,$source['calculationId'],1,'90000000-0000-4000-8000-000000000004');$sourceId=$source['calculationId'];
    foreach([['E0',4512,123,'accepted'],['E0',4512,234,'accepted'],['E1',4512,345,'accepted'],['e0',4512,10000,'accepted'],['E0',99999,10000,'accepted'],['UNKNOWN',4512,10000,'accepted'],['E0',4512,10000,'cancelled'],['E0',4512,10000,'draft']]as[$employee,$object,$amount,$status]){
        $h->insert($p.'fm2_otiz_calculation_revisions',['revision'=>1,'status'=>$status,'report_date'=>'2026-12-20','actor_user_id'=>96,'input_json'=>json_encode(['reserveRelease'=>['sourceCalculationId'=>$sourceId,'objectId'=>$object,'sourceEmployeeId'=>$employee]],JSON_THROW_ON_ERROR),'projection_json'=>json_encode(['objects'=>[],'recipients'=>[],'totalCents'=>$amount],JSON_THROW_ON_ERROR),'created_at'=>$clock(),'updated_at'=>$clock()]);
    }
    CalculationReadCommand::$sql=[];$read=$owner->read($sourceId);$queries=CalculationReadCommand::$sql;
    $check('reserve-consumption-equivalence',static function()use($read):void{assertSameValue(3000000,$read['reservedCents'],'saved reserve');assertSameValue(3000000-123-234-345,$read['remainingReservedCents'],'only exact source/object/employee accepted releases consumed');assertSameValue(30,count($read['recipients']),'all reserved recipients retained');});
    $check('bounded-reserve-read',static function()use($queries):void{assertSameValue(true,count($queries)<=9,'INTENDED_RED reserved read query count '.count($queries).' exceeds9');});
    echo json_encode(['reserveRecipients'=>30,'readQueries'=>count($queries)]),"\n";
}finally{if($yii instanceof yii\db\Connection)$yii->close();if($h!==null)$h->close();}
if($failures){fwrite(STDERR,"REGRESSION_FAILURE\n".implode("\n",$failures)."\n");exit(1);}echo "calculation_read_performance_001_test: OK\n";
