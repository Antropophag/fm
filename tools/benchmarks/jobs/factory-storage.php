<?php
declare(strict_types=1);

$root = dirname(__DIR__, 3);
require $root.'/tests/bootstrap.php';
require $root.'/tests/Support/FactoryNumberReconciliationFixture.php';

$f = new FactoryNumberReconciliationFixture(false);
try {
    $db = $f->web->db;
    $prefix = $f->web->p.'fm2_factory_';
    $input = $f->input;
    $row = $input['source']['rows'][0];
    $object = $input['targets']['objects'][0];
    for ($i = 0; $i < 500; ++$i) {
        $number = (string)(1000 + $i);
        $input['targets']['houses'][$i] = [
            'id'=>"house-$i", 'house'=>$number, 'fiasId'=>$f::id(1000+$i),
        ] + $f->input['targets']['houses'][0];
        $input['source']['rows'][$i] = [
            'surveyId'=>"survey-$i", 'orderId'=>"order-$i", 'unitId'=>"unit-$i",
            'rawAddress'=>str_replace(['д 10', 'подъезд 1а'], ["д $number", 'подъезд 2'], $row['rawAddress']),
            'factoryNumber'=>sprintf('%05d.26', 10000 + $i),
        ] + $row;
        $input['targets']['objects'][$i] = [
            'houseId'=>"house-$i", 'objectId'=>5000+$i, 'registrationNumber'=>"TEST-$i",
            'readableAddress'=>str_replace('д. 10', "д. $number", $object['readableAddress']),
        ] + $object;
    }
    assertSameValue('applied', $f->publisher->publish($f->scope, $f::id(99), 0, $input)['status'], 'seed');
    $survey = [];
    foreach ($input['source']['rows'] as $i=>$source) {
        $survey[] = [
            'survey_id'=>$f::id(2000+$i), 'number'=>$source['factoryNumber'], 'address'=>$source['rawAddress'],
            'capacity_ref'=>'capacity-630', 'speed_ref'=>'speed-1', 'stops_ref'=>'stops-9',
            'deleted'=>false, 'test_order'=>false, 'posted'=>true, 'modified_at'=>$input['source']['observedAt'],
            'separate_address'=>null, 'entrance'=>'2', 'address_ref'=>null, 'contract_ref'=>null,
            'model_ref'=>null, 'project'=>null,
        ];
    }
    $daily = new FMonitor2\InstallationProcess\FactoryNumberDailyApplication(
        new FMonitor2\InstallationProcess\MariaDbFactoryNumberDailyStore($db, $f->web->p),
        static function () use (&$survey, $input): array {
            return ['status'=>'complete', 'survey'=>$survey, 'orders'=>[], 'orderLines'=>[],
                'fingerprint'=>hash('sha256', json_encode($survey, JSON_THROW_ON_ERROR)),
                'observedAt'=>$input['source']['observedAt']];
        },
        static fn(array $snapshot)=>$snapshot,
        static fn()=>$input['now'],
    );
    $revision = 1;
    $index = 0;
    foreach (['initial','same','changed','same','changed','same','changed'] as $case) {
        if ($case === 'changed') $survey[0]['number'] = "9000$revision.26";
        $run = $f::id(++$index);
        $start = hrtime(true);
        $result = $daily->execute(['scopeKey'=>$f->scope, 'runId'=>$run, 'kind'=>'daily', 'requestedRevision'=>0]);
        $ms = (hrtime(true) - $start) / 1e6;
        assertSameValue($case === 'same' ? 'unchanged' : 'published', $result['status'], 'daily');
        if ($case !== 'same') ++$revision;
        assertSameValue($revision, $result['revision'], 'revision');
        $report = ['case'=>$case, 'ms'=>round($ms, 2)];
        foreach (['projection_rows'=>'row_json', 'match_chunks'=>'payload_json'] as $table=>$field) {
            $stats = $db->query("SELECT COUNT(*), COALESCE(SUM(OCTET_LENGTH($field)),0)
                FROM `$prefix$table` WHERE run_id='$run'")->fetch_row();
            assertSameValue($case === 'same', (int)$stats[0] === 0, $table);
            $report[$table] = array_map('intval', $stats);
        }
        echo json_encode($report, JSON_THROW_ON_ERROR).PHP_EOL;
    }
} finally {
    $f->close();
}
