<?php
declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__,2).'/app/autoload.php';

use FMonitor2\InspectionEvidence\MariaDbLegacyChecklistSync;
use FMonitor2\InspectionEvidence\MariaDbObjectCurrentProgress;
use FMonitor2\Jobs\MariaDbLegacyChecklistScheduler;
use FMonitor2\Otiz\MariaDbNativeOtizAdmission;
use FMonitor2\Otiz\MariaDbNativePremiumInputs;

require dirname(__DIR__).'/Yii2/InspectionFixture.php';

$fixture = new InspectionFixture(dirname(__DIR__, 2));
$sourceUser = null;
try {
    $native = $fixture->http;
    $db = $native->db;
    $prefix = $native->p;
    $snapshot = $native->rows('fm2_checklist_template_snapshots')[0];
    $template = json_decode($snapshot['payload_json'],true,flags:JSON_THROW_ON_ERROR);
    $template['sections'][] = ['id'=>8,'name'=>'Документарное закрытие','items'=>[
        ['id'=>42,'name'=>'Акт ввода лифта в эксплуатацию','weight'=>15],
    ]];
    $withDocumentaryItem = json_encode($template,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $db->prepare("UPDATE {$prefix}fm2_checklist_template_snapshots SET payload_json=?,content_sha256=? WHERE id=?")
        ->execute([$withDocumentaryItem,hash('sha256',$withDocumentaryItem),$snapshot['id']]);
    $fixture->open();
    $env = $native->environment();
    $db->query("CREATE TABLE legacy_maintable (
        id BIGINT UNSIGNED PRIMARY KEY,
        ordadr_address VARCHAR(500),
        entrance VARCHAR(80),
        regnumber VARCHAR(120)
    ) ENGINE=InnoDB");
    $db->query("INSERT INTO legacy_maintable (id,ordadr_address,entrance,regnumber)
        SELECT 7778,'Другой адрес','99',CONCAT(' ',LOWER(regnumber),' ')
        FROM {$prefix}fm_maintable WHERE id=4512");
    $native->insert('legacy_maintable',[
        'id'=>4512,'ordadr_address'=>'Другой адрес','entrance'=>'1','regnumber'=>'OTHER-LIFT-4512',
    ]);
    $db->query("CREATE TABLE legacy_install_checklists_values_log (
        id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
        value_id BIGINT UNSIGNED NOT NULL,
        checklist_id BIGINT UNSIGNED NOT NULL,
        value INT NOT NULL,
        ctime DATETIME NOT NULL,
        cuser_id BIGINT UNSIGNED NOT NULL
    ) ENGINE=InnoDB");

    $event = static function (int $object, int $item, int $value, string $time) use ($db): void {
        $db->prepare('INSERT INTO legacy_install_checklists_values_log
            (value_id,checklist_id,value,ctime,cuser_id) VALUES (?,?,?,?,555)')->execute([$object,$item,$value,$time]);
    };
    $legacy = static fn(): array => [
        $db->query('SELECT * FROM legacy_maintable ORDER BY id')->fetch_all(MYSQLI_ASSOC),
        $db->query('SELECT * FROM legacy_install_checklists_values_log ORDER BY id')->fetch_all(MYSQLI_ASSOC),
    ];
    $history = static fn(): array => $native->rows('fm2_checklist_operations');
    $revision = static fn(): int => (int)($native->rows('fm2_checklist_revisions')[0]['revision_no'] ?? 0);
    $projection = static fn(): array => InspectionFixture::projection($fixture->page());
    $progress = static fn(): int => (new MariaDbObjectCurrentProgress($db,$prefix))->read([4512])[4512]['progressBp'];
    $premium = new MariaDbNativePremiumInputs($db,$prefix,null,static fn(): string=>'2026-09-11T12:00:00Z');
    $premiumBefore = $premium->forDate('2026-09-11');
    assertSameValue([4512],array_map('intval',array_column($premiumBefore,'id')),'R1 native premium reader includes the fixture case');
    try {
        $sync = new MariaDbLegacyChecklistSync($db,$db,$prefix,'legacy_');
    } catch (Error $error) {
        if ($error->getMessage() !== 'Class "'.MariaDbLegacyChecklistSync::class.'" not found') {
            throw $error;
        }
        throw new TestFailure('INTENDED_RED LEGACY-CHECKLIST-SYNC-001 R1 cannot construct the hourly import application',0,$error);
    }
    $run = static function (string $now) use ($sync,$legacy): void {
        $before = $legacy();
        $sync->sync($now);
        assertSameValue($before,$legacy(),'R3 source identity and log remain read-only');
    };

    $event(7778,28,1,'2026-09-02 00:00:00');
    $event(7778,42,1,'2026-09-10 12:00:00');
    $event(4512,36,1,'2026-09-10 12:00:00');
    $event(7778,37,1,'2026-09-01 23:59:59');
    $run('2026-09-10T10:00:00.000000Z');
    $first = $history();
    assertSameValue([28],array_map('intval',array_column($first,'item_id')),'INTENDED_RED R6 registration maps source 7778 despite different address and entrance and excludes the same-ID decoy, pre-opening marks and documentary item 42');
    assertSameValue([1,1,true,200],[$revision(),$projection()['revision'],isset($projection()['items'][28]),$progress()],'R1 checked item, revision and visible progress agree');
    $premiumAfter = $premium->forDate('2026-09-11');
    assertSameValue($premiumBefore,$premiumAfter,'R1 imported mark contributes no native premium progress, inputs, or evidence');
    $otizConnection = new yii\db\Connection([
        'dsn'=>'mysql:host='.$env['FMONITOR_DB_HOST'].';port='.$env['FMONITOR_DB_PORT'].';dbname='.$native->database,
        'username'=>$env['FMONITOR_DB_USER'],
        'password'=>$env['FMONITOR_DB_PASSWORD'],
        'charset'=>'utf8mb4',
    ]);
    try {
        $admission = (new MariaDbNativeOtizAdmission($otizConnection,$prefix))->read(4512);
        assertSameValue(['unknown','NATIVE_WORK_UNPROVEN'],[$admission['decision'],$admission['reasonCode']],
            'R1 imported-only checklist work remains unavailable for native payout admission');
    } finally {
        $otizConnection->close();
    }
    $provenance = json_decode($first[0]['payload_json'],true,flags:JSON_THROW_ON_ERROR);
    assertSameValue(['legacy_fmonitor',1,7778,0,[]],[
        $provenance['source'],$provenance['sourceEventId'],$provenance['sourceObjectId'],
        (int)$first[0]['actor_user_id'],$native->rows('fm2_checklist_operation_installers'),
    ],'R1 imported mark records source identity without employee evidence');
    $run('2026-09-10T11:00:00.000000Z');
    assertSameValue([$first,1],[$history(),$revision()],'R1 replay leaves history and revision intact');

    $db->query('CREATE TABLE legacy_empty_install_checklists_values_log LIKE legacy_install_checklists_values_log');
    $db->query('RENAME TABLE legacy_install_checklists_values_log TO legacy_backup_log,
        legacy_empty_install_checklists_values_log TO legacy_install_checklists_values_log');
    try {
        $run('2026-09-10T11:00:00.000000Z');
    } finally {
        $db->query('RENAME TABLE legacy_install_checklists_values_log TO legacy_empty_install_checklists_values_log,
            legacy_backup_log TO legacy_install_checklists_values_log');
    }
    assertSameValue([$first,1,true,200],[$history(),$revision(),isset($projection()['items'][28]),$progress()],'R3 absence does not retract a mark');

    $event(7778,28,0,'2026-09-10 14:01:00');
    $identityChecks = [
        ['missing source registration',
            "UPDATE legacy_maintable SET regnumber='' WHERE id=7778",
            "UPDATE legacy_maintable src JOIN {$prefix}fm_maintable dst ON dst.id=4512
                SET src.regnumber=dst.regnumber WHERE src.id=7778"],
        ['missing FM2 registration',
            "UPDATE {$prefix}fm_maintable SET regnumber='' WHERE id=4512",
            "UPDATE {$prefix}fm_maintable dst JOIN legacy_maintable src ON src.id=7778
                SET dst.regnumber=src.regnumber WHERE dst.id=4512"],
        ['duplicate source registration',
            'INSERT INTO legacy_maintable (id,ordadr_address,entrance,regnumber)
                SELECT 7779,"Посторонний адрес",entrance,LOWER(TRIM(regnumber)) FROM legacy_maintable WHERE id=7778',
            'DELETE FROM legacy_maintable WHERE id=7779'],
        ['duplicate FM2 registration',
            "INSERT INTO {$prefix}fm_maintable (id,ordadr_address,entrance,regnumber)
                SELECT 4513,'Посторонний адрес',entrance,LOWER(TRIM(regnumber)) FROM {$prefix}fm_maintable WHERE id=4512",
            "DELETE FROM {$prefix}fm_maintable WHERE id=4513"],
    ];
    foreach ($identityChecks as [$reason,$invalidate,$restore]) {
        $db->query($invalidate);
        try {
            $run('2026-09-10T12:00:00.000000Z');
            assertSameValue([$first,1],[$history(),$revision()],'R6 preserves accepted marks with '.$reason);
        } finally {
            $db->query($restore);
        }
    }

    $fm2Reg = $db->query("SELECT regnumber FROM {$prefix}fm_maintable WHERE id=4512")->fetch_column();
    $legacyReg = $db->query('SELECT regnumber FROM legacy_maintable WHERE id=7778')->fetch_column();
    $setFm2Reg = $db->prepare("UPDATE {$prefix}fm_maintable SET regnumber=? WHERE id=4512");
    $setLegacyReg = $db->prepare('UPDATE legacy_maintable SET regnumber=? WHERE id=7778');
    $override = $db->prepare("INSERT INTO {$prefix}fm2_object_detail_edits
        (object_id,revision,values_json,updated_at_utc,updated_by_user_id)
        VALUES (?,1,?,'2026-09-10 10:00:00.000000',73)");
    $clearOverride = $db->prepare("DELETE FROM {$prefix}fm2_object_detail_edits WHERE object_id=?");
    $noRemoval = static function (string $reason) use ($run,$first,$history,$revision): void {
        $run('2026-09-10T12:00:00.000000Z');
        assertSameValue([$first,1],[$history(),$revision()],'R6 preserves accepted marks with '.$reason);
    };

    $override->execute([4512,'{"regnumber":null}']);
    $noRemoval('manual registration clearance despite a matching mirror value');
    $clearOverride->execute([4512]);

    $setFm2Reg->execute(['0004512']);
    $setLegacyReg->execute(['4512']);
    $noRemoval('leading zeroes distinguishing two registrations');
    $setFm2Reg->execute([$fm2Reg]);
    $setLegacyReg->execute([$legacyReg]);

    $native->insert($prefix.'fm_maintable',[
        'id'=>4513,'regnumber'=>'NONMATCHING-INACTIVE',
    ]);
    $override->execute([4513,json_encode(['regnumber'=>trim(strtolower($fm2Reg))],JSON_THROW_ON_ERROR)]);
    $noRemoval('an effective duplicate registration on an inactive FM2 lift');
    $clearOverride->execute([4513]);
    $setFm2Reg->execute(['null']);
    $setLegacyReg->execute(['null']);
    $override->execute([4513,'{"regnumber":"null"}']);
    $noRemoval('INTENDED_RED literal string null remains an effective duplicate registration');
    $setFm2Reg->execute([$fm2Reg]);
    $setLegacyReg->execute([$legacyReg]);
    $clearOverride->execute([4513]);
    $db->query("DELETE FROM {$prefix}fm_maintable WHERE id=4513");

    $setFm2Reg->execute(['SUPERSEDED-MIRROR-REGISTRATION']);
    $override->execute([4512,json_encode(['regnumber'=>$fm2Reg],JSON_THROW_ON_ERROR)]);
    $db->query('UPDATE legacy_maintable SET ordadr_address=NULL,entrance=NULL WHERE id=7778');
    $run('2026-09-10T12:00:00.000000Z');
    $removed = $history();
    $clearOverride->execute([4512]);
    $setFm2Reg->execute([$fm2Reg]);
    assertSameValue([2,$first[0],2,false,0],[count($removed),$removed[0],$revision(),isset($projection()['items'][28]),$progress()],'R6 effective edit matches despite no source address or entrance, and R1 removal appends and clears progress');

    $retractionSource = json_decode($removed[1]['payload_json'],true,flags:JSON_THROW_ON_ERROR);
    assertSameValue([5,$first[0]['client_operation_id']],[$retractionSource['sourceEventId'],$retractionSource['originalClientOperationId']],'R1 legacy retraction links both source event and original mark');

    $event(7778,28,1,'2026-09-10 12:01:00');
    $event(7778,999,1,'2026-09-10 14:03:00');
    $event(7777,28,1,'2026-09-10 14:03:00');
    $event(7778,30,2,'2026-09-10 14:03:00');
    $run('2026-09-10T13:00:00.000000Z');
    assertSameValue([$removed,2],[$history(),$revision()],'R3 stale event, unknown item/object and invalid flag cause no changes');

    $csrf = InspectionFixture::csrf($fixture->page());
    $submit = static function (array $operation) use ($fixture,$csrf): void {
        InspectionFixture::result($fixture->send($operation,$csrf),200,'accepted');
    };
    $submit(InspectionFixture::operation(1,2,29));
    $original = InspectionFixture::operation(2,3,30);
    $submit($original);
    $retraction = InspectionFixture::operation(3,4,30);
    $retraction['type'] = 'completion_retracted';
    $retraction['originalClientOperationId'] = $original['clientOperationId'];
    $retraction['reason'] = 'Ошибка отметки';
    $submit($retraction);
    $submit(InspectionFixture::operation(4,5,31));
    $attribution = InspectionFixture::operation(5,6,31);
    $attribution['type'] = 'item_installers_changed';
    $attribution['installerTabIds'] = [7002];
    $submit($attribution);

    $nativeHistory = $history();
    $nativeItems = $projection()['items'];
    foreach ([29=>0,30=>1,31=>0,32=>1] as $item=>$value) {
        $event(7778,$item,$value,'2026-09-10 16:01:00');
    }
    $run('2026-09-10T14:00:00.000000Z');
    $mixed = $history();
    $projected = $projection()['items'];
    assertSameValue([$nativeHistory,8,32], [array_slice($mixed,0,count($nativeHistory)),$revision(),(int)end($mixed)['item_id']], 'R2 only unclaimed item appends');
    assertSameValue([$nativeItems[29],false,$nativeItems[31],true],[$projected[29],isset($projected[30]),$projected[31],isset($projected[32])],'R2 completion, retraction and edited installers retain native provenance');

    $event(7778,32,0,'2026-09-10 17:01:00');
    $lockHolder = new mysqli($env['FMONITOR_DB_HOST'],$env['FMONITOR_DB_USER'],$env['FMONITOR_DB_PASSWORD'],$native->database,(int)$env['FMONITOR_DB_PORT']);
    try {
        $lockName = MariaDbLegacyChecklistSync::lockName($native->database,$prefix);
        $lock = $lockHolder->prepare('SELECT GET_LOCK(?,0)');
        $lock->execute([$lockName]);
        assertSameValue(1,(int)$lock->get_result()->fetch_row()[0],'R4 fixture holds the independent MariaDB lock');
        $run('2026-09-10T15:00:00.000000Z');
        assertSameValue([$mixed,8],[$history(),$revision()],'R4 overlapping application leaves the pending removal unapplied');
    } finally {
        $lockHolder->close();
    }

    $jobCount = static fn(): int => (int)$db->query("SELECT COUNT(*) FROM {$prefix}fm2_jobs WHERE job_type='legacy.checklist.sync'")->fetch_row()[0];
    $scheduler = new MariaDbLegacyChecklistScheduler($db,$prefix);
    $hour = $scheduler->tick('2026-09-10T10:01:00.000000Z');
    $repeat = $scheduler->tick('2026-09-10T10:59:59.000000Z');
    $next = $scheduler->tick('2026-09-10T11:00:00.000000Z');
    assertSameValue([true,false,$hour['jobId'],true,2],[$hour['created'],$repeat['created'],$repeat['jobId'],$next['created'],$jobCount()],'R4 enqueue at most once per hour');

    $passwordFile = $native->artifacts.'/legacy-source-password';
    $sourceUser = 'legacy_sync_'.bin2hex(random_bytes(5));
    $sourcePassword = bin2hex(random_bytes(20));
    $db->query("CREATE USER '$sourceUser'@'%' IDENTIFIED BY '$sourcePassword'");
    $db->query("GRANT SELECT ON `{$native->database}`.legacy_install_checklists_values_log TO '$sourceUser'@'%'");
    $db->query("GRANT SELECT (id,regnumber) ON `{$native->database}`.legacy_maintable TO '$sourceUser'@'%'");
    file_put_contents($passwordFile,$sourcePassword);
    chmod($passwordFile,0600);
    $schedulerEnv = $env + [
        'FMONITOR_ERP_HOST'=>'erp.example.invalid',
        'FMONITOR_ERP_DATABASE'=>'test',
        'FMONITOR_ERP_USER'=>'test',
        'FMONITOR_ERP_PASSWORD'=>'test',
        'FMONITOR_ERP_EQUIPMENT_FACTS_HMAC_KEY'=>str_repeat('h',40),
        'FMONITOR_ERP_EQUIPMENT_FACTS_TIMEOUT_SECONDS'=>'7',
        'FMONITOR_ERP_EQUIPMENT_FACTS_MAX_ROWS'=>'500',
        'FMONITOR_ERP_EQUIPMENT_FACTS_CHUNK_SIZE'=>'100',
    ];
    $enabledEnv = $schedulerEnv + [
        'FMONITOR_LEGACY_CHECKLIST_SYNC_ENABLED'=>'1',
        'FMONITOR_LEGACY_CHECKLIST_SOURCE_HOST'=>$env['FMONITOR_DB_HOST'],
        'FMONITOR_LEGACY_CHECKLIST_SOURCE_PORT'=>$env['FMONITOR_DB_PORT'],
        'FMONITOR_LEGACY_CHECKLIST_SOURCE_NAME'=>$env['FMONITOR_DB_NAME'],
        'FMONITOR_LEGACY_CHECKLIST_SOURCE_USER'=>$sourceUser,
        'FMONITOR_LEGACY_CHECKLIST_SOURCE_PASSWORD_FILE'=>$passwordFile,
        'FMONITOR_LEGACY_CHECKLIST_SOURCE_TABLE_PREFIX'=>'legacy_',
    ];
    $runScheduler = static function (string $instance, array $env) use ($db,$prefix,$native): void {
        $root = dirname(__DIR__,2);
        $env['FMONITOR_SESSION_INSTANCE'] = $instance;
        $output = $native->artifacts.'/'.$instance.'.log';
        $process = proc_open([PHP_BINARY,$root.'/bin/fmonitor2-jobs.php','scheduler'],
            [0=>['file','/dev/null','r'],1=>['file',$output,'w'],2=>['file',$output,'a']],$pipes,$root,$env);
        assertSameValue(true,is_resource($process),'R4 scheduler starts');
        $heartbeat = $db->prepare("SELECT COUNT(*) FROM {$prefix}fm2_worker_heartbeats WHERE worker_id=?");
        $seen = false;
        try {
            $deadline = microtime(true)+5;
            do {
                $heartbeat->execute(['scheduler:'.$instance]);
                $seen = (int)$heartbeat->get_result()->fetch_row()[0]===1;
                if ($seen || !proc_get_status($process)['running']) {
                    break;
                }
                usleep(25_000);
            } while (microtime(true)<$deadline);
            assertSameValue(true,$seen,'R4 production scheduler completes its first iteration');
        } finally {
            proc_terminate($process);
            proc_close($process);
        }
    };
    $runScheduler('legacy-sync-default',$schedulerEnv);
    assertSameValue(2,$jobCount(),'R4 default scheduler does not enqueue legacy sync');
    $runScheduler('legacy-sync-enabled',$enabledEnv);
    assertSameValue(3,$jobCount(),'R4 explicitly enabled scheduler enqueues legacy sync');

    $startHandler = static function (array $env) use ($hour): array {
        $root = dirname(__DIR__,2);
        $claim = [
            'jobId'=>$hour['jobId'],
            'jobIdentity'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'jobType'=>'legacy.checklist.sync',
            'payloadVersion'=>1,
            'payload'=>['scheduleSlot'=>$hour['slot']],
            'attempt'=>1,
            'leaseToken'=>str_repeat('a',64),
            'leasedAtUtc'=>'2026-09-10T10:01:00.000000Z',
            'leaseExpiresAtUtc'=>'2026-09-10T10:02:00.000000Z',
        ];
        $process = proc_open([PHP_BINARY,$root.'/bin/fmonitor2-job-handler.php'],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root,$env);
        assertSameValue(true,is_resource($process),'R4 job handler starts');
        fwrite($pipes[0],json_encode($claim,JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        return [$process,$pipes];
    };
    $finishHandler = static function (array $running): array {
        [$process,$pipes] = $running;
        $out = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        assertSameValue(0,proc_close($process),'R4 handler returns a settlement');
        assertSameValue(true,$stderr==='','R4 handler emits no unstructured diagnostics');
        return json_decode($out,true,flags:JSON_THROW_ON_ERROR);
    };
    $invokeHandler = static fn(array $env): array => $finishHandler($startHandler($env));
    $applied = $invokeHandler($enabledEnv);
    assertSameValue(['completed','applied',9,false],[$applied['status'],$applied['result']['outcome'],$revision(),isset($projection()['items'][32])],'R4 real handler applies the pending removal');

    $handlerHistory = $history();
    $event(7778,32,1,'2026-09-10 18:01:00');
    $disabled = $invokeHandler($schedulerEnv);
    assertSameValue(['completed','disabled',$handlerHistory,9],[$disabled['status'],$disabled['result']['outcome'],$history(),$revision()],'R4 disabled handler leaves pending data and preserves previously imported history');

    $failedEnv = array_replace($enabledEnv,['FMONITOR_LEGACY_CHECKLIST_SOURCE_TABLE_PREFIX'=>'private_missing_']);
    $failed = $invokeHandler($failedEnv);
    assertSameValue(true,$failed===['status'=>'retryable','failureCode'=>'LEGACY_CHECKLIST_SYNC_FAILED'],'R4 source failure settlement contains only a stable code');
    assertSameValue([$handlerHistory,9],[$history(),$revision()],'R3 source failure leaves the checklist unchanged');

    $event(7778,33,1,'2026-09-10 18:02:00');
    $gate = 'legacy_test_gate_'.$native->database;
    $marker = 'legacy_test_marker_'.$native->database;
    $db->query("CREATE TRIGGER pause_native_mark BEFORE INSERT ON {$prefix}fm2_checklist_operations
        FOR EACH ROW BEGIN
          IF NEW.item_id=33 AND NEW.actor_user_id=73 THEN
            DO GET_LOCK('$marker',0);
            DO GET_LOCK('$gate',5);
            DO RELEASE_LOCK('$gate');
            DO RELEASE_LOCK('$marker');
          END IF;
        END");
    $db->query("SELECT GET_LOCK('$gate',0)");
    $nativeCommand = <<<'PHP'
        require 'app/autoload.php';
        $db = new mysqli(getenv('FMONITOR_DB_HOST'),getenv('FMONITOR_DB_USER'),getenv('FMONITOR_DB_PASSWORD'),
            getenv('FMONITOR_DB_NAME'),(int)getenv('FMONITOR_DB_PORT'));
        $prefix = getenv('FMONITOR_PROCESS_TABLE_PREFIX');
        $owner = new FMonitor2\InspectionEvidence\MariaDbYiiChecklist($db,$prefix,$prefix,sys_get_temp_dir(),'2026-09-10T15:02:00.000000Z');
        $result = $owner->accept(4512,73,json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR));
        echo json_encode($result,JSON_THROW_ON_ERROR);
        PHP;
    $nativeProc = proc_open([PHP_BINARY,'-r',$nativeCommand],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$nativePipes,dirname(__DIR__,2),$env);
    assertSameValue(true,is_resource($nativeProc),'R2 native writer starts on separate connection');
    $concurrentOperation = InspectionFixture::operation(6,9,33);
    fwrite($nativePipes[0],json_encode($concurrentOperation,JSON_THROW_ON_ERROR));
    fclose($nativePipes[0]);
    $runningHandler = null;
    try {
        $deadline = microtime(true)+3;
        do {
            $nativeInTransaction = $db->query("SELECT IS_USED_LOCK('$marker')")->fetch_row()[0]!==null;
            if ($nativeInTransaction) {
                break;
            }
            usleep(20_000);
        } while (microtime(true)<$deadline);
        assertSameValue(true,$nativeInTransaction,'R2 native writer reaches insert while holding its case lock');
        $runningHandler = $startHandler($enabledEnv);
        $deadline = microtime(true)+2;
        do {
            $waiting = (int)$db->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST
                WHERE ID<>CONNECTION_ID() AND DB='{$native->database}' AND INFO LIKE 'SELECT%FOR UPDATE%'
                AND INFO LIKE '%{$prefix}fm2_checklist_revisions%'")->fetch_row()[0]>0;
            if ($waiting || !proc_get_status($runningHandler[0])['running']) {
                break;
            }
            usleep(20_000);
        } while (microtime(true)<$deadline);
        assertSameValue(true,$waiting,'R2 import waits behind the native transaction');
    } finally {
        $db->query("SELECT RELEASE_LOCK('$gate')");
        $nativeResult = stream_get_contents($nativePipes[1]);
        $nativeError = stream_get_contents($nativePipes[2]);
        fclose($nativePipes[1]);
        fclose($nativePipes[2]);
        $nativeExit = proc_close($nativeProc);
        try {
            if ($runningHandler!==null) {
                $concurrentResult = $finishHandler($runningHandler);
            }
        } finally {
            $db->query('DROP TRIGGER pause_native_mark');
        }
    }
    assertSameValue([0,'','accepted','completed',11],[
        $nativeExit,$nativeError,json_decode($nativeResult,true,flags:JSON_THROW_ON_ERROR)['status'],
        $concurrentResult['status'],$revision(),
    ],'R2 overlapping run keeps the native item and applies the unrelated pending item');
    $overlapItems = $projection()['items'];
    assertSameValue([$concurrentOperation['clientOperationId'],73,true],[
        $overlapItems[33]['clientOperationId'],$overlapItems[33]['actorUserId'],isset($overlapItems[32]),
    ],'R2 native item wins while unrelated legacy item syncs');
    $handlerHistory = $history();
    $event(7778,34,1,'2026-09-10 18:03:00');
    $event(7778,34,0,'2026-09-10 18:03:00');
    $run('2026-09-10T16:00:00.000000Z');
    assertSameValue([$handlerHistory,11],[$history(),$revision()],'R3 tied source times resolve by larger event id');

    $event(7778,35,1,'2026-09-10 18:05:00');
    $snapshot = $native->rows('fm2_checklist_template_snapshots')[0];
    $template = json_decode($snapshot['payload_json'],true,flags:JSON_THROW_ON_ERROR);
    $template['sections'][1]['items'][] = ['id'=>35,'name'=>'Duplicate item','weight'=>1];
    $ambiguous = json_encode($template,JSON_THROW_ON_ERROR);
    $db->prepare("UPDATE {$prefix}fm2_checklist_template_snapshots SET payload_json=?,content_sha256=? WHERE id=?")
        ->execute([$ambiguous,hash('sha256',$ambiguous),$snapshot['id']]);
    $db->prepare("UPDATE {$prefix}fm2_checklist_template_associations SET template_content_sha256=? WHERE template_snapshot_id=?")
        ->execute([hash('sha256',$ambiguous),$snapshot['id']]);
    $run('2026-09-10T16:00:00.000000Z');
    assertSameValue([$handlerHistory,11],[$history(),$revision()],'R3 an item mapped to two template sections remains unchanged');

    $db->prepare("UPDATE {$prefix}fm2_checklist_template_snapshots SET payload_json=?,content_sha256=? WHERE id=?")
        ->execute([$snapshot['payload_json'],$snapshot['content_sha256'],$snapshot['id']]);
    $db->prepare("UPDATE {$prefix}fm2_checklist_template_associations SET template_content_sha256=? WHERE template_snapshot_id=?")
        ->execute([$snapshot['content_sha256'],$snapshot['id']]);
    $finalProjection = $projection();
    assertSameValue([[],[],[]],[$finalProjection['completedSections'],$finalProjection['photos'],$native->rows('fm2_checklist_photos')],'R3 import creates neither section completion nor photo evidence');
    $db->query("UPDATE {$prefix}fm2_installation_cases SET process_state='completed' WHERE legacy_installation_object_id=4512");
    $run('2026-09-10T16:00:00.000000Z');
    assertSameValue([$handlerHistory,11],[$history(),$revision()],'R3 closed case history and revision remain intact');

    echo "PASS: LEGACY-CHECKLIST-SYNC-001 legacy events, public progress, and native precedence\n";
} finally {
    try {
        if ($sourceUser!==null) {
            $db->query("DROP USER IF EXISTS '$sourceUser'@'%'");
        }
    } finally {
        $fixture->close();
    }
}
