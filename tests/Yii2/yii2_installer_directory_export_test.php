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

$http = new PreopeningFixture(dirname(__DIR__, 2));
try {
    $http->insert($http->p.'fm2_pilot_role_permissions', ['role_id'=>1, 'permission'=>'installers.read']);
    $http->start();
    $cookies = [];
    $http->login($cookies, 18);
    assertSameValue(303, $http->selection($cookies)['status'], 'native selection');
    assertSameValue(201, $http->upload($cookies, $http->metadata($cookies))['status'], 'original uploaded');
    $native = assignmentSheet($http->request('GET', '/pilot/installers'.$export, [], $cookies));
    foreach (['007001', 'FIXTURE-1C-DO', 'TEST-4512', 'Индивидуальная'] as $value) {
        assertSameValue(true, str_contains($native, $value), 'native assignment: '.$value);
    }
    assertSameValue(2, substr_count($native, '<row '), 'native application takes precedence');
} finally {
    $http->close();
}
echo "PASS: active assignment workbook and directory counts\n";
