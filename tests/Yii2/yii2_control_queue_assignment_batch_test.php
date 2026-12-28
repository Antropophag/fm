<?php
declare(strict_types=1);

use FMonitor2\InspectionEvidence\MariaDbYiiChecklist;
use FMonitor2\InstallationProcess\MariaDbControlEngineerAssignmentReader;

require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/InspectionFixture.php';

$fixture = null;
try {
    $fixture = new InspectionFixture(dirname(__DIR__, 2));
    $fixture->open();
    $f = $fixture->http;
    $db = $f->db;
    $p = $f->p;
    $history = $p.'fm2_control_engineer_assignments';
    $object = $db->query("SELECT * FROM {$p}fm_maintable WHERE id=4512")->fetch_assoc();
    $case = $f->rows('fm2_installation_cases')[0];
    $assignment = $f->rows('fm2_control_engineer_assignments')[0];
    unset($assignment['assignment_id']);
    // The signed order must win even when the previous standalone engineer differs.
    $db->query("UPDATE $history SET engineer_user_id=94 WHERE installation_case_id=6101");
    for ($i = 1; $i < 50; ++$i) {
        $id = 4512 + $i;
        $caseId = 6101 + $i;
        $f->insert($p.'fm_maintable', array_replace($object, ['id'=>$id, 'regnumber'=>'BATCH-'.$i, 'responsstroicontrol'=>94]));
        $f->insert($p.'fm2_installation_cases', array_replace($case, ['id'=>$caseId, 'legacy_installation_object_id'=>$id]));
        if ($i < 30) {
            $row = array_replace($assignment, [
                'installation_case_id'=>$caseId, 'object_id'=>$id, 'engineer_user_id'=>94,
                'assignment_source'=>$i === 1 ? 'manual' : 'legacy_fmonitor',
                'request_id'=>sprintf('11111111-1111-4111-8111-%012d', 100+$i),
            ]);
            $f->insert($history, $row);
            if ($i === 1) {
                $f->insert($history, array_replace($row, [
                    'assignment_sequence'=>2, 'previous_assignment_id'=>$db->insert_id, 'previous_engineer_user_id'=>94,
                    'engineer_user_id'=>73, 'request_id'=>'22222222-2222-4222-8222-000000000200',
                ]));
            }
        } elseif ($i >= 40) {
            foreach (['pto_act', 'declaration'] as $type) {
                $f->insert($p.'fm2_pilot_completion_facts', [
                    'installation_case_id'=>$caseId, 'fact_type'=>$type, 'fact_date'=>'2026-09-10',
                    'details'=>'Fixture', 'recorded_at'=>'2026-09-10T09:30:00+03:00', 'recorded_by_user_id'=>18,
                ]);
            }
        }
    }

    $before = $f->facts();
    $queue = new MariaDbYiiChecklist($db, $p, $p, $f->artifacts, '2026-09-10T09:30:00+03:00');
    $questions = static fn(): int => (int)$db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch_row()[1];
    foreach ([1, 50] as $size) {
        $start = $questions();
        $rows = $queue->queue(73, 1, $size, 'all', '', true);
        $count = $questions() - $start - 1;
        echo "queue rows=$size queries=$count\n";
        assertSameValue($size, count($rows), 'requested page filled');
        assertSameValue(true, $count <= 20, 'bounded SQL including schema checks, legacy status and completed fallback');
    }
    $byId = array_column($rows, null, 'id');
    assertSameValue([73, 73, 94, null, 94], array_map(static fn(int $id) => $byId[$id]['controlEngineer']['userId'] ?? null,
        [4512, 4513, 4514, 4542, 4552]), 'signed, standalone chain, legacy, missing and completed-only fallback');
    assertSameValue([true, true, false], array_column(array_slice($rows, 0, 3), 'assignedToMe'), 'personal flags');
    assertSameValue([4512, 4513], array_column($queue->queue(73), 'id'), 'mine follows current assignment only');
    $registry = $queue->offlineRegistry(73);
    assertSameValue(50, $registry['total'], 'all permitted objects including completed');
    assertSameValue([4512, 4513], array_column(array_filter($registry['rows'], static fn($row) => $row['mine']), 'objectId'), 'offline mine follows assignments');
    foreach ($registry['rows'] as $entry) {
        assertSameValue([], array_diff(array_keys($entry), ['objectId','mine','address','entrance','registrationNumber','factoryNumber','completed','engineer','activity','fullShipmentDate','firstShipmentDate']), 'only search and display fields leave the server');
    }
    try {
        $queue->offlineRegistry(95);
        throw new TestFailure('directory leaked to reader without construction_control.read');
    } catch (\DomainException) {}
    try {
        $queue->queue(95, 1, 50, 'all');
        throw new TestFailure('queue leaked to reader without construction_control.read');
    } catch (DomainException) {}
    // The production adapter enters through Yii/PDO, not the fixture's existing mysqli session.
    $env = $f->environment();
    $yii = new yii\db\Connection([
        'dsn'=>"mysql:host={$env['FMONITOR_DB_HOST']};port={$env['FMONITOR_DB_PORT']};dbname={$f->database}",
        'username'=>$f->dmlUser, 'password'=>$f->dmlPassword, 'charset'=>'utf8mb4',
    ]);
    $yii->open();
    $previous = [];
    try {
        foreach ($env as $key => $value) {
            if (!str_starts_with($key, 'FMONITOR_DB_')) continue;
            $previous[$key] = getenv($key);
            putenv("$key=$value");
        }
        $yiiQueue = new MariaDbYiiChecklist($yii, $p, $p, $f->artifacts, '2026-09-10T09:30:00+03:00');
        $connections = static fn(): int => (int)mysqli_get_client_stats()['connect_success'];
        $start = $connections();
        $yiiRows = $yiiQueue->queue(73, 1, 50, 'all', '', true);
        assertSameValue(1, $connections() - $start, 'one additional connection per page, not per assignment');
        assertSameValue(array_column($rows, 'controlEngineer', 'id'), array_column($yiiRows, 'controlEngineer', 'id'), 'same engineers via Yii');
    } finally {
        foreach ($previous as $key => $value) putenv($value === false ? $key : "$key=$value");
        $yii->close();
    }
    assertSameValue($before, $f->facts(), 'queue reads leave all facts unchanged');

    $reader = new MariaDbControlEngineerAssignmentReader($db, $p);
    $result = $reader->readMany([4512, 4513, 4514, 4542, 99999]);
    assertSameValue(['signed_order', 'standalone', 'legacy_fmonitor · Активен', null, null], array_column($result, 'provenance'), 'sources stay distinct');
    assertSameValue(['missing', 'not_found'], [$result[4542]['status'], $result[99999]['status']], 'case and assignment absence differ');

    // Model an application from before signed orders superseded standalone history.
    $application = $f->rows('fm2_assignment_order_applications')[0];
    $applicationId = (int)$application['application_id'];
    $eventId = (int)$application['process_event_id'];
    $db->query("UPDATE {$p}fm2_process_events SET payload_json=JSON_REMOVE(payload_json,'$.controlEngineerAssignment') WHERE id=$eventId");
    $db->query("UPDATE $history SET bootstrap_application_id=$applicationId, previous_engineer_user_id=73 WHERE installation_case_id=6101");
    $bootstrapped = $reader->readMany([4512, 4513])[4512];
    assertSameValue([94, $applicationId], [$bootstrapped['engineer']['userId'], $bootstrapped['bootstrapApplicationId']], 'history links to validated bootstrap');
    $db->query("UPDATE $history SET previous_engineer_user_id=94 WHERE installation_case_id=6101");
    assertSameValue('unavailable', $reader->read(4512)['status'], 'bootstrap must match former engineer');
    $db->query("DELETE FROM $history WHERE installation_case_id=6101");
    assertSameValue('native_application_bootstrap', $reader->readMany([4512, 4513])[4512]['provenance'], 'native-only application fallback');
    $db->query("UPDATE $history SET previous_engineer_user_id=73 WHERE installation_case_id=6102 AND assignment_sequence=2");
    $failed = false;
    try { $queue->queue(73, 1, 50, 'all'); } catch (RuntimeException) { $failed = true; }
    assertSameValue(true, $failed, 'one corrupt chain rejects the page');
    assertSameValue(4512, $queue->queue(73, 1, 1, 'all')[0]['id'], 'off-page history is not read');
    $db->query("UPDATE {$p}fm2_assignment_order_applications SET composition_sha256=REPEAT('0',64) WHERE application_id=$applicationId");
    assertSameValue('unavailable', $reader->read(4512)['status'], 'corrupt application cannot supply an engineer');
    echo "PASS Yii control queue assignment batch\n";
} finally {
    $fixture?->close();
}
