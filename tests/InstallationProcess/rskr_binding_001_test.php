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
} finally {
    $f->close();
}
