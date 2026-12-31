<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';

use FMonitor2\InstallationProcess\{MariaDbRskrBindingStore, RskrBindingApplication, RskrBindingSchemaMigration, RskrHistorySchemaMigration};
use FMonitor2\InstallationProcess\{MariaDbRskrHistoryStore, RskrHistoryApplication};
use FMonitor2\Tests\Support\IdentityRegistryTestDatabase;

$f = new IdentityRegistryTestDatabase('bind_');
try {
    $db = $f->connection;
    RskrHistorySchemaMigration::apply($db,$f->prefix);
    RskrBindingSchemaMigration::apply($db,$f->prefix);
    $db->query('CREATE TEMPORARY TABLE bind_fm2_pilot_users(user_id INT,status INT,activation_state VARCHAR(20))');
    $db->query("INSERT INTO bind_fm2_pilot_users VALUES(5,1,'active'),(6,0,'active')");
    $db->query('CREATE TEMPORARY TABLE bind_fm_maintable(id INT PRIMARY KEY, regnumber VARCHAR(30))');
    $db->query('CREATE TEMPORARY TABLE bind_fm2_object_detail_edits(object_id INT PRIMARY KEY, values_json LONGTEXT)');
    $db->query('CREATE TEMPORARY TABLE bind_fm2_address_import_objects(object_id INT,registration_number VARCHAR(30),unom VARCHAR(20))');
    $db->query('CREATE TEMPORARY TABLE bind_fm2_pilot_object_details(object_id INT PRIMARY KEY,schema_version VARCHAR(80),content_sha256 CHAR(64),payload_json LONGTEXT)');
    $db->query("INSERT INTO bind_fm_maintable VALUES(1,'007'),(2,'007'),(3,'007')");
    $db->query("INSERT INTO bind_fm2_address_import_objects VALUES(1,'007','10'),(2,'007','20')");
    $history = new RskrHistoryApplication(new MariaDbRskrHistoryStore($db, 'bind_', 5, 'DEMO', '2035'));
    foreach ([2=>'20',3=>'10'] as $version=>$unom) {
        $row = ['line'=>1,'reg'=>'007','unom'=>$unom];
        $facts = ['result'=>'missing'];
        if ($version === 3) $facts['operations'] = array_fill_keys(['planStart','planEnd','actualStart','actualEnd',
            'progress','status','firstAct','lastAct','events','documents'], null);
        $batch = $history->record(['format'=>"rskr-plan-08-05-tmc/v$version",'contract'=>'DEMO','year'=>'2035',
            'snapshot'=>'2025-01-01T00:00:00Z','sources'=>array_fill_keys(['plan','08','05','tmc'],hash('sha256',$unom)),
            'rows'=>[$row+['kind'=>'design','status'=>'missing','reason'=>'нет строки №05'],
                $row+['kind'=>'replacement','status'=>'exact','line05'=>2,'line08'=>3,'workId'=>'4','facts'=>$facts]]]);
        assertSameValue('applied',$batch['status'],'binding source');
    }
    $command = static function(int $id, string $unom, int $revision=0, string $action='match', string $reason=''): string {
        $row = ['objectId'=>$id,'reg'=>'007','unom'=>$unom,'expectedRevision'=>$revision,'reason'=>$reason];
        return json_encode(['contract'=>'DEMO','year'=>'2035','action'=>$action,'rows'=>[$row]], JSON_THROW_ON_ERROR);
    };
    $store = new MariaDbRskrBindingStore($db,'bind_',5);
    $save = static function(int $id, array $snapshot) use ($db): void {
        $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        $db->prepare("REPLACE INTO bind_fm2_pilot_object_details VALUES(?,'technical-object-detail-v1',?,?)")
            ->execute([$id,hash('sha256',$json),$json]);
    };
    $save(1, ['schemaVersion'=>'technical-object-detail-v1','objectId'=>1,'fields'=>['floors'=>['raw'=>'9']]]);
    $first = $command(1,'10');
    $app = new RskrBindingApplication($store,'DEMO','2035',hash('sha256',$first));
    $apply = static fn(string $input) => $app->record($input)['results'][0]['status'];
    assertSameValue(null,$app->resolve(1),'hidden before confirmation');
    assertSameValue('auto',$apply($first),'approved scope and exact house');
    assertSameValue($batch['batchId'],(int)$db->query('SELECT batch_id FROM bind_fm2_rskr_binding_events')->fetch_column(),'exact v3 with missing TMC is a valid source');
    assertSameValue('replayed',$apply($first),'repeat');
    assertSameValue('10',$app->resolve(1)['unom'],'correct house');
    assertSameValue('key_mismatch',$apply($command(2,'10')),'not another house');
    assertSameValue('pending',$apply($command(2,'20')),'unverified scope');
    assertSameValue('scope_unverified',$app->record($command(2,'20'))['results'][0]['reason'],'pending reason');
    assertSameValue(null,$app->resolve(2),'pending hidden');
    assertSameValue('invalid',$app->record($command(2,'20',1,'confirm'))['status'],'reason required');
    assertSameValue('stale',$apply($command(2,'20',0,'confirm','checked')),'stale review');
    assertSameValue('manual',$apply($command(2,'20',1,'confirm','checked')),'manual decision');
    assertSameValue(2,$app->resolve(2)['revision'],'revision');
    $db->query("INSERT INTO bind_fm2_address_import_objects VALUES(3,'007','20')");
    assertSameValue('already_bound',$apply($command(3,'20',0,'confirm','collision')),'one owner');
    assertSameValue('revoked',$apply($command(2,'20',2,'revoke','correction')),'revoke');
    assertSameValue(null,$app->resolve(2),'revoked hidden');
    $third = $command(3,'20');
    $duplicate = new RskrBindingApplication($store,'DEMO','2035',hash('sha256',$third));
    assertSameValue('pending',$duplicate->record($third)['results'][0]['status'],'ambiguous FM candidates');
    assertSameValue('ambiguous',$duplicate->record($third)['results'][0]['reason'],'ambiguous reason');
    assertSameValue('manual',$apply($command(3,'20',1,'confirm','verified transfer')),'explicit transfer');
    assertSameValue('protected',$apply($command(3,'20',2)),'automation cannot replace manual decision');
    assertSameValue('protected',$apply($command(2,'20',3)),'no automatic reactivation');
    $db->query("UPDATE bind_fm2_rskr_observations SET evidence=JSON_SET(evidence,'$.facts.operations.progress',-1) WHERE batch_id={$batch['batchId']} AND work_kind='replacement'");
    assertSameValue('source_conflict',$apply($command(1,'10',1,'confirm','checked')),'invalid v3 cannot confirm');
    $db->query("INSERT INTO bind_fm2_object_detail_edits VALUES(1,'{\"regnumber\":\"7\"}')");
    assertSameValue(null,$app->resolve(1),'effective number changed');
    $blocked = new RskrBindingApplication(new MariaDbRskrBindingStore($db,'bind_',6),'DEMO','2035');
    assertSameValue('forbidden',$blocked->record($first)['results'][0]['status'],'inactive actor');
    assertSameValue('forbidden',(new RskrBindingApplication($store,'DEMO','2036'))->record($first)['status'],'foreign program');
    assertSameValue(6,(int)$db->query('SELECT COUNT(*) FROM bind_fm2_rskr_binding_events')->fetch_column(),'append only');

    assertSameValue('revoked',$apply($command(1,'10',1,'revoke','transfer')),'release pilot key');
    $db->query("UPDATE bind_fm2_rskr_observations SET evidence=JSON_SET(evidence,'$.facts.operations.progress',50) WHERE batch_id={$batch['batchId']} AND work_kind='replacement'");
    $db->query('CREATE TEMPORARY TABLE fm_maintable LIKE bind_fm_maintable');
    $db->query("INSERT INTO fm_maintable VALUES(4,' 007 '),(5,'007')");
    $split = new MariaDbRskrBindingStore($db,'bind_',5,'');
    $input = $command(4,'10');
    $pilot = new RskrBindingApplication($split,'DEMO','2035',hash('sha256',$command(4,'10',1)));
    $snapshot = ['schemaVersion'=>'technical-object-detail-v1','objectId'=>4,'contract'=>['number'=>'DEMO'],
        'fields'=>['year'=>['raw'=>2035],'regnumber'=>['raw'=>'007'],'unom'=>['raw'=>'10']],
        'addressIdentity'=>['unom'=>'10']];
    foreach ([['schemaVersion'=>'other'], ['objectId'=>'4'], ['objectId'=>5], ['contract'=>['number'=>'demo']],
        ['fields'=>['year'=>['raw'=>'2035']]], ['fields'=>['year'=>['raw'=>2036]]],
        ['fields'=>['regnumber'=>['raw'=>7]]], ['fields'=>['regnumber'=>['raw'=>'7']]],
        ['fields'=>['unom'=>['raw'=>10]]], ['fields'=>['unom'=>['raw'=>'11']]],
        ['addressIdentity'=>null], ['addressIdentity'=>['unom'=>10]], ['addressIdentity'=>['unom'=>'11']]] as $patch) {
        $save(4, array_replace_recursive($snapshot, $patch));
        assertSameValue('key_mismatch',$pilot->record($input)['results'][0]['status'],'invalid pilot proof '.json_encode($patch));
    }
    $save(4, $snapshot);
    $db->query("UPDATE bind_fm2_pilot_object_details SET content_sha256=REPEAT('0',64) WHERE object_id=4");
    assertSameValue('key_mismatch',$pilot->record($input)['results'][0]['status'],'bad pilot digest');
    $save(4, $snapshot);
    $db->query("INSERT INTO bind_fm2_object_detail_edits VALUES(4,JSON_OBJECT('contractNumber','OTHER'))");
    assertSameValue('key_mismatch',$pilot->record($command(4,'10',0,'confirm','checked'))['results'][0]['status'],'manual cannot override edited contract');
    $db->query("UPDATE bind_fm2_object_detail_edits SET values_json=JSON_OBJECT('contractNumber','DEMO') WHERE object_id=4");
    $db->query("INSERT INTO bind_fm2_address_import_objects VALUES(4,'007','11')");
    assertSameValue('key_mismatch',$pilot->record($input)['results'][0]['status'],'contradictory import cannot be bypassed');
    $db->query('DELETE FROM bind_fm2_address_import_objects WHERE object_id=4');
    $db->query("UPDATE fm_maintable SET regnumber='7' WHERE id=4");
    assertSameValue('key_mismatch',$pilot->record($input)['results'][0]['status'],'wrong current number');
    $db->query("UPDATE bind_fm2_object_detail_edits SET values_json=JSON_OBJECT('regnumber','007') WHERE object_id=4");
    $unapproved = $pilot->record($input)['results'][0];
    assertSameValue('scope_unverified',$unapproved['reason'],'full pilot proof does not replace roster SHA');
    assertSameValue(null,$pilot->resolve(4),'unapproved pilot binding hidden');
    assertSameValue('auto',$pilot->record($command(4,'10',1))['results'][0]['status'],'approved pilot snapshot with separate legacy prefix');
    assertSameValue('10',$pilot->resolve(4)['unom'],'snapshot resolves');
    $save(5, ['objectId'=>5]+$snapshot);
    assertSameValue(null,$pilot->resolve(4),'hidden duplicate pilot candidate');
    $confirm = $command(4,'10',2,'confirm','checked');
    assertSameValue('ambiguous',$pilot->record($confirm)['results'][0]['status'],'manual cannot override pilot duplicate');
    $db->query("INSERT INTO bind_fm2_address_import_objects VALUES(4,'007','10')");
    assertSameValue('ambiguous',$pilot->record($confirm)['results'][0]['status'],'mixed duplicate still ambiguous');
    $db->query('DELETE FROM bind_fm2_pilot_object_details WHERE object_id=5');
    assertSameValue('10',$pilot->resolve(4)['unom'],'matching sources count only once');
    $save(4, ['contract'=>['number'=>'OTHER']]+$snapshot);
    assertSameValue(null,$pilot->resolve(4),'import cannot bypass contradictory snapshot');

    // Старые карточки: один УНОМ в реквизитах, договор внесён в карточку, нет адресного импорта.
    $db->query("INSERT INTO bind_fm_maintable VALUES(6,'0012'),(7,'0012')");
    $legacy = ['schemaVersion'=>'technical-object-detail-v1','objectId'=>6,
        'fields'=>['year'=>['raw'=>2035],'regnumber'=>['raw'=>'0012'],'unom'=>['raw'=>'45']]];
    $save(6,$legacy);
    $save(7,['objectId'=>7]+$legacy);
    $db->query("INSERT INTO bind_fm2_object_detail_edits VALUES(6,JSON_OBJECT('contractNumber','DEMO')),(7,JSON_OBJECT('contractNumber','OTHER'))");
    $key = ['reg'=>'0012','unom'=>'45'];
    assertSameValue([['objectId'=>6]+$key],$app->keys()['rows'],'only own contract, no administrator roster');
    assertSameValue('forbidden',$blocked->keys()['status'],'inactive actor cannot enumerate keys');
    $design = array_fill_keys(['contractStart','contractEnd','plan08Start','plan08End','psdPlanStart','psdPlanEnd',
        'psdActualStart','psdActualEnd','tzkPlanStart','tzkPlanEnd','tzkActualStart','tzkActualEnd','act','firstAct','lastAct'],null);
    $auto = ['format'=>'rskr-plan-08-05-tmc/v3','contract'=>'DEMO','year'=>'2035','snapshot'=>'2025-01-02T00:00:00Z',
        'sources'=>array_fill_keys(['plan','08','05','tmc'],hash('sha256','night')),
        'rows'=>[$key+['line'=>1,'kind'=>'design','status'=>'exact','line05'=>2,'line08'=>3,'workId'=>'41','facts'=>$design],
            $key+['line'=>1,'kind'=>'replacement','status'=>'exact','line05'=>4,'line08'=>5,'workId'=>'42','facts'=>$facts]]];
    $wrong = $auto;
    foreach ($wrong['rows'] as &$item) $item['unom']='46';
    unset($item);
    assertSameValue('review',$app->sync($history,$wrong)['status'],'foreign house not imported');
    $db->query("UPDATE bind_fm2_object_detail_edits SET values_json=JSON_OBJECT('contractNumber','DEMO') WHERE object_id=7");
    assertSameValue('review',$app->sync($history,$auto)['status'],'duplicate candidates not imported');
    $db->query("UPDATE bind_fm2_object_detail_edits SET values_json=JSON_OBJECT('contractNumber','OTHER') WHERE object_id=7");
    assertSameValue(['auto'=>1],$app->sync($history,$auto)['bindings'],'automatic legacy binding without digest');
    assertSameValue('45',$app->resolve(6)['unom'],'resolved by number and house');
    assertSameValue(['existing'=>1],$app->sync($history,$auto)['bindings'],'repeat does not append another decision');
    $db->query("UPDATE bind_fm2_object_detail_edits SET values_json=JSON_OBJECT('contractNumber','OTHER') WHERE object_id=6");
    assertSameValue(null,$app->resolve(6),'changed contract hides facts');
    $db->query("UPDATE bind_fm2_object_detail_edits SET values_json=JSON_OBJECT('contractNumber','DEMO') WHERE object_id=6");
    $release = ['contract'=>'DEMO','year'=>'2035','action'=>'revoke','rows'=>[$key+['objectId'=>6,'expectedRevision'=>1,'reason'=>'stop']]];
    assertSameValue('revoked',$apply(json_encode($release)),'operator release');
    assertSameValue(['protected'=>1],$app->sync($history,$auto)['bindings'],'nightly replay cannot reactivate');
    assertSameValue(null,$app->resolve(6),'revocation retained');
} finally {
    $f->close();
}
