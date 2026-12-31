<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';
use FMonitor2\Otiz\{OtizSettlementV2,OtizSettlementV2DraftBuilder,MariaDbOtizSettlementV2Access};
final class AdmissionDisplayCommand extends yii\db\Command
{
    public static int $reads = 0, $historyReads = 0;
    public static ?Closure $beforeHistory = null;
    public static int $snapshotRows = 0, $fullReads = 0;
    public static bool $truncateDigest = false, $failPaid = false;
    public static array $lockedOperationColumns = [];
    protected function queryInternal($method, $fetchMode = null)
    {
        ++self::$reads;
        if (self::$failPaid && str_contains($this->getSql(),'fm2_otiz_payment_allocations')) {
            throw new RuntimeException('financial proof unavailable');
        }
        if (str_contains($this->getSql(), 'fm2_checklist_operations`')) {
            ++self::$historyReads;
            if (str_contains($this->getSql(), 'GROUP_CONCAT(UNHEX(SHA2')) {
                if (self::$truncateDigest) $this->db->createCommand('SET SESSION group_concat_max_len=32')->execute();
            } else {
                ++self::$fullReads;
            }
            $hook = self::$beforeHistory;
            self::$beforeHistory = null;
            if ($hook) $hook();
        }
        $result = parent::queryInternal($method, $fetchMode);
        if (str_contains($this->getSql(), 'fm2_checklist_operations`') && str_contains($this->getSql(), 'FOR UPDATE') && isset($result[0])) {
            self::$lockedOperationColumns = array_keys($result[0]);
        }
        if (str_contains($this->getSql(), 'fm2_checklist_template_snapshots`') && is_array($result)) {
            self::$snapshotRows += count($result);
        }
        return $result;
    }
}
$fixture=null;$yii=null;
try {
    $fixture=new InspectionFixture(dirname(__DIR__,2));$fixture->open();\FMonitor2\Tests\Support\OtizContractFixture::seed($fixture->http,30);$http=$fixture->http;$db=$http->db;$p=$http->p;
    $db->query("INSERT INTO {$p}fm2_pilot_role_permissions(role_id,permission)VALUES(7,'otiz.manage')");
    $card=json_decode($db->query("SELECT payload_json FROM {$p}fm2_pilot_object_details WHERE object_id=4512")->fetch_column(),true,flags:JSON_THROW_ON_ERROR);
    $card['fields']=array_replace($card['fields'],['floors'=>['raw'=>'9'],'weight'=>['raw'=>'630'],'lift_type'=>['raw'=>'1','display'=>'Пассажирский'],'pitmaterial'=>['raw'=>'41','display'=>'41']]);
    $json=json_encode($card,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512")->execute([$json,hash('sha256',$json)]);
    $db->query("UPDATE {$p}fm_maintable SET plan_finish_date='2026-10-01' WHERE id=4512");
    $csrf=InspectionFixture::csrf($fixture->page());$sequence=20000;$revision=0;
    $send=static function(int$item,array$tabs=[7001,7002],string$type='item_completed')use($fixture,$csrf,&$sequence,&$revision):array{
        $o=InspectionFixture::operation($sequence++,$revision,$item);$o['type']=$type;$o['deviceTime']='2026-09-03T10:00:00+03:00';$o['installerTabIds']=$tabs;$o['sectionId']=$item>=37?2:1;
        $result=InspectionFixture::result($fixture->send($o,$csrf),200,'accepted');$revision=$result['revision'];return$o;
    };
    foreach([28,29,30,31,32,33,34,35,36]as$item)$send($item);
    $env=$http->environment();$yii=new yii\db\Connection(['commandClass'=>AdmissionDisplayCommand::class,'dsn'=>'mysql:host='.$env['FMONITOR_DB_HOST'].';port='.$env['FMONITOR_DB_PORT'].';dbname='.$http->database,'username'=>$env['FMONITOR_DB_USER'],'password'=>$env['FMONITOR_DB_PASSWORD'],'charset'=>'utf8mb4']);$yii->open();
    $clock=static fn()=>(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->modify('+1 day')->format(DATE_ATOM);$access=new MariaDbOtizSettlementV2Access($yii,$p);$builder=new OtizSettlementV2DraftBuilder($yii,$p,$p,$clock);$owner=new OtizSettlementV2($yii,$p,$clock,fn(int$o,string$phase)=>$access->admission($o),$p);
    $uuidCounter=30000;$uuid=static function()use(&$uuidCounter):string{return sprintf('dddddddd-dddd-4ddd-8ddd-%012d',$uuidCounter++);};
    $denied=static function(string$reason,callable$f):void{try{$f();throw new TestFailure('Expected '.$reason);}catch(DomainException$e){assertSameValue($reason,$e->getMessage(),'exact rejection');}};
    assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_otiz_admission_events")->fetch_column(),'fixture has no seeded external allow');
    $native=$access->admission(4512);
    assertSameValue([
        'installation_case_id', 'accepted_revision', 'client_operation_id', 'item_id', 'operation_type',
        'payload_json', 'server_received_at', 'template_snapshot_id', 'template_snapshot_version', 'template_content_sha256',
    ], AdmissionDisplayCommand::$lockedOperationColumns, 'locked read returns only the evidence used by the evaluator');
    $compareDisplay=static function()use($access):void{
        $display=$access->displayAdmissions([4512,999999,4512]);
        assertSameValue(2,count($display),'deduplicate page objects');
        foreach([4512,999999]as$id) assertSameValue($access->admission($id),$display[$id],'display matches locked proof '.$id);
    };
    $compareDisplay();
    AdmissionDisplayCommand::$reads=0;
    $many=$access->displayAdmissions(array_merge([4512],range(900001,900200)));
    assertSameValue(201,count($many),'all three chunks represented');
    assertSameValue($native,$many[4512],'native admission still included');
    assertSameValue(true,AdmissionDisplayCommand::$reads<=16,'bounded queries for a real case and 200 missing cases');
    assertSameValue('allow',$native['decision'],'real original/application/checklist evidence supplies native admission without an external producer');
    assertSameValue('unknown',$access->admission(999999)['decision'],'missing case never allowed');
    $input=$builder->build(73,'2026-09-10');assertSameValue(9750000,array_sum(array_column($input['objects'][0]['entitlements'],'grossCents')),'independent 650000-ruble norm times 15 percent');
    $created=$http->form('/pilot/otiz/calculations',['_csrf'=>$http->token($fixture->cookies),'reportDate'=>'2026-09-10','operationId'=>$uuid()],$fixture->cookies);
    assertSameValue(303,$created['status'],'real HTTP creates nonempty draft');preg_match('#/calculations/(\d+)#',$created['headers']['location'][0],$match);$id=(int)($match[1]??0);assertSameValue(true,$id>0,'draft route returns its identity');
    $draft=$owner->read($id);assertSameValue([9750000,1,2],[$draft['totalCents'],count($draft['objects']),count($draft['recipients'])],'actual draft includes the proven work and both people');
    $accepted=$http->form('/pilot/otiz/calculations/'.$id.'/accept',['_csrf'=>$http->token($fixture->cookies),'expectedRevision'=>$draft['revision'],'operationId'=>$uuid()],$fixture->cookies);assertSameValue(303,$accepted['status'],'real HTTP accepts native-proven draft');
    $accepted=$owner->read($id);assertSameValue('accepted',$accepted['status'],'accepted state persisted');$owner->assertPaymentExportAllowed(73,$id);
    $send(37,[7001]);assertSameValue($native['sourceRevision'],$access->admission(4512)['sourceRevision'],'ordinary new same-crew work keeps admission revision stable');$owner->assertPaymentExportAllowed(73,$id);
    assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_otiz_admission_events")->fetch_column(),'native read fabricated no producer event');
    $emptyBefore=(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_otiz_calculation_revisions")->fetch_column();
    $denied('EMPTY_CALCULATION',fn()=>$owner->createDraft(73,['reportDate'=>'2026-09-10','objects'=>[]],$uuid()));
    assertSameValue($emptyBefore,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_otiz_calculation_revisions")->fetch_column(),'no empty financial document created');
    $application=$db->query("SELECT * FROM {$p}fm2_assignment_order_applications WHERE object_id=4512 ORDER BY application_sequence DESC LIMIT 1")->fetch_assoc();
    $appId=(int)$application['application_id'];$caseId=(int)$application['installation_case_id'];
    // A changed case or revision must not reuse a decision made for the old evidence.
    $db->query("UPDATE {$p}fm2_installation_cases SET legacy_installation_object_id=999999 WHERE id=$caseId");
    $compareDisplay();
    assertSameValue('NATIVE_CASE_UNPROVEN', $access->displayAdmissions([4512])[4512]['reasonCode'], 'old object no longer owns the case');
    $db->query("UPDATE {$p}fm2_installation_cases SET legacy_installation_object_id=4512,process_state='completed' WHERE id=$caseId");
    $compareDisplay();
    $db->query("UPDATE {$p}fm2_installation_cases SET process_state='working' WHERE id=$caseId");
    $db->query("UPDATE {$p}fm2_checklist_revisions SET revision_no=1 WHERE installation_case_id=$caseId");
    $compareDisplay();
    assertSameValue('unknown', $access->displayAdmissions([4512])[4512]['decision'], 'revision behind operations fails closed');
    $db->query("UPDATE {$p}fm2_checklist_revisions SET revision_no=$revision WHERE installation_case_id=$caseId");
    $snapshot=$yii->beginTransaction();$yii->createCommand("SELECT COUNT(*) FROM `{$p}fm2_assignment_order_applications`")->queryScalar();
    $db->query("UPDATE {$p}fm2_assignment_order_applications SET original_revision_id='missing-original-proof' WHERE application_id={$appId}");
    assertSameValue('unknown',$access->admission(4512)['decision'],'applied row without accepted original proof is not allow');
    $snapshot->rollBack();
    AdmissionDisplayCommand::$historyReads = 0;
    assertSameValue($access->admission(4512), $access->displayAdmissions([4512])[4512], 'missing original in a new snapshot');
    assertSameValue(0, AdmissionDisplayCommand::$historyReads, 'missing original rejects before operations on both paths');
    $db->prepare("UPDATE {$p}fm2_assignment_order_applications SET original_revision_id=? WHERE application_id=?")->execute([$application['original_revision_id'],$appId]);
    $template=$db->query("SELECT t.* FROM {$p}fm2_checklist_template_snapshots t JOIN {$p}fm2_checklist_template_associations a ON a.template_snapshot_id=t.id WHERE a.subject_kind='operational_case' AND a.subject_id='{$caseId}'")->fetch_assoc();
    $compareDisplay();
    $beforeChange = $access->admission(4512);
    $lastOperation = $db->query("SELECT client_operation_id FROM {$p}fm2_checklist_operations
        WHERE installation_case_id=$caseId AND item_id=37 ORDER BY id DESC LIMIT 1")->fetch_column();
    $changeInstaller = static function (int $tab) use ($db, $p, $lastOperation): void {
        $statement = $db->prepare("UPDATE {$p}fm2_checklist_operation_installers SET installer_tab_id=? WHERE client_operation_id=?");
        $statement->execute([$tab, $lastOperation]);
        assertSameValue(1, $statement->affected_rows, 'fixture changes the unread attribution');
    };
    $directory = realpath(sys_get_temp_dir()).'/otiz-proof-'.bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    putenv('FMONITOR_OTIZ_DISPLAY_DIR='.$directory);
    putenv('FMONITOR_OTIZ_DISPLAY_KEY='.bin2hex(random_bytes(32)));
    $projection = FMonitor2\Otiz\OtizDisplayProjection::configured();
    $build = new FMonitor2\Otiz\MariaDbOtizDisplayPreparation($yii, $p);
    $published = $build->run($projection);
    $processed = $build->processed();
    assertSameValue(true, $processed >= $published && $published > 0, 'count objects separately from published entries');
    $cli = proc_open([PHP_BINARY, dirname(__DIR__,2).'/bin/yii', 'otiz-display/prepare', '--interactive=0'],
        [0=>['file','/dev/null','r'], 1=>['pipe','w'], 2=>['file','/dev/null','w'], 3=>['pipe','w']], $pipes, null,
        array_replace($env, ['FMONITOR_OTIZ_DISPLAY_DIR'=>$directory, 'FMONITOR_OTIZ_DISPLAY_KEY'=>getenv('FMONITOR_OTIZ_DISPLAY_KEY'),
            'FMONITOR_OTIZ_DISPLAY_REPORT'=>'1']));
    assertSameValue($published."\n", stream_get_contents($pipes[1]), 'CLI stdout remains a single count');
    assertSameValue(1, preg_match('/\A'.$processed.' '.$published.' \d+\n\z/', stream_get_contents($pipes[3])), 'private numeric build report');
    fclose($pipes[1]); fclose($pipes[3]);
    assertSameValue(0, proc_close($cli), 'reported preparation succeeds');
    // The fingerprint includes the timezone; this fixture need not share Yii CLI's timezone.
    assertSameValue($published, $build->run($projection), 'rebuild in the reader runtime');
    assertSameValue($processed, $build->processed(), 'processed count is per run');
    assertSameValue($beforeChange, $projection->read([4512])[4512]['result'], 'operator built an exact result');
    $file = $directory.'/otiz-display-v2.idx';
    $bytes = file_get_contents($file);
    $entry = $projection->read([4512])[4512];
    file_put_contents($file.'.building', 'interrupted build');
    assertSameValue($entry, $projection->read([4512])[4512], 'interrupted preparation never affects a reader');
    $count = $projection->publish(static function () use ($entry): Generator {
        for ($i = 1; $i <= 50000; ++$i) {
            $entry['key'] = hash('sha256', (string)$i);
            yield $i => $entry;
        }
    });
    assertSameValue(50000, $count, 'twice the ten-year planning volume');
    assertSameValue(false, file_exists($file.'.building'), 'next publication reclaimed interrupted build');
    $page = $projection->read([50000, 25000, 25001, 25002, 1, 50001]);
    assertSameValue([50000, 25000, 25001, 25002, 1], array_keys($page), 'adjacent and reversed IDs return only requested rows');
    foreach ($page as $key => $record) assertSameValue(hash('sha256', (string)$key), $record['key'], 'record identity');
    try {
        $projection->publish(static function () use ($entry): Generator {
            yield 2 => $entry;
            yield 1 => $entry;
        });
        throw new TestFailure('unsorted index published');
    } catch (RuntimeException $error) {
        assertSameValue('OTIZ_DISPLAY_PUBLICATION_FAILED', $error->getMessage(), 'unsorted index rejected');
    }
    assertSameValue($page, $projection->read(array_keys($page)), 'failed publication leaves the previous index intact');
    file_put_contents($file, $bytes);
    AdmissionDisplayCommand::$fullReads = 0;
    $metricsLog = $directory.'/metrics.log';
    ini_set('error_log', $metricsLog);
    $expectRead = static function (string $counts) use ($metricsLog): void {
        $log = file_get_contents($metricsLog);
        assertSameValue(1, substr_count($log, 'OTIZ_DISPLAY_READ'), 'one aggregate per call');
        assertSameValue(1, preg_match('/OTIZ_DISPLAY_READ '.preg_quote($counts, '/').' verify_ms=\d+ recompute_ms=\d+ total_ms=\d+\n\z/', $log), 'only fixed counters and timings');
        file_put_contents($metricsLog, '');
    };
    AdmissionDisplayCommand::$beforeHistory = static fn() => $changeInstaller(7002);
    assertSameValue($beforeChange, $access->displayAdmissions([4512])[4512], 'one committed snapshot across evidence and history');
    $expectRead('requested=1 external=0 skipped=0 index_readable=1 hits=1 misses=0 missing=0 unverified=0 changed=0');
    assertSameValue(null, AdmissionDisplayCommand::$beforeHistory, 'concurrent commit ran before history');
    assertSameValue(0, AdmissionDisplayCommand::$fullReads, 'matching snapshot reads only the digest');
    assertSameValue('unknown', $access->displayAdmissions([4512])[4512]['decision'], 'next snapshot sees installer and payload disagree');
    $expectRead('requested=1 external=0 skipped=0 index_readable=1 hits=0 misses=1 missing=0 unverified=0 changed=1');
    assertSameValue(2, AdmissionDisplayCommand::$fullReads, 'changed attribution alone invalidates the signed result');
    $compareDisplay();
    $changeInstaller(7001);
    assertSameValue($beforeChange, $access->displayAdmissions([4512])[4512], 'repair restores the original decision');
    assertSameValue($bytes, file_get_contents($file), 'display never publishes');
    file_put_contents($metricsLog, '');
    AdmissionDisplayCommand::$truncateDigest = true;
    AdmissionDisplayCommand::$fullReads = 0;
    assertSameValue($beforeChange, $access->displayAdmissions([4512])[4512], 'truncated digest falls back');
    assertSameValue(2, AdmissionDisplayCommand::$fullReads, 'truncation cannot be an index hit');
    $expectRead('requested=1 external=0 skipped=0 index_readable=1 hits=0 misses=1 missing=0 unverified=1 changed=0');
    AdmissionDisplayCommand::$truncateDigest = false;
    $damaged = $bytes;
    $damaged[20] = chr(ord($damaged[20]) ^ 1);
    file_put_contents($file, $damaged);
    assertSameValue([], $projection->read([4512]), 'signature mismatch discards the index');
    $compareDisplay();
    $expectRead('requested=2 external=0 skipped=1 index_readable=0 hits=0 misses=1 missing=1 unverified=0 changed=0');
    file_put_contents($file, $bytes);
    $access->displayAdmissions(array_merge([4512,4512], range(900001,900250)));
    $expectRead('requested=251 external=0 skipped=250 index_readable=1 hits=1 misses=0 missing=0 unverified=0 changed=0');
    $db->prepare("UPDATE {$p}fm2_checklist_template_snapshots SET payload_json=? WHERE id=?")->execute([$template['payload_json'].' ',$template['id']]);
    AdmissionDisplayCommand::$historyReads = 0;
    $displayAfterChange = $access->displayAdmissions([4512])[4512];
    assertSameValue('NATIVE_TEMPLATE_UNPROVEN', $displayAfterChange['reasonCode'], 'new snapshot rechecks changed bytes');
    assertSameValue(0, AdmissionDisplayCommand::$historyReads, 'invalid template does not fetch any history');
    $compareDisplay();
    assertSameValue('unknown',$access->admission(4512)['decision'],'invalid template digest never becomes permission');
    $db->prepare("UPDATE {$p}fm2_checklist_template_snapshots SET payload_json=? WHERE id=?")->execute([$template['payload_json'],$template['id']]);
    $send(38,[7001]);
    $appendCorrection=static function(?int$tab)use($db,$http,$p,$caseId,$uuid,&$revision):string{
        // Adversarial immutable historical record; repair below uses the real public correction command.
        $row=$db->query("SELECT * FROM {$p}fm2_checklist_operations WHERE installation_case_id={$caseId} AND operation_type='item_completed' ORDER BY id DESC LIMIT 1")->fetch_assoc();
        unset($row['id']);$op=$uuid();$row['client_operation_id']=$op;$row['operation_type']='item_installers_changed';$row['item_id']=38;$row['section_id']=2;$row['base_revision']=$revision;$row['accepted_revision']=++$revision;$row['payload_json']=json_encode(['installerTabIds'=>[$tab??7001]],JSON_THROW_ON_ERROR);$http->insert($p.'fm2_checklist_operations',$row);
        if($tab!==null){$installer=$db->query("SELECT * FROM {$p}fm2_checklist_operation_installers WHERE installer_tab_id='7001' LIMIT 1")->fetch_assoc();$installer['client_operation_id']=$op;$installer['installer_tab_id']=(string)$tab;$installer['assignment_source']='correction';$http->insert($p.'fm2_checklist_operation_installers',$installer);}
        $db->query("UPDATE {$p}fm2_checklist_revisions SET revision_no={$revision} WHERE installation_case_id={$caseId}");return$op;
    };
    $bad=$appendCorrection(9999);assertSameValue('blocked',$access->admission(4512)['decision'],'actual undocumented active installer blocks whole object');
    $denied('COMPOSITION_MISMATCH',fn()=>$owner->markPaid(73,$id,$accepted['revision'],'2026-09-10',$uuid()));
    assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_otiz_payment_facts")->fetch_column(),'native mismatch writes no payment');
    $send(38,[7001],'item_installers_changed');$resolved=$access->admission(4512);assertSameValue('allow',$resolved['decision'],'real corrective operation restores provable composition');assertSameValue(false,$native['sourceRevision']===$resolved['sourceRevision'],'append-only contradictory history permanently changes admission frontier');
    assertSameValue(1,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_checklist_operations WHERE client_operation_id='{$bad}'")->fetch_column(),'repair retains contradictory history');
    $denied('SNAPSHOT_REPLACEMENT_REQUIRED',fn()=>$owner->assertPaymentExportAllowed(73,$id));
    $missing=$appendCorrection(null);$compareDisplay();assertSameValue('unknown',$access->admission(4512)['decision'],'missing active attribution fails closed');
    $denied('ADMISSION_UNKNOWN',fn()=>$owner->markPaid(73,$id,$accepted['revision'],'2026-09-10',$uuid()));
    $send(38,[7001],'item_installers_changed');$restored=$access->admission(4512);assertSameValue('allow',$restored['decision'],'new valid correction repairs active unknown while retaining old evidence');assertSameValue(false,$resolved['sourceRevision']===$restored['sourceRevision'],'unknown history also changes the frontier');
    $replacement=$owner->createReplacementDraft(73,$id,$accepted['revision'],$builder->buildReplacement(73,'2026-09-10',$id),'Обновлён подтверждённый состав',$uuid());$replacement=$owner->accept(73,$replacement['calculationId'],$replacement['revision'],$uuid());
    assertSameValue(13650000,$replacement['totalCents'],'replacement includes the same15 percent plus independently confirmed6 percent, once');
    $postAdmission=static function(string$decision,int$expected=200)use($http,$fixture,$application,$uuid):void{
        $r=$http->form('/pilot/otiz/admission',['_csrf'=>$http->token($fixture->cookies),'operationId'=>$uuid(),'incidentId'=>'external-real-incident','objectId'=>'4512','sourceRevision'=>'external-'.$decision,'decision'=>$decision,'reasonCode'=>$decision==='blocked'?'COMPOSITION_MISMATCH':'','acceptedOriginalId'=>$application['original_revision_id'],'applicationId'=>$application['application_id'],'effectiveAttributionRevision'=>$application['composition_sha256']],$fixture->cookies);assertSameValue($expected,$r['status'],'real producer HTTP checks exact explicit permission');
    };
    $postAdmission('blocked',403);assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_otiz_admission_events")->fetch_column(),'ungranted actor cannot publish admission');
    $db->query("INSERT INTO {$p}fm2_pilot_role_permissions(role_id,permission)VALUES(7,'composition_mismatch.produce')");
    $db->query("INSERT INTO {$p}fm2_otiz_admission_inputs(object_id,source_revision,decision,reason_code,observed_at,incident_id)
        VALUES(4512,'external-input','allow',NULL,'2026-09-10T00:00:00+03:00',NULL)");
    $compareDisplay();
    file_put_contents($metricsLog, '');
    assertSameValue('external-input', $access->displayAdmissions([4512])[4512]['sourceRevision'], 'input precedes native proof');
    $expectRead('requested=1 external=1 skipped=0 index_readable=1 hits=0 misses=0 missing=0 unverified=0 changed=0');
    $postAdmission('blocked');$compareDisplay();assertSameValue('blocked',$access->admission(4512)['decision'],'external incident overrides valid native proof');$denied('COMPOSITION_MISMATCH',fn()=>$owner->markPaid(73,$replacement['calculationId'],$replacement['revision'],'2026-09-10',$uuid()));
    $postAdmission('allow');$denied('SNAPSHOT_REPLACEMENT_REQUIRED',fn()=>$owner->assertPaymentExportAllowed(73,$replacement['calculationId']));
    $final=$owner->createReplacementDraft(73,$replacement['calculationId'],$replacement['revision'],$builder->buildReplacement(73,'2026-09-10',$replacement['calculationId']),'Урегулировано внешнее несоответствие',$uuid());$final=$owner->accept(73,$final['calculationId'],$final['revision'],$uuid());
    $paid=$owner->markPaid(73,$final['calculationId'],$final['revision'],'2026-09-10',$uuid());assertSameValue(13650000,$paid['paidCents'],'exact proven replacement is payable through unchanged owner');
    assertSameValue(1,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_otiz_payment_facts")->fetch_column(),'only the explicit successful payment exists');
    // Reconstructed paid work must be bound to the exact active claim, not just a source label.
    $proof=new FMonitor2\Otiz\MariaDbNativeOtizAdmission($yii,$p);
    $source="case-$caseId-item-28";
    $operation=$db->query("SELECT client_operation_id FROM {$p}fm2_checklist_operations WHERE item_id=28 ORDER BY accepted_revision DESC LIMIT 1")->fetch_column();
    $db->prepare("UPDATE {$p}fm2_checklist_operation_installers SET assignment_source='payroll_historical_reconstruction' WHERE client_operation_id=?")->execute([$operation]);
    assertSameValue('unknown',$proof->read(4512)['decision'],'source label alone proves nothing');
    $reader=new FMonitor2\Otiz\MariaDbNativePremiumInputs($db,$p,$p,$clock);
    $works=$reader->forDate('2026-09-10')[0]['sourceEvidence']['progress']['works'];
    $hash=array_column($works,'sourceRevision','sourceId')[$source];
    $binding=['classification'=>'OWNER_AUTHORIZED_PAYROLL_ATTRIBUTION_RECONSTRUCTION','rightKey'=>"4512|checklist|$source|progress",'sourceRevisionAfter'=>$hash];
    $db->prepare("UPDATE {$p}fm2_checklist_operations SET payload_json=JSON_SET(payload_json,'$.payrollAttributionCorrection',JSON_EXTRACT(?,'$')) WHERE client_operation_id=?")->execute([json_encode($binding),$operation]);
    assertSameValue('unknown',$proof->read(4512)['decision'],'stale claim revision');
    $db->prepare("UPDATE {$p}fm2_otiz_entitlement_claims SET source_revision=? WHERE active=1 AND source_id=?")->execute([$hash,$source]);
    assertSameValue('allow',$proof->read(4512)['decision'],'paid reconstructed item does not block the rest of the object');
    assertSameValue($proof->read(4512),$proof->display([4512])[4512],'batch proof preserves exact installer hash and paid rights');
    $snapshotProof=static fn($connection)=>new FMonitor2\Otiz\MariaDbNativeOtizAdmission($connection,$p);
    assertSameValue([], FMonitor2\Otiz\MariaDbOtizReadCapture::run($yii,static fn($c)=>
        $snapshotProof($c)->projectionRows([4512])), 'legacy index never stores reconstructed work');
    FMonitor2\InstallationProcess\InspectionHistoryVersionSchemaMigration::apply($db,$p);
    $generation=bin2hex(random_bytes(16));
    $epoch=new FMonitor2\Otiz\OtizHistoryEpoch('authoritative',$generation);
    $db->query("INSERT INTO {$p}fm2_checklist_generation VALUES (1,UNHEX('$generation'))");
    $db->query("UPDATE {$p}fm2_checklist_revisions SET history_version=1 WHERE installation_case_id=$caseId");
    $historicalIndex=FMonitor2\Otiz\MariaDbOtizReadCapture::run($yii,static fn($c)=>
        $snapshotProof($c)->projectionRows([4512],$epoch));
    assertSameValue(true,$historicalIndex[4512]['paid']??false,'signed finance dependency');
    $verifyPaid=static function(int $hits)use($proof,$yii,$historicalIndex,$epoch,$snapshotProof):void {
        $metrics=new FMonitor2\Otiz\OtizDisplayMetrics();
        $result=FMonitor2\Otiz\MariaDbOtizReadCapture::run($yii,static fn($c)=>
            $snapshotProof($c)->display([4512],$historicalIndex,$metrics,$epoch));
        assertSameValue($proof->read(4512),$result[4512],'finance-aware display matches full proof');
        assertSameValue($hits,$metrics->hits,'reuse only with current financial evidence');
    };
    $verifyPaid(1);
    AdmissionDisplayCommand::$failPaid=true;
    try {
        $failed=FMonitor2\Otiz\MariaDbOtizReadCapture::run($yii,static fn($c)=>
            $snapshotProof($c)->display([4512],$historicalIndex,null,$epoch));
        assertSameValue('unknown',$failed[4512]['decision'],'unavailable payment proof cannot reuse allow');
    } finally { AdmissionDisplayCommand::$failPaid=false; }
    // A concurrent claim change must not split the history and payment proof across snapshots.
    $beforeDeactivation = $proof->read(4512);
    AdmissionDisplayCommand::$beforeHistory = static function () use ($db, $p, $source): void {
        $db->prepare("UPDATE {$p}fm2_otiz_entitlement_claims SET active=0 WHERE source_id=?")->execute([$source]);
    };
    $captured = FMonitor2\Otiz\MariaDbOtizReadCapture::run($yii, static fn(yii\db\Connection $connection) =>
        (new FMonitor2\Otiz\MariaDbNativeOtizAdmission($connection, $p))->display([4512]));
    assertSameValue(null, AdmissionDisplayCommand::$beforeHistory, 'claim deactivation committed during the read');
    assertSameValue($beforeDeactivation, $captured[4512], 'open snapshot retains the previously paid claim');
    $verifyPaid(0);
    assertSameValue('unknown', $proof->display([4512])[4512]['decision'], 'inactive claim no longer proves reconstruction');
    assertSameValue($proof->read(4512), $proof->display([4512])[4512], 'inactive claim is checked on both paths');
    $db->prepare("UPDATE {$p}fm2_otiz_entitlement_claims SET active=1 WHERE source_id=? AND source_revision=?")->execute([$source,$hash]);
    $verifyPaid(1);
    assertSameValue('allow', $proof->display([4512])[4512]['decision'], 'restored claim is visible');
    $db->begin_transaction();
    try {
        $db->query("UPDATE {$p}fm2_otiz_payment_allocations SET amount_cents=amount_cents-1");
        assertSameValue($beforeDeactivation, $proof->display([4512])[4512], 'uncommitted allocation is invisible');
    } finally {
        $db->rollback();
    }
    assertSameValue($beforeDeactivation, $proof->display([4512])[4512], 'rolled-back allocation leaves payment proof intact');
    $db->query("UPDATE {$p}fm2_otiz_payment_allocations SET amount_cents=amount_cents-1");
    assertSameValue($proof->read(4512),$proof->display([4512])[4512],'batch proof sees incomplete payment');
    $verifyPaid(0);
    assertSameValue('unknown',$proof->read(4512)['decision'],'incomplete payment cannot prove the reconstructed attribution');
    // Different objects share the same bytes, but not their evidence or decisions.
    $fixture->queueFixtures();
    $association = $db->query("SELECT * FROM {$p}fm2_checklist_template_associations WHERE subject_kind='operational_case' AND subject_id='{$caseId}'")->fetch_assoc();
    unset($association['id']);
    foreach ([6102, 6103] as $otherCase) {
        $association['subject_id'] = (string)$otherCase;
        $http->insert($p.'fm2_checklist_template_associations', $association);
        $db->query("INSERT INTO {$p}fm2_checklist_revisions (installation_case_id,revision_no,updated_at)
            SELECT {$otherCase},revision_no,updated_at FROM {$p}fm2_checklist_revisions WHERE installation_case_id={$caseId}");
    }
    $expected = [];
    foreach ([4512, 4513, 4514] as $object) $expected[$object] = $proof->read($object);
    assertSameValue('NATIVE_COMPOSITION_UNPROVEN', $expected[4513]['reasonCode'], 'second case reached composition check');
    $loadTemplates = static fn() => (new \FMonitor2\Otiz\MariaDbOtizDisplayEvidence($yii, $p, array_keys($expected)))->templates;
    AdmissionDisplayCommand::$snapshotRows = 0;
    $templates = $loadTemplates();
    assertSameValue(1, AdmissionDisplayCommand::$snapshotRows, 'three associations transfer only one shared snapshot');
    $shared = $templates[$caseId][0]['template'];
    foreach ([6102, 6103] as $otherCase) {
        assertSameValue(true, $shared === $templates[$otherCase][0]['template'], 'one template instance per identical payload');
    }
    assertSameValue(true, $shared->definitions($template['content_sha256']) !== [], 'valid snapshot has definitions');
    assertSameValue([], $shared->definitions(str_repeat('0', 64)), 'a parsed template still checks the supplied digest');
    assertSameValue($expected, $proof->display(array_keys($expected)), 'shared template preserves separate proofs');
    $db->query("UPDATE {$p}fm2_checklist_template_associations SET template_content_sha256=REPEAT('0',64) WHERE subject_kind='operational_case' AND subject_id='6103'");
    $expected[4514] = $proof->read(4514);
    assertSameValue('NATIVE_TEMPLATE_UNPROVEN', $expected[4514]['reasonCode'], 'bad association rejected');
    assertSameValue($expected, $proof->display(array_keys($expected)), 'a valid first case cannot authorize another association');
    assertSameValue(false, $shared === $loadTemplates()[$caseId][0]['template'], 'template does not survive its batch');
    echo "native_admission_001_test: OK\n";
} finally {
    ini_restore('error_log');
    if (isset($metricsLog) && is_file($metricsLog)) unlink($metricsLog);
    if (isset($file) && is_file($file.'.building')) unlink($file.'.building');
    if (isset($file) && is_file($file)) unlink($file);
    if (isset($directory) && is_dir($directory)) rmdir($directory);
    if ($yii instanceof yii\db\Connection) $yii->close();
    if ($fixture instanceof InspectionFixture) $fixture->close();
}
