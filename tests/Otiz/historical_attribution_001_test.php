<?php

declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';

use FMonitor2\Otiz\{MariaDbNativePremiumInputs, OtizSettlementV2DraftBuilder};
use FMonitor2\Tests\Support\OtizContractFixture;

$fixture = null;
$connection = null;
try {
    $fixture = new InspectionFixture(dirname(__DIR__, 2));
    $fixture->open();
    $http = $fixture->http;
    OtizContractFixture::seed($http, 4);
    $db = $http->db;
    $p = $http->p;
    $payload = json_decode($db->query("SELECT payload_json FROM {$p}fm2_pilot_object_details WHERE object_id=4512")->fetch_column(), true, flags: JSON_THROW_ON_ERROR);
    $payload['fields']['pitmaterial'] = ['raw'=>'41', 'display'=>'железобетон'];
    $payload['fields']['lift_type'] = ['raw'=>'1', 'display'=>'пассажирский'];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512")->execute([$json, hash('sha256', $json)]);

    $csrf = InspectionFixture::csrf($fixture->page());
    $operation = InspectionFixture::operation();
    $operation['deviceTime'] = '2026-09-03T10:00:00+03:00';
    $operation['installerTabIds'] = [7001];
    InspectionFixture::result($fixture->send($operation, $csrf), 200, 'accepted');
    // Freeze receipt time independently of the real HTTP fixture's wall clock.
    $db->prepare("UPDATE {$p}fm2_checklist_operations SET server_received_at=? WHERE client_operation_id=?")
        ->execute(['2026-09-10T12:00:00+03:00', $operation['clientOperationId']]);

    $reader = new MariaDbNativePremiumInputs($db, $p, $p, static fn(): string => '2026-09-20T12:00:00+03:00');
    $row = $reader->forDate('2026-09-03')[0];
    assertSameValue([], $row['issues'], 'An assigned installer without work on the report date does not block the actual contributor');
    assertSameValue(['7001'], array_column($row['team'], 'tab'), 'Historical calculation contains only actual contributors, not the whole current order');
    assertSameValue([200], array_column($row['team'], 'contribution'), 'No contribution is invented for the second assigned installer');
    assertSameValue(true, is_array($row['operands']), 'Proven historical work remains calculable');
    assertSameValue('2026-09-02', $row['sourceEvidence']['composition']['effectiveDate'], 'Signed appendix date, not the later upload date, determines historical composition');
    $later = InspectionFixture::operation(2, 1, 29);
    $later['deviceTime'] = '2026-09-16T10:00:00+03:00';
    $later['installerTabIds'] = [7002];
    InspectionFixture::result($fixture->send($later, $csrf), 200, 'accepted');
    $db->prepare("UPDATE {$p}fm2_checklist_operations SET server_received_at=? WHERE client_operation_id=?")
        ->execute(['2026-09-17T12:00:00+03:00', $later['clientOperationId']]);

    // Fixture for a later applied order: historical completion/attribution rows stay intact.
    $application = $db->query("SELECT * FROM {$p}fm2_assignment_order_applications WHERE object_id=4512 ORDER BY application_sequence DESC LIMIT 1")->fetch_assoc();
    $snapshot = json_decode($application['selected_snapshot_json'], true, flags: JSON_THROW_ON_ERROR);
    $snapshot['selectedInstallers'] = array_values(array_filter($snapshot['selectedInstallers'], static fn(array $i): bool => (int)$i['tabId'] === 7002));
    $composition = ['caseId'=>6101, 'compositionIdentity'=>$application['composition_identity'], 'engineerUserId'=>(int)$snapshot['selectedEngineer']['userId'], 'installers'=>[7002], 'orderId'=>(int)$application['assignment_order_id']];
    $db->prepare("UPDATE {$p}fm2_assignment_order_applications SET selected_snapshot_json=?,composition_sha256=?,document_date=? WHERE application_id=?")
        ->execute([json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), hash('sha256', json_encode($composition, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), '2026-09-15', $application['application_id']]);
    $db->query("UPDATE {$p}fm2_assignment_order_original_starts SET appendix_start_date='2026-09-15' WHERE installation_case_id=6101");
    $historical = $reader->forDate('2026-09-03')[0];
    assertSameValue([], $historical['issues'], 'A later order does not invalidate proven work by the former installer');
    assertSameValue(null, $historical['sourceEvidence']['composition'], 'A future-dated order is not presented as the composition on the report date');
    assertSameValue([], $historical['sourceEvidence']['assignmentsByTab'], 'Future order cannot supply assignment columns');
    assertSameValue(['7001'], array_column($historical['team'], 'tab'), 'Former installer remains the historical contributor after a crew change');
    assertSameValue([200], array_column($historical['team'], 'contribution'), 'Later work does not enter the earlier calculation');
    $current = $reader->forDate('2026-09-18')[0];
    assertSameValue(['7001', '7002'], array_column($current['team'], 'tab'), 'Cumulative evidence retains both historical and new contributors');
    assertSameValue([7002], array_keys($current['sourceEvidence']['assignmentsByTab']), 'Current order cannot be assigned to an unlisted former installer');
    assertSameValue('individual', $current['sourceEvidence']['assignmentsByTab'][7002]['form'], 'One installer on the order even when the calculation includes two recipients');
    assertSameValue([200, 200], array_column($current['team'], 'contribution'), 'Each contributor retains only their proven work');
    $db->prepare("DELETE FROM {$p}fm2_checklist_operation_installers WHERE client_operation_id=?")
        ->execute([$operation['clientOperationId']]);
    $blocked = $reader->forDate('2026-09-18')[0];
    assertSameValue(['CHECKLIST_ATTRIBUTION_ABSENT'], array_column($blocked['issues'], 'code'), 'A completed item without an executor still blocks allocation');
    assertSameValue(null, $blocked['operands'], 'Partial evidence cannot be used for a payable premium');
    $connection = new yii\db\Connection([
        'dsn'=>'mysql:host='.(getenv('FMONITOR_TEST_DB_HOST') ?: '127.0.0.1').';port='.(getenv('FMONITOR_TEST_DB_PORT') ?: '23306').';dbname='.$http->database,
        'username'=>getenv('FMONITOR_TEST_DB_ADMIN_USER') ?: 'root',
        'password'=>getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD') ?: 'fmonitor2_test_root_local',
        'charset'=>'utf8mb4',
    ]);
    $builder = new OtizSettlementV2DraftBuilder($connection, $p, $p, static fn(): string => '2026-09-20T12:00:00+03:00');
    $object = $builder->build(96, '2026-09-18')['objects'][0];
    assertSameValue('blocked', $object['calculationState'], 'Known deadline does not remove the allocation blocker');
    assertSameValue([13, 8700], [$object['daysLate'], $object['kssBp']], 'Proven deadline remains visible despite unrelated attribution failure');
    $db->query("UPDATE {$p}fm2_process_events SET payload_json=JSON_SET(payload_json,'$.days',0) WHERE event_type='contract_norm_recorded'");
    $invalid = $builder->build(96, '2026-09-18')['objects'][0];
    assertSameValue([null, null], [$invalid['daysLate'], $invalid['kssBp']], 'Invalid deadline evidence is never replaced by zero days or Kss one');
    echo "historical_attribution_001_test: OK\n";
} finally {
    if ($connection !== null) $connection->close();
    if ($fixture !== null) $fixture->close();
}
