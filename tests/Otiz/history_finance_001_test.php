<?php
declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';

use FMonitor2\InstallationProcess\InspectionHistoryVersionSchemaMigration;
use FMonitor2\Tests\Support\OtizContractFixture;

// Only the maintenance authority is simulated. The publisher and HTTP server share its read-only gate.
function prepareFinanceHistory(PreopeningFixture $http, string $root): void
{
    $db = $http->db;
    $p = $http->p;
    InspectionHistoryVersionSchemaMigration::apply($db, $p);
    $generation = bin2hex(random_bytes(16));
    $db->query("INSERT INTO {$p}fm2_checklist_generation VALUES (1,UNHEX('$generation'))");
    $db->query("UPDATE {$p}fm2_checklist_revisions SET history_version=1 WHERE installation_case_id=6101");
    assertSameValue(1, $db->affected_rows, 'initialize the inspected case');

    $control = $root.'/control';
    mkdir($control, 0700);
    mkdir($root.'/index', 0700);
    touch($control.'/gate.lock');
    file_put_contents($control.'/state.json', json_encode([
        'phase'=>'active', 'source'=>'finance', 'generation'=>$generation,
    ], JSON_THROW_ON_ERROR));
    chmod($control.'/state.json', 0440);
    chmod($control.'/gate.lock', 0440);
    chmod($control, 0550);
    $env = [
        'FMONITOR_INSPECTION_WRITE_MODE'=>'atomic', 'FMONITOR_OTIZ_HISTORY_CONTROL'=>$control,
        'FMONITOR_OTIZ_HISTORY_SOURCE'=>'finance', 'FMONITOR_OTIZ_HISTORY_DIR'=>$root.'/index',
        'FMONITOR_OTIZ_DISPLAY_KEY'=>bin2hex(random_bytes(32)),
    ];
    $process = proc_open([PHP_BINARY, $http->root.'/bin/yii', 'otiz-display/prepare', '--interactive=0'],
        [1=>['pipe','w']], $pipes, $http->root, $env + $http->environment());
    $count = trim(stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    assertSameValue([0, '1'], [proc_close($process), $count], 'publish one versioned admission');
    $http->start($env, replaceExisting: true);
}

function financeWorkbook(array $response, string $path, string $label, string $hash): void
{
    assertSameValue(200, $response['status'], $label);
    file_put_contents($path, $response['body']);
    $zip = new ZipArchive();
    assertSameValue(true, $zip->open($path), 'real XLSX archive');
    try {
        $sheets = '';
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            if (str_starts_with($zip->getNameIndex($i), 'xl/worksheets/')) $sheets .= $zip->getFromIndex($i);
        }
        foreach ([$label, $hash, 'case-6101-item-28'] as $value) {
            assertSameValue(true, str_contains($sheets, $value), "workbook retains $value");
        }
    } finally {
        $zip->close();
    }
}

$fixture = new InspectionFixture(dirname(__DIR__, 2));
$http = $fixture->http;
$db = $http->db;
$p = $http->p;
$root = realpath($http->artifacts) ?: $http->artifacts;
try {
    $fixture->open();
    OtizContractFixture::seed($http, 30);
    $db->query("INSERT INTO {$p}fm2_pilot_role_permissions(role_id,permission) VALUES(7,'composition_mismatch.produce')");
    $card = json_decode($db->query("SELECT payload_json FROM {$p}fm2_pilot_object_details WHERE object_id=4512")->fetch_column(), true, flags: JSON_THROW_ON_ERROR);
    $card['fields']['lift_type'] = ['raw'=>'1', 'display'=>'Пассажирский'];
    $json = json_encode($card, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512")
        ->execute([$json, hash('sha256', $json)]);
    $db->query("UPDATE {$p}fm_maintable SET plan_finish_date='2026-10-01' WHERE id=4512");
    $csrf = InspectionFixture::csrf($fixture->page());
    foreach (range(28, 36) as $revision => $item) {
        $op = InspectionFixture::operation(20000 + $item, $revision, $item);
        $op['deviceTime'] = '2026-09-03T10:00:00+03:00';
        InspectionFixture::result($fixture->send($op, $csrf), 200, 'accepted');
    }
    prepareFinanceHistory($http, $root);

    $cookies = [];
    assertSameValue(303, $http->login($cookies, 96)['status'], 'OTiZ login');
    $post = static function (string $path, array $fields) use ($http, &$cookies): array {
        static $serial = 1;
        return $http->form($path, $fields + ['_csrf'=>$http->token($cookies),
            'operationId'=>sprintf('dddddddd-dddd-4ddd-8ddd-%012d', $serial++)], $cookies);
    };
    $get = static function (string $path) use ($http, &$cookies): array {
        return $http->request('GET', $path, [], $cookies);
    };
    $created = $post('/pilot/otiz/calculations', ['reportDate'=>'2026-09-10']);
    assertSameValue(303, $created['status'], 'create from checklist');
    $draft = $http->rows('fm2_otiz_calculation_revisions')[0];
    $path = '/pilot/otiz/calculations/'.$draft['id'];
    assertSameValue(303, $post($path.'/accept', ['expectedRevision'=>$draft['revision']])['status'], 'accept');
    $accepted = $http->rows('fm2_otiz_calculation_revisions')[0];
    assertSameValue('accepted', $accepted['status'], 'saved calculation');
    $hash = hash('sha256', $accepted['projection_json']);
    assertSameValue(9750000, array_sum(array_column($http->rows('fm2_otiz_recipient_obligations'), 'amount_cents')), 'payable obligations');
    assertSameValue(['draft_created','accepted'], array_column($http->rows('fm2_otiz_v2_events'), 'event_type'), 'original audit');
    $audit = static function () use ($http): array {
        $result = [];
        foreach (['calculation_revisions','v2_events','v2_operations','entitlement_claims','entitlement_frontiers',
                  'recipient_obligations','payment_facts','payment_allocations','payment_reversals'] as $table) {
            $result[$table] = hash('sha256', serialize($http->rows('fm2_otiz_'.$table)));
        }
        return $result;
    };
    $before = $audit();
    $payment = $path.'/export.xlsx?mode=payment';
    financeWorkbook($get($payment), $root.'/export.xlsx', 'Реестр к выплате', $hash);
    $offset = filesize($root.'/server.log');
    $register = $get('/pilot/otiz/payments?filter=waiting&year=all');
    assertSameValue(200, $register['status'], 'waiting register');
    assertSameValue(true, str_contains($register['body'], 'href="'.$path.'"'), 'accepted calculation shown');
    foreach (['Несоответствие состава', 'Основание выплаты не подтверждено'] as $reason) {
        assertSameValue(false, str_contains($register['body'], $reason), 'register shows no admission block');
    }
    $log = file_get_contents($root.'/server.log', offset: $offset);
    assertSameValue(true, str_contains($log, 'OTIZ_DISPLAY_READ requested=1 external=0 skipped=0 index_readable=1 hits=1 misses=0'), 'register reused the versioned allow');

    // Another actor records a blocking incident. Do not refresh the register or rebuild the index.
    $application = $http->rows('fm2_assignment_order_applications')[0];
    $blocked = $http->form('/pilot/otiz/admission', [
        '_csrf'=>$http->token($fixture->cookies), 'operationId'=>'eeeeeeee-eeee-4eee-8eee-000000000001',
        'objectId'=>4512, 'incidentId'=>'finance-incident', 'sourceRevision'=>'finance-block',
        'decision'=>'blocked', 'reasonCode'=>'COMPOSITION_MISMATCH',
        'acceptedOriginalId'=>$application['original_revision_id'], 'applicationId'=>$application['application_id'],
        'effectiveAttributionRevision'=>$application['composition_sha256'],
    ], $fixture->cookies);
    assertSameValue(200, $blocked['status'], 'independent producer changes admission');
    $events = $http->rows('fm2_otiz_admission_events');
    assertSameValue(['blocked'], array_column($events, 'decision'), 'producer audit');
    $denied = $post($path.'/payments', ['expectedRevision'=>$accepted['revision'], 'paymentDate'=>'2026-09-10']);
    assertSameValue(409, $denied['status'], 'payment rechecks admission');
    assertSameValue(true, str_contains($denied['body'], 'Состав изменился'), 'composition mismatch, not a stale revision');
    assertSameValue([], $http->rows('fm2_otiz_payment_facts'), 'no payment');
    $export = $get($payment);
    assertSameValue([409, '', false], [$export['status'], $export['body'], isset($export['headers']['content-disposition'])], 'no payment file');
    financeWorkbook($get($path.'/export.xlsx?mode=history'), $root.'/export.xlsx', 'Историческая выгрузка', $hash);
    assertSameValue($before, $audit(), 'financial audit, obligations and payment ledger unchanged');
    assertSameValue($events, $http->rows('fm2_otiz_admission_events'), 'blocking incident intact');
    echo "PASS versioned register hits=1, payment and payment XLSX denied, history and audit retained\n";
} finally {
    $fixture->close();
    if (is_file($root.'/export.xlsx')) unlink($root.'/export.xlsx');
    foreach (['control','index'] as $dir) {
        if (!is_dir($root.'/'.$dir)) continue;
        chmod($root.'/'.$dir, 0700);
        foreach (glob($root.'/'.$dir.'/*') as $file) unlink($file);
        rmdir($root.'/'.$dir);
    }
}
