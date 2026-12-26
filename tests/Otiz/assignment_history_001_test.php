<?php

declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';

use FMonitor2\Otiz\MariaDbNativePremiumInputs;
use FMonitor2\Tests\Support\OtizContractFixture;

$fixture = new InspectionFixture(dirname(__DIR__, 2));
try {
    $fixture->open();
    $http = $fixture->http;
    OtizContractFixture::seed($http, 4);
    $reader = new MariaDbNativePremiumInputs($http->db, $http->p, $http->p, static fn(): string => '2026-09-20T12:00:00+03:00');
    $assignments = static fn(string $date): array => $reader->forDate($date)[0]['sourceEvidence']['assignmentsByTab'];
    $first = $assignments('2026-09-10');
    assertSameValue([7001, 7002], array_keys($first), 'First signed roster');

    $cookies = [];
    $http->login($cookies);
    $selection = $http->selection($cookies, '11111111-1111-4111-8111-000000001101', [7002], 'new_order', 1);
    assertSameValue(303, $selection['status'], 'New individual assignment');
    $order = (int) $http->db->query("SELECT MAX(assignment_order_id) FROM {$http->p}fm2_assignment_order_selections")->fetch_column();
    $metadata = $http->metadata($cookies, '22222222-2222-4222-8222-000000001102');
    $metadata['externalDocumentNumber'] = 'TEST-002';
    $metadata['appendixStartDate'] = '2026-09-12';
    assertSameValue(201, $http->upload($cookies, $metadata, order: $order)['status'], 'Apply second original');

    assertSameValue($first, $assignments('2026-09-10'), 'Later order cannot change historical report');
    $latest = $assignments('2026-09-20');
    assertSameValue($first[7001], $latest[7001], 'Former installer keeps the last order that included them');
    assertSameValue(['TEST-002', 'individual'], [$latest[7002]['number'], $latest[7002]['form']], 'Continuing installer gets the new order');
    echo "assignment_history_001_test: OK\n";
} finally {
    $fixture->close();
}
