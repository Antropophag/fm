<?php

declare(strict_types=1);

use FMonitor2\InstallationProcess\MariaDbAddressReconciliationRead;
use FMonitor2\Tests\Yii2\Yii2AuthFixture;
use yii\db\Connection;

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
    $read = new MariaDbAddressReconciliationRead($db, $prefix);
    $empty = $read->history(99);
    assertSameValue([true, 1, 0, [], null, null], [
        $empty['available'], $empty['page'], $empty['total'], $empty['rows'], $empty['attempt'], $empty['success'],
    ], 'no fabricated attempts');

    $id = static fn(int $i): string => sprintf('aaaaaaaa-1111-4111-8111-%012d', $i);
    $recorded = '2026-09-20 09:00:00.123456';
    $observed = '2026-09-19 08:00:00.000000';
    $private = 'PRIVATE_MARKER';
    $scope = str_repeat('b', 64);
    $rows = [];
    for ($i = 1; $i <= 101; ++$i) {
        [$kind, $status, $failure, $result] = match ($i) {
            101 => ['daily', 'failed', 'SOURCE_UNAVAILABLE', ['status' => 'failed', 'revision' => 999]],
            100 => ['daily', 'failed', $private, ['status' => 'failed']],
            99 => ['rematch', 'conflict', 'INPUT_CHANGED', ['status' => 'conflict']],
            98 => ['daily', 'published', null, ['status' => 'applied', 'revision' => 12, 'rawAddress' => $private]],
            97 => ['rematch', 'replayed', null, ['status' => 'replayed', 'revision' => 11, 'recoveredAfterPublication' => true]],
            96 => ['rematch', 'unchanged', null, ['status' => 'unchanged', 'revision' => 10, 'coalesced' => true]],
            95 => ['daily', 'published', null, ['status' => 'applied', 'revision' => '123']],
            94 => ['daily', 'published', null, ['status' => 'applied', 'revision' => 123, 'extra' => str_repeat('x', 5000)]],
            93 => ['daily', 'published', null, ['status' => 'applied', 'revision' => 123]],
            92 => ['daily', 'published', null, ['status' => 'failed', 'revision' => 123]],
            default => ['daily', 'unchanged', null, ['status' => 'unchanged', 'revision' => 9]],
        };
        $json = $i === 91 ? '{' : json_encode($result, JSON_THROW_ON_ERROR);
        $rows[] = [
            $id($i), $scope, $kind, $kind === 'rematch' ? 8 : 0, $scope, $scope, $status, $failure,
            $observed, $i === 101 ? '2026-09-21 09:00:00.000000' : $recorded, $json, $i === 93 ? $scope : hash('sha256', $json),
        ];
    }
    $db->createCommand()->batchInsert($prefix.'fm2_factory_daily_attempts', [
        'attempt_id', 'scope_key', 'kind', 'requested_revision', 'source_fingerprint', 'matching_fingerprint',
        'status', 'failure_code', 'observed_at_utc', 'recorded_at_utc', 'result_json', 'result_sha256',
    ], $rows)->execute();

    $history = $read->history(0);
    $end = $read->history(PHP_INT_MAX);
    assertSameValue([1, 101, 25, 5, 1, $id(1)], [
        $history['page'], $history['total'], count($history['rows']), $end['page'], count($end['rows']), $end['rows'][0]['id'],
    ], 'bounded history with deterministic tie break and clamped page');
    foreach ([50, 100] as $size) {
        $page = (new MariaDbAddressReconciliationRead($db, $prefix, $size))->history(1);
        assertSameValue($size, count($page['rows']), 'selected page size');
    }
    try {
        new MariaDbAddressReconciliationRead($db, $prefix, 101);
        throw new TestFailure('Unbounded page size accepted');
    } catch (InvalidArgumentException) {
    }
    assertSameValue([$history['rows'][0], $history['rows'][3]], [$end['attempt'], $end['success']], 'latest summaries independent of page');
    assertSameValue(['SOURCE_UNAVAILABLE', null, 'INPUT_CHANGED'], array_column(array_slice($history['rows'], 0, 3), 'failure_code'), 'allowlisted failures');
    assertSameValue([null, [], ['Запрошенная версия' => 8]], [
        $end['attempt']['finished_at'], $end['attempt']['counts'], $history['rows'][2]['counts'],
    ], 'failed and conflicting attempts do not report success');
    $published = $read->detail($id(98), 999);
    assertSameValue($end['success'], $published['run'], 'same publication in summary and details');
    assertSameValue(['daily', 'published', $recorded, $recorded, $observed, ['Итоговая версия' => 12]], [
        $published['run']['kind'], $published['run']['status'], $published['run']['started_at'],
        $published['run']['finished_at'], $published['run']['observed_at'], $published['run']['counts'],
    ], 'publication timestamp and revision come from this attempt');
    assertSameValue([true, [], [], 0, 1], [
        $published['available'], $published['columns'], $published['rows'], $published['total'], $published['page'],
    ], 'no object details borrowed from an unrelated projection');
    $replayed = $read->detail($id(97), 1);
    $unchanged = $read->detail($id(96), 1);
    assertSameValue(['Запрошенная версия' => 8, 'Итоговая версия' => 11], $replayed['run']['counts'], 'exact rematch revisions');
    assertSameValue([$recorded, $recorded], [$replayed['run']['finished_at'], $unchanged['run']['finished_at']], 'both are successful attempts');
    assertSameValue(true, $published['notice'] !== '' && $replayed['notice'] !== $unchanged['notice'], 'explain the outcome without raw receipts');
    foreach ([95, 94, 93, 92, 91] as $invalid) {
        assertSameValue([], $read->detail($id($invalid), 1)['run']['counts'], 'invalid or unverified receipt ignored');
    }
    foreach ([$id(102), $id(98).' ', strtoupper($id(98)), '1 OR 1=1'] as $invalid) {
        assertSameValue(null, $read->detail($invalid, 1), 'only exact persisted attempt IDs');
    }
    $output = json_encode([$history, $end, $published, $replayed, $unchanged], JSON_THROW_ON_ERROR);
    foreach ([$private, $scope, 'result_json', 'result_sha256', 'rawAddress', 'scope_key', 'fingerprint'] as $secret) {
        assertSameValue(false, str_contains($output, $secret), 'private fields absent: '.$secret);
    }
    echo "PASS: AddressReconciliationRead — bounded daily/rematch history and safe attempt details\n";
} finally {
    $db?->close();
    $fixture->close();
}
