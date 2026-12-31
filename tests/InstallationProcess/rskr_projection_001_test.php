<?php

declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__, 2).'/vendor/autoload.php';
require dirname(__DIR__, 2).'/vendor/yiisoft/yii2/Yii.php';

use FMonitor2\InstallationProcess\{MariaDbRskrHistoryStore, MariaDbRskrProjection, RskrBindingSchemaMigration,
    RskrHistoryApplication, RskrHistorySchemaMigration, RskrKey};
use FMonitor2\Tests\Support\IdentityRegistryTestDatabase;
use yii\db\Connection;

$f = new IdentityRegistryTestDatabase('view_');
try {
    $db = $f->connection;
    RskrHistorySchemaMigration::apply($db, $f->prefix);
    RskrBindingSchemaMigration::apply($db, $f->prefix);
    $db->query('CREATE TEMPORARY TABLE view_fm2_pilot_users(user_id INT,status INT,activation_state VARCHAR(20))');
    $db->query("INSERT INTO view_fm2_pilot_users VALUES(5,1,'active')");
    $db->query('CREATE TABLE view_fm_maintable(id INT PRIMARY KEY, regnumber VARCHAR(30))');
    $db->query('CREATE TABLE view_fm2_object_detail_edits(object_id INT PRIMARY KEY, values_json LONGTEXT)');
    $db->query('CREATE TABLE view_fm2_address_import_objects(object_id INT PRIMARY KEY,registration_number VARCHAR(30),unom VARCHAR(20), KEY(registration_number))');
    $db->query('CREATE TABLE view_fm2_pilot_object_details(object_id INT PRIMARY KEY,schema_version VARCHAR(80),content_sha256 CHAR(64),payload_json LONGTEXT)');
    $db->query("INSERT INTO view_fm_maintable VALUES(1,' 00A '),(2,'00A')");
    $db->query("INSERT INTO view_fm2_address_import_objects VALUES(1,'00A','10'),(2,'00A','11')");

    $host = getenv('FMONITOR_TEST_DB_HOST') ?: '127.0.0.1';
    $port = getenv('FMONITOR_TEST_DB_PORT') ?: '23306';
    $yii = new Connection([
        'dsn'=>"mysql:host=$host;port=$port;dbname={$f->name}", 'charset'=>'utf8mb4',
        'username'=>getenv('FMONITOR_TEST_DB_ADMIN_USER') ?: 'root',
        'password'=>getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD') ?: 'fmonitor2_test_root_local',
        'attributes'=>[Pdo\Mysql::ATTR_USE_BUFFERED_QUERY=>false, PDO::ATTR_EMULATE_PREPARES=>false],
    ]);
    $yii->createCommand('SET SESSION TRANSACTION READ ONLY')->execute();
    $view = new MariaDbRskrProjection($yii, $f->prefix, 'TEST', '2035');
    $empty = static fn(?string $reason) => ['design'=>null,'replacement'=>null,'reason'=>$reason];
    assertSameValue([], $view->read([], true), 'empty allow-list');
    assertSameValue([3=>$empty('unbound')], $view->read([3,3,'1',true,0,-1,'2 OR 1'], true), 'strict allowed IDs');

    $scope = RskrKey::scope('TEST', '2035');
    $key = RskrKey::object($scope, '00A', '10');
    $bind = static function(int $id, int $revision, string $decision, string $reg = '00A') use ($db,$scope,$key): void {
        $proof = json_encode(['reg'=>$reg,'unom'=>'10','reason'=>'private','document'=>'secret'], JSON_THROW_ON_ERROR);
        $db->prepare('INSERT INTO view_fm2_rskr_binding_events
            (scope_hash,object_id,object_hash,revision,decision,actor_id,batch_id,occurred_at,evidence)
            VALUES(?,?,?,?,?,5,1,?,?)')->execute([$scope,$id,$key,$revision,$decision,'2025-01-03T00:00:00Z',$proof]);
    };
    $history = new RskrHistoryApplication(new MariaDbRskrHistoryStore($db, $f->prefix, 5, 'TEST', '2035'));
    $design = ['contractStart'=>'2024-12','contractEnd'=>'2025-01-03','plan08Start'=>null,'plan08End'=>null,
        'psdPlanStart'=>'2024-12-01','psdPlanEnd'=>'2025-01-03','psdActualStart'=>null,'psdActualEnd'=>null,
        'tzkPlanStart'=>null,'tzkPlanEnd'=>null,'tzkActualStart'=>null,'tzkActualEnd'=>null,
        'act'=>true,'firstAct'=>'2025-01-03','lastAct'=>'2025-01-03'];
    $replacement = ['result'=>'matched','lines'=>[16,17],'psdStatus'=>null,'psdChanged'=>null,
        'tzkStatus'=>'Замечания','tzkChanged'=>'2025-01-04T12:15:00'];
    $record = static function(int $n, int $day, ?array $design, ?array $replacement, bool $v1 = false, string $workId = '23') use ($history): int {
        $sources = ['plan'=>hash('sha256',"plan$n"),'08'=>hash('sha256','08'),'05'=>hash('sha256','05')];
        if (!$v1) $sources['tmc'] = hash('sha256','tmc');
        $format = $v1 ? 'rskr-plan-08-05/v1' : 'rskr-plan-08-05-tmc/v2';
        if (isset($replacement['operations'])) {
            $format = 'rskr-plan-08-05-tmc/v3';
            foreach (['01'=>'events','КР'=>'documents'] as $name=>$field) {
                if (isset($replacement['operations'][$field])) $sources[$name] = hash('sha256', $name.$n);
            }
        }
        $rows = [];
        foreach (['design'=>$design,'replacement'=>$replacement] as $kind=>$facts) {
            $line = 22 + count($rows);
            $row = ['line'=>7,'reg'=>'00A','unom'=>'10','kind'=>$kind];
            $row += $facts === null ? ['status'=>'missing','reason'=>'нет строки №05']
                : ['status'=>'exact','line05'=>$line,'line08'=>$line,'workId'=>$kind === 'replacement' ? $workId : (string)$line];
            if (!$v1 && $facts !== null) $row['facts'] = $facts;
            $rows[] = $row;
        }
        $batch = $history->record(['format'=>$format,
            'contract'=>'TEST','year'=>'2035','snapshot'=>"2025-01-0{$day}T03:00:00+03:00",'sources'=>$sources,'rows'=>$rows]);
        assertSameValue('applied', $batch['status'], 'record fixture');
        return $batch['batchId'];
    };
    $record(1, 2, ['act'=>false]+$design, null);
    $bind(1, 1, 'auto');
    $bind(2, 1, 'pending');
    assertSameValue(null, $view->read([1], true)[1]['reason'], 'one exact kind is sufficient');
    $correction = $record(2, 2, $design, null);
    $record(3, 1, ['act'=>false]+$design, ['result'=>'missing']);
    $materials = $record(4, 3, null, $replacement);
    $legacy = $record(5, 4, $design, $replacement, true);
    $received = static fn(int $id) => $db->query("SELECT received_at FROM view_fm2_rskr_batches WHERE id=$id")->fetch_column();
    unset($replacement['lines']);
    $expected = ['design'=>['facts'=>$design,'snapshot'=>'2025-01-02T00:00:00Z','received'=>$received($correction)],
        'replacement'=>['facts'=>$replacement,'snapshot'=>'2025-01-03T00:00:00Z','received'=>$received($materials)],'reason'=>null];
    assertSameValue([1=>$expected,2=>$empty('pending'),3=>$empty('unbound')], $view->read([1,2,3], true), 'last exact v2 per kind; no internal keys');
    assertSameValue([2=>$empty(null),3=>$empty(null)], $view->read([2,3], false), 'neither omitted object nor private reasons');
    foreach ([['OTHER','2035'],['TEST','2036']] as [$contract,$year]) {
        $foreign = new MariaDbRskrProjection($yii, $f->prefix, $contract, $year);
        assertSameValue([1=>$empty('unbound')], $foreign->read([1], true), 'scope isolated');
    }

    $db->query('CREATE TABLE fm_maintable LIKE view_fm_maintable');
    $db->query("INSERT INTO fm_maintable VALUES(1,'00A'),(2,'other')");
    $split = new MariaDbRskrProjection($yii, $f->prefix, 'TEST', '2035', '');
    $snapshot = ['schemaVersion'=>'technical-object-detail-v1','objectId'=>1,'contract'=>['number'=>'TEST'],
        'fields'=>['year'=>['raw'=>2035],'regnumber'=>['raw'=>'00A'],'unom'=>['raw'=>'10']],
        'addressIdentity'=>['unom'=>'10']];
    $save = static function(int $id, array $data) use ($db): void {
        $json = json_encode($data, JSON_THROW_ON_ERROR);
        $db->prepare("REPLACE INTO view_fm2_pilot_object_details VALUES(?,'technical-object-detail-v1',?,?)")
            ->execute([$id,hash('sha256',$json),$json]);
    };
    $save(1, $snapshot);
    assertSameValue([1=>$expected], $view->read([1], true), 'matching import and pilot form one candidate');
    $db->query("UPDATE view_fm2_address_import_objects SET unom='11' WHERE object_id=1");
    assertSameValue([1=>$empty('stale')], $view->read([1], true), 'contradictory import blocks pilot');
    $db->query('DELETE FROM view_fm2_address_import_objects');
    assertSameValue([1=>$expected], $view->read([1], true), 'exact pilot without import');
    $legacyCard = $snapshot;
    unset($legacyCard['contract'],$legacyCard['addressIdentity']);
    $save(1,$legacyCard);
    assertSameValue([1=>$empty('stale')], $view->read([1], true), 'number and house alone cannot select contract');
    $db->query("INSERT INTO view_fm2_object_detail_edits VALUES(1,JSON_OBJECT('contractNumber','TEST'))");
    assertSameValue([1=>$expected], $view->read([1], true), 'legacy keys and effective contract in card');
    assertSameValue([1=>$expected], $view->read([1], true, false), 'same legacy keys in list');
    $db->query("UPDATE view_fm2_object_detail_edits SET values_json=JSON_OBJECT('contractNumber','OTHER') WHERE object_id=1");
    assertSameValue([1=>$empty('stale')], $view->read([1], true), 'old contract cannot remain visible');
    $db->query('DELETE FROM view_fm2_object_detail_edits');
    foreach ([['objectId'=>2], ['contract'=>['number'=>'test']], ['fields'=>['year'=>['raw'=>2036]]],
        ['fields'=>['regnumber'=>['raw'=>'00a']]], ['fields'=>['unom'=>['raw'=>'11']]], ['addressIdentity'=>null]] as $patch) {
        $save(1, array_replace_recursive($snapshot, $patch));
        assertSameValue([1=>$empty('stale')], $view->read([1], true, false), 'reject changed snapshot '.json_encode($patch));
    }
    $save(1, $snapshot);
    $db->query("UPDATE view_fm2_pilot_object_details SET content_sha256=REPEAT('0',64)");
    assertSameValue([1=>$empty(null)], $view->read([1], false), 'bad snapshot digest hides facts and diagnostics');
    $save(1, $snapshot);
    $db->query("INSERT INTO view_fm2_object_detail_edits VALUES(1,JSON_OBJECT('contractNumber','OTHER'))");
    assertSameValue([1=>$empty('stale')], $view->read([1], true), 'changed contract invalidates snapshot');
    $db->query('DELETE FROM view_fm2_object_detail_edits');
    $save(2, ['objectId'=>2]+$snapshot);
    assertSameValue([1=>$empty('ambiguous')], $view->read([1], true), 'hidden pilot duplicate');
    assertSameValue([1=>$expected], $split->read([1], true), 'pilot uses separate legacy prefix');
    $db->query("INSERT INTO view_fm2_address_import_objects VALUES(1,'00A','10'),(2,'00A','10')");
    $db->query('DELETE FROM view_fm2_pilot_object_details');
    assertSameValue([1=>$expected], $split->read([1], true), 'separate legacy prefix for object and candidates');
    assertSameValue([1=>$empty('ambiguous')], $view->read([1], true), 'hidden candidate blocks auto');
    $bind(1, 2, 'manual');
    assertSameValue([1=>$expected], $view->read([1], false), 'manual allows another candidate');
    $save(2, ['objectId'=>2]+$snapshot);
    $db->query('DELETE FROM view_fm2_address_import_objects WHERE object_id=2');
    assertSameValue([1=>$empty('ambiguous')], $view->read([1], true), 'mixed duplicate blocks manual');
    $db->query("INSERT INTO view_fm2_address_import_objects VALUES(2,'00A','10')");
    $db->query('DELETE FROM view_fm2_pilot_object_details');
    $bind(2, 2, 'manual');
    assertSameValue([1=>$empty('ambiguous')], $view->read([1], true), 'hidden current owner blocks even manual');
    $bind(2, 3, 'revoked');
    assertSameValue([1=>$expected,2=>$empty('revoked')], $view->read([1,2], true), 'only latest decision counts');
    $db->query("INSERT INTO view_fm2_object_detail_edits VALUES(1,'{\"regnumber\":\"00a\"}')");
    assertSameValue([1=>$empty('stale')], $view->read([1], true), 'effective number is byte-exact');
    $db->query('DELETE FROM view_fm2_object_detail_edits');
    $db->query("UPDATE view_fm2_address_import_objects SET unom='11' WHERE object_id=1");
    assertSameValue([1=>$empty(null)], $view->read([1], false), 'changed house hidden');
    $db->query("UPDATE view_fm2_address_import_objects SET unom='10',registration_number='X' WHERE object_id=1");
    $db->query("UPDATE view_fm_maintable SET regnumber='X' WHERE id=1");
    $bind(1, 3, 'manual', 'X');
    assertSameValue([1=>$empty('stale')], $view->read([1], true), 'proof must reproduce binding hash');

    $bind(1, 4, 'revoked');
    $bind(2, 4, 'auto');
    $record(6, 5, null, ['result'=>'conflict']);
    assertSameValue(['result'=>'conflict'], $view->read([2], false)[2]['replacement']['facts'], 'TMC conflict preserved');
    $record(7, 6, null, ['result'=>'missing']);
    assertSameValue(['result'=>'missing'], $view->read([2], false)[2]['replacement']['facts'], 'TMC missing preserved');

    $operations = ['planStart'=>'2024-12-01','planEnd'=>null,'actualStart'=>null,'actualEnd'=>null,
        'progress'=>100,'status'=>'Готово','firstAct'=>null,'lastAct'=>null,'events'=>null,'documents'=>null];
    $events = [['type'=>'pause','date'=>'2025-01-03','reason'=>'Нет доступа']];
    $documents = [['type'=>'Акт','date'=>'2025-01-04','number'=>'007','status'=>null,'created'=>null]];
    $v3 = static fn(array $patch) => ['result'=>'conflict','operations'=>array_replace($operations, $patch)];
    $read = static fn() => $view->read([2], false)[2]['replacement'];
    $record(8, 7, null, $v3(['events'=>[]]));
    $expectedOps = array_replace($operations, ['events'=>[]])+['eventsSnapshot'=>'2025-01-07T00:00:00Z','documentsSnapshot'=>null];
    assertSameValue(['result'=>'conflict','operations'=>$expectedOps], $read()['facts'], 'empty source distinct from absent one');
    $eventsBatch = $record(9, 5, null, $v3(['progress'=>0,'events'=>$events]));
    $record(10, 6, null, $v3(['documents'=>$documents]));
    $expectedOps = array_replace($operations, ['events'=>$events,'documents'=>$documents])+[
        'eventsSnapshot'=>'2025-01-05T00:00:00Z','documentsSnapshot'=>'2025-01-06T00:00:00Z'];
    assertSameValue($expectedOps, $read()['facts']['operations'], 'late sources keep own dates; empty list does not erase confirmed events');
    assertSameValue([1=>$empty(null)], $view->read([1], false), 'revoked and omitted IDs have no operations');
    assertSameValue(['result'=>'conflict'], $view->read([2], true, false)[2]['replacement']['facts'], 'filter skips operations');
    $record(11, 8, null, ['result'=>'missing']);
    $expectedOps['snapshot'] = '2025-01-07T00:00:00Z';
    assertSameValue(['result'=>'missing','operations'=>$expectedOps], $read()['facts'], 'newer v2 keeps dated v3 operations');
    $otherDocuments = [['number'=>'OTHER'] + $documents[0]];
    $record(12, 8, null, $v3(['documents'=>$otherDocuments]), workId:'023');
    assertSameValue(null, $read()['facts']['operations']['events'], 'another work at the same address cannot inherit events');
    assertSameValue($otherDocuments, $read()['facts']['operations']['documents'], 'only the other work’s own documents');
    $latest = $record(13, 9, null, $v3(['progress'=>null]));
    unset($expectedOps['snapshot']);
    $expectedOps['progress'] = null;
    assertSameValue($expectedOps, $read()['facts']['operations'], 'exact work key and independent sources across versions');
    $db->query("UPDATE view_fm2_rskr_batches SET source_hash=REPEAT('b',64) WHERE id=$eventsBatch");
    $expectedOps['events'] = $expectedOps['eventsSnapshot'] = null;
    assertSameValue($expectedOps, $read()['facts']['operations'], 'substituted source is not published');
    $db->query("UPDATE view_fm2_rskr_observations SET evidence=JSON_SET(evidence,'$.facts.operations.documents',JSON_ARRAY())
        WHERE batch_id=$latest AND work_kind='replacement'");
    assertSameValue(null, $read(), 'invalid latest source/list pairing fails closed');
    $record(14, 9, null, $v3([]));
    $expectedOps['progress'] = 100;
    assertSameValue($expectedOps, $read()['facts']['operations'], 'same snapshot correction');

    $db->query("INSERT INTO view_fm2_rskr_binding_events
        (scope_hash,object_id,object_hash,revision,decision,actor_id,batch_id,occurred_at,evidence)
        SELECT '$scope',seq,SHA2(seq,256),1,'pending',5,1,'2025-01-03T00:00:00Z','{}' FROM seq_10_to_4105");
    $selects = static fn() => (int)$yii->createCommand("SHOW SESSION STATUS LIKE 'Com_select'")->queryOne()['Value'];
    $before = $selects();
    $many = $view->read(range(2,4105), true);
    assertSameValue(1, $selects() - $before, 'one read regardless of list size');
    assertSameValue(4104, count($many), 'entire allow-list returned');
    assertSameValue($design, $many[2]['design']['facts'], 'active object in large list');
    assertSameValue($expectedOps, $many[2]['replacement']['facts']['operations'], 'dated operations in one query');
    assertSameValue($empty('pending'), $many[4105], 'large unbuffered cursor');

    $db->query("UPDATE view_fm2_rskr_batches SET scope_hash=REPEAT('b',64) WHERE id<>$legacy");
    assertSameValue([2=>$empty('no_facts')], $view->read([2], true), 'foreign v2 and own v1 do not qualify');
    $db->query("UPDATE view_fm2_rskr_batches SET scope_hash='$scope'");
    $db->query("INSERT INTO view_fm2_rskr_observations SELECT batch_id,8,work_kind,object_hash,status,evidence
        FROM view_fm2_rskr_observations WHERE batch_id=$correction AND work_kind='design'");
    assertSameValue(null, $view->read([2], true)[2]['design'], 'duplicate exact lines are not resolved arbitrarily');
    $db->query('DELETE FROM view_fm2_rskr_observations WHERE plan_line=8');
    $db->query("UPDATE view_fm2_rskr_observations SET evidence=JSON_SET(evidence,'$.unom','11') WHERE work_kind='design'");
    assertSameValue(null, $view->read([2], true)[2]['design'], 'substituted observation rejected');
    $db->query("UPDATE view_fm2_rskr_observations SET evidence=JSON_SET(evidence,'$.facts.secret','private') WHERE work_kind='replacement'");
    assertSameValue([2=>$empty('no_facts')], $view->read([2], true), 'malformed facts are not published');
} finally {
    if (isset($yii)) $yii->close();
    $f->close();
}
