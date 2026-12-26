<?php

declare(strict_types=1);

use FMonitor2\Tests\Yii2\Yii2AuthFixture;
use FMonitor2\InstallationProcess\MariaDbIntegrationRunRead;
use FMonitor2\Jobs\MariaDbBitrixDocumentationStatusRead;
use yii\db\Connection;
use yii\db\JsonExpression;

require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/Yii2AuthFixture.php';
require dirname(__DIR__, 2).'/vendor/autoload.php';
require dirname(__DIR__, 2).'/vendor/yiisoft/yii2/Yii.php';

$fixture = new Yii2AuthFixture(dirname(__DIR__, 2));
$db = null;
try {
    $env = $fixture->environment();
    $db = new Connection([
        'dsn' => "mysql:host={$env['FMONITOR_DB_HOST']};port={$env['FMONITOR_DB_PORT']};dbname={$fixture->database}",
        'username' => $env['FMONITOR_DB_USER'], 'password' => $env['FMONITOR_DB_PASSWORD'], 'charset' => 'utf8mb4',
    ]);
    $prefix = $fixture->prefix;
    $insert = static function (string $table, array $row) use ($db, $prefix): void {
        $db->createCommand()->insert($prefix.'fm2_'.$table, $row)->execute();
    };
    $documents = new MariaDbBitrixDocumentationStatusRead($db, $prefix);
    $read = new MariaDbIntegrationRunRead($db, $prefix, $documents);
    $run = '11111111-1111-4111-8111-111111111111';
    $other = '22222222-2222-4222-8222-222222222222';
    $at = '2026-09-20T09:00:00+00:00';
    $erpAt = '2026-09-20 09:00:00.000000';
    $utc = '2026-09-20T09:00:00.000000Z';
    $hmac = str_repeat('a', 64);
    $private = 'PRIVATE_MARKER';

    $observe = static function (string $id, int $i, array $fields = []) use ($insert, $private, $at): void {
        $insert('workforce_observations', $fields + [
            'sync_run_id' => $id, 'delivery_person_id' => $i, 'employee_number' => 100 + $i,
            'full_name' => "Работник $i", 'position' => 'Монтажник', 'employment_status' => 'employed',
            'authority_system' => $private, 'delivery_system' => 'bitrix', 'observed_at' => $at,
            'reconciliation_state' => 'delivered', 'dismissal_time_quality' => 'observed_only',
        ]);
    };
    foreach ([$run, $other] as $id) {
        $insert('workforce_sync_runs', [
            'run_id' => $id, 'status' => 'completed', 'started_at' => $at, 'completed_at' => $at,
            'delivered_count' => 100, 'material_change_count' => $id === $run ? 26 : 5, 'missing_count' => 1,
        ]);
        $insert('equipment_fact_runs', [
            'run_id' => $id, 'command_hash' => $hmac, 'kind' => 'complete', 'status' => 'completed',
            'observed_at' => $erpAt, 'created_at' => $erpAt,
            'receipt_json' => new JsonExpression(['status' => 'completed', 'runId' => $id, 'matched' => 25, 'changed' => 24,
                'unchanged' => 1, 'unmatched' => 2, 'ambiguous' => $private, 'extra' => $private]),
        ]);
    }
    $observe($other, 1, ['full_name' => 'Прежнее имя', 'position' => 'Стажёр', 'employed_from' => '2025-01-02']);
    $observe($other, 2, ['reconciliation_state' => 'missing_from_delivery']);
    $observe($other, 3, ['delivery_person_id' => 987654321]);
    $observe($other, 26);
    for ($i = 1; $i <= 27; ++$i) {
        $insert('workforce_sync_runs', [
            'run_id' => sprintf('33333333-3333-4333-8333-%012d', $i), 'status' => 'failed', 'started_at' => $at,
            'failure_code' => $i === 27 ? 'DELIVERY_TRANSPORT_FAILED' : $private,
        ]);
        $observe($i === 27 ? $other : $run, $i, match ($i) {
            26 => ['reconciliation_state' => 'missing_from_delivery'],
            27 => ['full_name' => $private],
            default => [],
        });
        if ($i <= 24) {
            $insert('equipment_fact_history', [
                'run_id' => $run, 'object_id' => $i, 'fact_type' => 'readiness', 'source' => '1c_erp',
                'old_value' => '2026-08-03', 'new_value' => $i === 1 ? null : '2026-08-04',
                'source_order_hmac' => $hmac, 'observed_at' => $erpAt,
            ]);
        } else {
            $insert('equipment_fact_diagnostics', [
                'run_id' => $i === 27 ? $other : $run, 'reason' => 'OBJECT_NOT_FOUND',
                'source_order_hmac' => str_repeat((string) ($i - 20), 64), 'created_at' => $erpAt,
            ]);
        }
    }
    $history = $read->history('workforce', 0);
    assertSameValue([1, 29, 25], [$history['page'], $history['total'], count($history['rows'])], 'bounded history');
    assertSameValue(['DELIVERY_TRANSPORT_FAILED', null], array_slice(array_column($history['rows'], 'failure_code'), 0, 2), 'allowlisted errors');
    $end = $read->history('workforce', PHP_INT_MAX);
    assertSameValue([2, 4, $run], [$end['page'], count($end['rows']), $end['rows'][3]['id']], 'tie break and clamp');
    $next = '44444444-4444-4444-8444-444444444444';
    $insert('workforce_sync_runs', ['run_id' => $next, 'status' => 'completed', 'started_at' => $at, 'completed_at' => $at]);
    $observe($next, 1, ['employment_status' => 'dismissed', 'dismissal_effective_at' => '2026-09-19']);
    $first = $read->detail('workforce', $run, 1);
    assertSameValue(['changes' => 'Что изменилось'], array_slice($first['columns'], 2, 1), 'changes follow the name');
    assertSameValue([
        'ФИО: Прежнее имя → Работник 1', 'Должность: Стажёр → Монтажник', 'Дата приёма: 02.01.2025 → —',
    ], $first['rows'][0]['changes'], 'only changed fields against an earlier observation despite tied timestamps');
    assertSameValue(['Вернулся в поставку'], $first['rows'][1]['changes'], 'return is not a new employment');
    assertSameValue(['Изменились служебные данные'], $first['rows'][2]['changes'], 'technical change keeps the same employee number');
    assertSameValue(['Впервые в истории'], $first['rows'][3]['changes'], 'no previous observation');
    assertSameValue(['Трудовой статус: Трудоустроен → Уволен', 'Дата увольнения: — → 19.09.2026'],
        $read->detail('workforce', $next, 1)['rows'][0]['changes'], 'nearest lower id for this employee, not the earliest or adjacent row');
    $people = $read->detail('workforce', $run, 2);
    assertSameValue(['Пропал из поставки'], $people['rows'][0]['changes'], 'missing is not dismissal');
    assertSameValue(true, str_contains($people['notice'], 'не означает увольнение'), 'notice explains missing observations');
    assertSameValue([26, 1, 'Работник 26', 'Нет в поставке'], [$people['total'], count($people['rows']), $people['rows'][0]['full_name'], $people['rows'][0]['reconciliation_state']], 'observations for exact run, not the current catalog');
    assertSameValue(100, $people['run']['counts']['Доставлено'], 'delivered count is not observation count');
    assertSameValue($end['rows'][3], $people['run'], 'same run in list and detail');
    $equipment = $read->detail('equipment', $run, 1);
    assertSameValue($read->history('equipment', 1)['rows'][1], $equipment['run'], 'same ERP run in list and detail');
    assertSameValue([26, 25, '03.08.2026', '—', str_repeat('5', 12)], [$equipment['total'], count($equipment['rows']), $equipment['rows'][0]['old_value'], $equipment['rows'][0]['new_value'], $equipment['rows'][24]['order_ref']], 'fact changes and diagnostics share one bounded page');
    assertSameValue([str_repeat('6', 12)], array_column($read->detail('equipment', $run, 2)['rows'], 'order_ref'), 'no diagnostic from another run');
    assertSameValue([25, 24, 1, 2], array_values($equipment['run']['counts']), 'independent counters, no fabricated totals');

    foreach ([50, 100] as $size) {
        $wide = new MariaDbIntegrationRunRead($db, $prefix, $documents, $size);
        assertSameValue(30, count($wide->history('workforce', 2)['rows']), 'history clamps by selected page size');
        assertSameValue([...$first['rows'], ...$people['rows']], $wide->detail('workforce', $run, 2)['rows'], 'workforce page size');
        assertSameValue(26, count($wide->detail('equipment', $run, 2)['rows']), 'ERP facts and diagnostics use selected size');
    }
    try {
        new MariaDbIntegrationRunRead($db, $prefix, $documents, 75);
        throw new RuntimeException('Unexpected page size accepted');
    } catch (InvalidArgumentException) {
    }

    foreach (['bitrix.order-document-links.sync', 'fixture.secret'] as $index => $type) {
        $insert('jobs', [
            'job_type' => $type, 'payload_version' => 1, 'payload_json' => new JsonExpression([]), 'actor_json' => new JsonExpression([]),
            'idempotency_key' => $index ? $other : $run, 'fingerprint' => hash('sha256', $type), 'available_at_utc' => $utc,
            'status' => 'completed', 'attempt' => 2, 'created_at_utc' => $utc, 'completed_at_utc' => $utc,
            'result_json' => new JsonExpression(['published' => 0, 'extra' => $private]),
        ]);
        $job = $db->lastInsertID;
        foreach (['claimed', 'retry_scheduled', 'claimed', 'completed'] as $i => $type) {
            $insert('job_events', [
                'job_id' => $job, 'attempt' => $i < 2 ? 1 : 2, 'event_type' => $type, 'occurred_at_utc' => $utc,
                'details_json' => new JsonExpression(['failureCode' => $private]),
            ]);
            $events[$index][$i] = $db->lastInsertID;
        }
    }
    $retry = $read->detail('documents', $events[0][0], 1);
    $success = $read->detail('documents', $events[0][2], 1);
    assertSameValue(['retry_scheduled', [], null], [$retry['run']['status'], $retry['run']['counts'], $retry['run']['failure_code']], 'retry cannot borrow final job result');
    assertSameValue(['completed', ['Опубликовано' => 0], []], [$success['run']['status'], $success['run']['counts'], $success['rows']], 'confirmed zero, no snapshot guessed from current links');
    foreach ([$events[1][0], $events[0][3], '1 OR 1=1', '01', '0', $run] as $invalid) {
        assertSameValue(null, $read->detail('documents', $invalid, 1), 'only exact claims of documentation jobs');
    }
    assertSameValue(null, $read->detail('equipment', '11111111-1111-4111-8111-111111111110', 1), 'unknown run');
    assertSameValue(null, $read->detail('workforce', $run.' ', 1), 'reject padded id even with permissive collation');
    $result = json_encode([$history, $end, $first, $people, $equipment, $retry, $success], JSON_THROW_ON_ERROR);
    foreach ([$private, $hmac, 'receipt_json', 'delivery_person_id', '987654321', 'authority_system', 'delivery_system', 'details_json', 'result_json'] as $secret) {
        assertSameValue(false, str_contains($result, $secret), 'private fields absent: '.$secret);
    }
    echo "PASS: IntegrationRunRead — bounded run history and exact persisted details\n";
} finally {
    $db?->close();
    $fixture->close();
}
