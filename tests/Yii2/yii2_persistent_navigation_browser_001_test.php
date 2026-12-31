<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require __DIR__ . '/ObjectQueueFixture.php';

$fixture = new ObjectQueueFixture(dirname(__DIR__, 2));
$http = $fixture->http;
$process = null;
try {
    $db = $fixture->db;
    $prefix = $fixture->p;
    $db->query("UPDATE {$prefix}fm2_pilot_roles SET code='manager' WHERE role_id=9201");
    $db->query("UPDATE {$prefix}fm2_assignment_orders SET registration_number=CONCAT('NAV-', id) WHERE status='registered'");
    foreach (['construction_control.read', 'otiz.manage', 'erp.factory_number.reconcile'] as $permission) {
        $fixture->insert($prefix . 'fm2_pilot_role_permissions', ['role_id' => 9201, 'permission' => $permission]);
    }
    for ($i = 1; $i <= 80; ++$i) {
        $fixture->object(451201 + $i, 6101 + $i);
    }
    // Installers and reconciliation require the same prefix for both sources.
    $columns = 'id,ordadr_address,entrance,regnumber,zavnumber,workdatestart,plan_finish_date';
    $db->query("INSERT INTO {$prefix}fm_maintable ($columns) SELECT $columns FROM fm_maintable");
    $http->start(extraEnvironment: [
        'FMONITOR_LEGACY_TABLE_PREFIX' => $prefix,
        'FMONITOR_SESSION_STATE_ROOT' => $http->artifacts,
    ]);
    $cookies = [];
    assertSameValue(303, $http->login($cookies)['status'], 'navigation fixture login');
    $before = $fixture->facts();
    $benchmark = getenv('FMONITOR_NAV_BENCHMARK') === '1';
    if ($benchmark) {
        // Run only on a dedicated MariaDB instance: Com_select is server-wide.
        $selects = static fn(): int => (int) $db->query("SHOW GLOBAL STATUS LIKE 'Com_select'")->fetch_row()[1];
        foreach (['/pilot/objects', '/pilot/address-register'] as $route) {
            $start = $selects();
            $response = $http->request('GET', $route, [], $cookies);
            assertSameValue(200, $response['status'], 'direct GET ' . $route);
            printf("%s SELECTs=%d HTML_bytes=%d\n", $route, $selects() - $start, strlen($response['body']));
        }
    }
    $process = proc_open(
        [getenv('FMONITOR_TEST_NODE_BINARY') ?: 'node', __DIR__ . '/persistent_navigation_browser.mjs'],
        [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR], $pipes, $fixture->root
    );
    if (!is_resource($process)) throw new TestFailure('SETUP_FAILURE navigation browser');
    fwrite($pipes[0], json_encode([
        'origin' => 'http://127.0.0.1:' . $http->server['port'],
        'cookies' => $cookies,
        'benchmark' => $benchmark,
        'playwright' => getenv('FMONITOR_TEST_PLAYWRIGHT_MODULE') ?: dirname($fixture->root) . '/shlz-ui/node_modules/playwright',
    ], JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $exit = proc_close($process);
    assertSameValue(0, $exit, 'persistent sidebar navigation');
    assertSameValue($before, $fixture->facts(), 'navigation does not change domain facts');
    echo "PASS: persistent Yii navigation\n";
} finally {
    if (is_resource($process)) proc_terminate($process);
    $fixture->close();
}
