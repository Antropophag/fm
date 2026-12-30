<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/InstallerDirectoryFixture.php';

function assignmentSheet(array $response): string
{
    assertSameValue(200, $response['status'], 'assignment workbook GET');
    $path = tempnam(sys_get_temp_dir(), 'fm-assignments-');
    try {
        file_put_contents($path, $response['body']);
        $zip = new ZipArchive();
        assertSameValue(true, $zip->open($path), 'xlsx archive');
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        return $xml;
    } finally {
        unlink($path);
    }
}

$export = '?export=assignments';
$fixture = new InstallerDirectoryFixture(dirname(__DIR__, 2));
try {
    $fixture->open();
    $http = $fixture->http;
    $catalog = $fixture->get('?status=employed&page=2')['body'];
    foreach (['Всего в справочнике', 'Найдено: 84', 'export=assignments'] as $label) {
        assertSameValue(true, str_contains($catalog, $label), $label);
    }
    $reader = [];
    $http->login($reader, 96);
    assertSameValue(403, $http->request('GET', '/pilot/installers'.$export, [], $reader)['status'], 'no original access');
    assertSameValue(400, $fixture->get('?export=unknown')['status'], 'unsupported export');
    $before = $http->facts();
    $sheet = assignmentSheet($fixture->get($export.'&page=2'));
    assertSameValue(7, substr_count($sheet, '<row '), 'one header and six effective assignments across all pages');
    foreach (['000001', 'ORDER-5001-1', 'ORDER-5010-1', 'DIR-5001', 'Адрес 5010', 'Бригадная', '43831'] as $value) {
        assertSameValue(true, str_contains($sheet, $value), 'legacy assignment: '.$value);
    }
    foreach (['ORDER-5011','ORDER-5012','ORDER-5013','ORDER-5014'] as $excluded) {
        assertSameValue(false, str_contains($sheet, $excluded), 'inactive order: '.$excluded);
    }
    $filtered = assignmentSheet($fixture->get($export.'&status=dismissed'));
    assertSameValue(2, substr_count($filtered, '<row '), 'filtered assignments');
    assertSameValue(true, str_contains($filtered, 'ORDER-5003-1'), 'dismissed but assigned');
    assertSameValue(1, substr_count(assignmentSheet($fixture->get($export.'&availability=free')), '<row '), 'no assignments: header only');
    assertSameValue($before, $http->facts(), 'export changes no facts');
} finally {
    $fixture->close();
}

$http = new PreopeningFixture(dirname(__DIR__, 2), seedNorm: true);
try {
    $http->insert($http->p.'fm2_pilot_role_permissions', ['role_id'=>1, 'permission'=>'installers.read']);
    $http->start(['FMONITOR_SESSION_STATE_ROOT'=>$http->artifacts]);
    $cookies = [];
    $http->login($cookies, 18);
    assertSameValue(303, $http->selection($cookies)['status'], 'native selection');
    assertSameValue(201, $http->upload($cookies, $http->metadata($cookies))['status'], 'original uploaded');
    $native = assignmentSheet($http->request('GET', '/pilot/installers'.$export, [], $cookies));
    foreach (['007001', 'FIXTURE-1C-DO', 'TEST-4512', 'Индивидуальная'] as $value) {
        assertSameValue(true, str_contains($native, $value), 'native assignment: '.$value);
    }
    assertSameValue(2, substr_count($native, '<row '), 'native application takes precedence');

    // Model an imported PDF with no upload intent. Restoration only supplies the number.
    $p = $http->p;
    $revision = $http->rows('fm2_assignment_order_original_revisions')[0];
    $application = $http->rows('fm2_assignment_order_applications')[0];
    $payload = [
        'installationCaseId'=>(int)$application['installation_case_id'], 'applicationId'=>(int)$application['application_id'],
        'objectId'=>4512, 'assignmentOrderId'=>81, 'originalRevisionId'=>$revision['revision_id'], 'signedPage'=>2,
        'documentDate'=>$revision['document_date'], 'externalDocumentNumber'=>'001-Р',
        'pdfSha256'=>$revision['pdf_sha256'], 'sourceSha256'=>str_repeat('a',64),
    ];
    $restore = new FMonitor2\AssignmentOrderOriginal\MariaDbRestoreHistoricalOrderNumbers($http->db,$p);
    $sheet = static fn(): string => assignmentSheet($http->request('GET', '/pilot/installers'.$export, [], $cookies));
    $intent = $http->rows('fm2_assignment_order_original_starts')[0];
    $http->db->query("DELETE FROM {$p}fm2_assignment_order_original_starts");
    assertSameValue(1,$restore->restore(18,[$payload],false)['inserted'],'restore missing number');
    assertSameValue(true,str_contains($sheet(),'001-Р'),'restored number in assignments export');
    $card = $http->request('GET','/pilot/objects/4512',[],$cookies);
    foreach (['001-Р','Восстановлен номер распоряжения'] as $label) assertSameValue(true,str_contains($card['body'],$label),'card: '.$label);
    $register = $http->request('GET','/pilot/address-register',[],$cookies);
    assertSameValue(200,$register['status'],'address register available');
    assertSameValue(true,str_contains($register['body'],'001-Р'),'restored number in address register');
    $restricted=[];
    $http->login($restricted,95);
    foreach (['/pilot/address-register','/pilot/objects/4512'] as $path) {
        $private = $http->request('GET',$path,[],$restricted);
        assertSameValue(200,$private['status'],'restricted page available');
        assertSameValue(false,str_contains($private['body'],'001-Р'),'no number without original access');
    }
    $inputs = new FMonitor2\Otiz\MariaDbNativePremiumInputs($http->db,$p,$p,static fn():string=>'2030-01-02T00:00:00Z');
    $assignment = $inputs->forDate('2030-01-01')[0]['sourceEvidence']['assignmentsByTab'][7001];
    assertSameValue(['001-Р',$revision['document_date']],[$assignment['number'],$assignment['date']],'OTIZ uses restored number without changing document date');
    assertSameValue(303,$http->selection($cookies,'11111111-1111-4111-8111-000000000221',[7002],'new_order',1)['status'],'next order');
    $template = new FMonitor2\AssignmentOrderComposition\MariaDbTemplateSource(new FMonitor2\AssignmentOrderComposition\MariaDbSelectionSql($http->db,$p));
    $next = (int)$http->db->query("SELECT MAX(assignment_order_id) FROM {$p}fm2_assignment_order_selections")->fetch_column();
    $source = $template->load((int)$application['installation_case_id'],$next);
    assertSameValue('001-Р',$template->input($source,'2030-01-01')['previousAssignmentOrder']['externalDocumentNumber'],'next order refers to restored document');
    assertSameValue([],$http->rows('fm2_assignment_order_original_starts'),'no synthetic upload intent');
    $http->db->query("UPDATE {$p}fm2_process_events SET payload_json=JSON_SET(payload_json,'$.pdfSha256',REPEAT('b',64)) WHERE event_type='order_external_number_restored'");
    assertSameValue(false,str_contains($sheet(),'001-Р'),'another PDF cannot supply a number');
    $http->db->query("UPDATE {$p}fm2_process_events SET payload_json=JSON_SET(payload_json,'$.pdfSha256','{$revision['pdf_sha256']}') WHERE event_type='order_external_number_restored'");
    $http->insert($p.'fm2_assignment_order_original_starts',$intent);
    assertSameValue(true,str_contains($sheet(),'FIXTURE-1C-DO'),'native number is authoritative');
} finally {
    $http->close();
}
echo "PASS: active assignment workbook and directory counts\n";
