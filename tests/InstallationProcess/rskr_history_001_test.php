<?php
declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';

use FMonitor2\InstallationProcess\RskrHistoryApplication;
use FMonitor2\InstallationProcess\MariaDbRskrHistoryStore;
use FMonitor2\InstallationProcess\RskrHistorySchemaMigration;
use FMonitor2\Tests\Support\IdentityRegistryTestDatabase;

$f = new IdentityRegistryTestDatabase('ext_');
try {
    $db = $f->connection;
    RskrHistorySchemaMigration::apply($db, $f->prefix);
    $db->query('CREATE TEMPORARY TABLE ext_fm2_pilot_users(user_id INT, status INT, activation_state VARCHAR(20))');
    $db->query("INSERT INTO ext_fm2_pilot_users VALUES(5,1,'active'),(6,0,'active')");
    $app = new RskrHistoryApplication(new MariaDbRskrHistoryStore($db, $f->prefix, 5, 'TEST', '2035'));
    $row = ['line'=>7,'reg'=>'007','unom'=>'10','status'=>'exact'];
    $input = ['format'=>'rskr-plan-08-05/v1','contract'=>'TEST','year'=>'2035','snapshot'=>'2025-01-02T03:00:00+03:00',
        'sources'=>['plan'=>hash('sha256','plan'),'08'=>hash('sha256','08'),'05'=>hash('sha256','05')],
        'rows'=>[$row+['kind'=>'design','line05'=>22,'line08'=>14,'workId'=>'101'],
                 $row+['kind'=>'replacement','line05'=>23,'line08'=>15,'workId'=>'201']]];
    $blocked = new RskrHistoryApplication(new MariaDbRskrHistoryStore($db, $f->prefix, 6, 'TEST', '2035'));
    assertSameValue('forbidden',$blocked->record($input)['status'],'inactive user');
    assertSameValue('forbidden',$app->record(['contract'=>'OTHER']+$input)['status'],'contract boundary');
    assertSameValue('forbidden',$app->record(['year'=>'2036']+$input)['status'],'program boundary');
    assertSameValue('invalid',$app->record(['snapshot'=>'2025-02-31T00:00:00Z']+$input)['status'],'invalid stamp');
    assertSameValue('invalid',$app->record(['actorId'=>9]+$input)['status'],'no actor override');
    $bad = $input;
    $bad['rows'][1]['workId'] = '101';
    assertSameValue('invalid',$app->record($bad)['status'],'shared work ID');
    $bad = $input;
    foreach ($input['rows'] as $entry) {
        $bad['rows'][] = ['line'=>8,'reg'=>'007','unom'=>'11','kind'=>$entry['kind'],
            'status'=>'ambiguous','reason'=>'несколько кандидатов'];
    }
    assertSameValue('invalid',$app->record($bad)['status'],'no exact binding across houses');
    $db->begin_transaction();
    assertSameValue('ambient_transaction',$app->record($input)['status'],'no nested commit');
    $db->rollback();
    $first = $app->record($input);
    assertSameValue('applied',$first['status'],'first import');
    $replay = $app->record(['snapshot'=>'2025-01-04T00:00:00Z']+$input);
    assertSameValue(['status'=>'replayed','batchId'=>$first['batchId']],$replay,'same bytes');
    $input['sources']['05'] = hash('sha256','correction');
    $input['rows'][0]['workId'] = '102';
    assertSameValue('applied',$app->record($input)['status'],'same snapshot correction');
    $input['sources']['05'] = hash('sha256','older');
    $input['snapshot'] = '2025-01-01T23:59:59Z';
    $input['rows'][0]['workId'] = '103';
    assertSameValue('applied',$app->record($input)['status'],'late version');
    $input['sources']['05'] = hash('sha256','partial');
    $input['snapshot'] = '2025-01-05T00:00:00Z';
    $input['rows'][0] = ['status'=>'missing','kind'=>'design','reason'=>'нет строки №05']+$row;
    assertSameValue('applied',$app->record($input)['status'],'missing position retained');
    $current = $app->latestConfirmed('007','10','design');
    assertSameValue('102',$current['evidence']['workId'],'late and missing cannot displace correction');
    assertSameValue('2025-01-02T00:00:00Z',$current['snapshot_at'],'timestamp UTC');
    assertSameValue('201',$app->latestConfirmed('007','10','replacement')['evidence']['workId'],'separate work');
    assertSameValue(null,$app->latestConfirmed('7','10','design'),'leading zero preserved');
    assertSameValue(null,$app->latestConfirmed('007','11','design'),'different house');
    $db->query("CREATE TRIGGER ext_partial BEFORE INSERT ON ext_fm2_rskr_observations FOR EACH ROW
        BEGIN IF NEW.work_kind='replacement' THEN SIGNAL SQLSTATE '45000'; END IF; END");
    $input['sources']['05'] = hash('sha256','broken');
    assertSameValue('failed',$app->record($input)['status'],'partial write rolled back');
    assertSameValue(4,(int)$db->query('SELECT COUNT(*) FROM ext_fm2_rskr_batches')->fetch_column(),'batch count');
    assertSameValue(8,(int)$db->query('SELECT COUNT(*) FROM ext_fm2_rskr_observations')->fetch_column(),'history preserved');
    $db->query('DROP TRIGGER ext_partial');
    $input['format'] = 'rskr-plan-08-05-tmc/v2';
    $input['sources']['tmc'] = hash('sha256','tmc');
    $input['rows'][0] = $row + ['kind'=>'design','line05'=>22,'line08'=>14,'workId'=>'102','facts'=>[
        'contractStart'=>'2024-12','contractEnd'=>'2025-01-03','plan08Start'=>null,'plan08End'=>null,
        'psdPlanStart'=>'2024-12-01','psdPlanEnd'=>'2025-01-03','psdActualStart'=>null,'psdActualEnd'=>null,
        'tzkPlanStart'=>null,'tzkPlanEnd'=>null,'tzkActualStart'=>null,'tzkActualEnd'=>null,
        'act'=>true,'firstAct'=>'2025-01-03','lastAct'=>'2025-01-03']];
    $input['rows'][1]['facts'] = ['result'=>'matched','lines'=>[16,17],'psdStatus'=>null,'psdChanged'=>null,
        'tzkStatus'=>'Замечания','tzkChanged'=>'2025-01-04T12:15:00'];
    foreach (['tzkActualEnd'=>'2025-01-03','contractStart'=>'2024-13','firstAct'=>'2025-02-31'] as $key=>$value) {
        $bad = $input;
        $bad['rows'][0]['facts'][$key] = $value;
        assertSameValue('invalid',$app->record($bad)['status'],'invalid or unsupported date');
    }
    assertSameValue('applied',$app->record($input)['status'],'acceptance independent of status');
    foreach ($input['rows'] as $item) {
        $saved = $app->latestConfirmed('007','10',$item['kind']);
        assertSameValue($item['facts'],$saved['evidence']['facts'],'exact facts including nulls');
    }

    $v3 = ['format'=>'rskr-plan-08-05-tmc/v3'] + $input;
    $operations = ['planStart'=>'2024-02-29','planEnd'=>null,'actualStart'=>null,'actualEnd'=>null,
        'progress'=>0,'status'=>null,'firstAct'=>'2025-01-03','lastAct'=>null,'events'=>null,'documents'=>null];
    $v3['rows'][1]['facts']['operations'] = $operations;
    assertSameValue('forbidden',$blocked->record($v3)['status'],'no v3 for inactive operator');
    assertSameValue('forbidden',$app->record(['contract'=>'OTHER']+$v3)['status'],'v3 contract boundary');
    $firstV3 = $app->record($v3);
    assertSameValue('applied',$firstV3['status'],'same four sources can add operations to v2');
    $v3['sources'] = array_reverse($v3['sources'], true);
    assertSameValue(['status'=>'replayed','batchId'=>$firstV3['batchId']],$app->record($v3),'v3 source order irrelevant');
    $bad = $v3;
    unset($bad['rows'][1]['facts']['operations']);
    assertSameValue('invalid',$app->record($bad)['status'],'operations required');
    assertSameValue('invalid',$app->record(['format'=>$input['format']]+$v3)['status'],'v2 remains closed');
    foreach (['01','КР','KR','extra'] as $name) {
        $bad = $v3;
        $bad['sources'][$name] = hash('sha256',$name);
        assertSameValue('invalid',$app->record($bad)['status'],'unknown source or missing list: '.$name);
        $bad['rows'][1]['facts']['operations']['events'] = [];
        $bad['rows'][1]['facts']['operations']['documents'] = [];
        assertSameValue('invalid',$app->record($bad)['status'],'no list without source: '.$name);
    }
    $event = ['type'=>'pause','date'=>'2025-01-01','reason'=>str_repeat('Я',300)];
    $document = ['type'=>str_repeat('Д',300),'date'=>null,'number'=>str_repeat('Н',100),'status'=>null,'created'=>'2025-01-04'];
    $v3['sources'] += ['01'=>hash('sha256','01'),'КР'=>hash('sha256','КР')];
    $operations = ['progress'=>99.5,'status'=>str_repeat('С',200),
        'events'=>[$event,['type'=>'resume','reason'=>null]+$event,['type'=>'downtime']+$event],
        'documents'=>[$document]] + $operations;
    $v3['rows'][1]['facts'] = ['result'=>'conflict','operations'=>$operations];
    assertSameValue('applied',$app->record($v3)['status'],'events independent of TMC conflict');
    assertSameValue($v3['rows'][1]['facts'],$app->latestConfirmed('007','10','replacement')['evidence']['facts'],'all fields retained');
    foreach ([['progress'=>-1],['progress'=>100.1],['progress'=>'50'],['progress'=>false],['progress'=>INF],
        ['status'=>'WWW.EXAMPLE.INVALID'],['status'=>str_repeat('я',201)],['status'=>true],['planStart'=>'2023-02-29'],['lastAct'=>'2025-01'],
        ['actualEnd'=>"2025-01-01\0"],['workId'=>'201'],['events'=>null],['documents'=>null],['events'=>[$event['type']]],
        ['events'=>[1=>$event]],['documents'=>[$document,42]],['documents'=>['invalid'=>$document]]] as $patch) {
        $bad = $v3;
        $bad['rows'][1]['facts']['operations'] = $patch + $operations;
        assertSameValue('invalid',$app->record($bad)['status'],'invalid operations: '.array_key_first($patch));
    }
    foreach (['events'=>[['type'=>'stop'],['date'=>null],['date'=>'2025-02-30'],['reason'=>'https://example.invalid'],['reason'=>str_repeat('я',301)],['secret'=>1]],
        'documents'=>[['type'=>''],['number'=>'MAILTO:a@example.invalid'],['type'=>str_repeat('я',301)],['number'=>str_repeat('1',101)],['status'=>123],
            ['date'=>'2025-03-01T00:00:00'],['created'=>'2025-01'],['secret'=>1]]] as $field=>$patches) {
        foreach ($patches as $patch) {
            $bad = $v3;
            $bad['rows'][1]['facts']['operations'][$field][0] = $patch + $operations[$field][0];
            assertSameValue('invalid',$app->record($bad)['status'],'invalid '.$field.': '.array_key_first($patch));
        }
    }
    $db->query("UPDATE ext_fm2_rskr_observations SET evidence=JSON_SET(evidence,'$.facts.operations.progress',-1)
        WHERE work_kind='replacement' AND batch_id=(SELECT MAX(id) FROM ext_fm2_rskr_batches)");
    assertSameValue(null,$app->latestConfirmed('007','10','replacement'),'corrupt evidence is not confirmed');
} finally {
    $f->close();
}
