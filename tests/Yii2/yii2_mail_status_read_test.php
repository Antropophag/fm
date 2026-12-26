<?php

declare(strict_types=1);

use FMonitor2\Jobs\MariaDbMailStatusRead;
use FMonitor2\Tests\Yii2\Yii2AuthFixture;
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
    $read = new MariaDbMailStatusRead($db, $prefix);
    $empty = $read->history(99);
    assertSameValue([true, 1, 0, [], null, null, null, 0, 0, 0], [
        $empty['available'], $empty['page'], $empty['total'], $empty['rows'], $empty['attempt'], $empty['success'],
        $empty['weekly'], $empty['pending'], $empty['dead'], $empty['delivered'],
    ], 'no fabricated attempts, deliveries or report generation');
    foreach ([0, 24, 75, 101] as $size) {
        try {
            new MariaDbMailStatusRead($db, $prefix, $size);
            throw new RuntimeException('Unexpected page size accepted');
        } catch (InvalidArgumentException) {
        }
    }

    $created = '2026-09-21T06:00:00.000000Z';
    $accepted = '2026-09-21T06:05:00.123456Z';
    $attempted = '2026-09-21T06:07:00.000000Z';
    $later = '2026-09-21T06:10:00.000000Z';
    $private = 'PRIVATE_MARKER';
    $payload = new JsonExpression(['to'=>'user@example.org', 'html'=>'https://example.org/'.$private]);
    $insert = static function (string $table, array $row) use ($db, $prefix): string {
        $db->createCommand()->insert($prefix.'fm2_'.$table, $row)->execute();
        return $db->lastInsertID;
    };
    $intent = static function (string $template, array $fields = []) use ($insert, $private, $payload, $created): string {
        static $i = 0;
        return $insert('outbox_intents', $fields + [
            'domain_event_id'=>$private.++$i, 'channel'=>'email', 'template_reference'=>$template, 'payload_version'=>1,
            'data_json'=>$payload, 'fingerprint'=>str_repeat('a', 64), 'provider_reference'=>$private, 'created_at_utc'=>$created,
        ]);
    };
    $job = static function (string $type, array $fields = []) use ($insert, $private, $payload, $created): string {
        static $i = 0;
        return $insert('jobs', $fields + [
            'job_type'=>$type, 'payload_version'=>1, 'payload_json'=>$payload, 'actor_json'=>$payload, 'result_json'=>$payload,
            'idempotency_key'=>sprintf('11111111-1111-4111-8111-%012d', ++$i), 'fingerprint'=>str_repeat('b', 64),
            'created_at_utc'=>$created, 'available_at_utc'=>$created, 'failure_code'=>$private,
        ]);
    };
    $event = static function (string $intentId, string $jobId, int $attempt, string $at, string $outcome, ?string $code) use ($insert, $private): void {
        $insert('outbox_attempt_events', [
            'intent_id'=>$intentId, 'job_id'=>$jobId, 'attempt'=>$attempt, 'occurred_at_utc'=>$at, 'outcome'=>$outcome,
            'failure_code'=>$code, 'provider_reference'=>$private, 'safe_detail'=>$private, 'idempotency_reference'=>str_repeat('c', 64),
        ]);
    };

    $password = $intent('password-recovery', ['created_at_utc'=>'2026-09-21 06:06:00.000000']);
    $waiting = $read->history(1);
    assertSameValue([null, null], [$waiting['attempt'], $waiting['success']], 'creating a letter is not an attempt');
    $noAttempts = $read->detail($password, 999);
    assertSameValue([1, 0, [], ['Попыток'=>0]], [$noAttempts['page'], $noAttempts['total'], $noAttempts['rows'], $noAttempts['run']['counts']], 'not attempted yet');
    $weekly = $job('weekly-fkr-report.generate');
    $insert('job_events', ['job_id'=>$weekly, 'attempt'=>1, 'event_type'=>'retry_scheduled', 'occurred_at_utc'=>$attempted, 'details_json'=>$payload]);
    assertSameValue(['status'=>'ready', 'at'=>$attempted], $read->history(1)['weekly'], 'latest report event even without letters');
    $job('weekly-fkr-report.generate', ['status'=>'completed', 'created_at_utc'=>$attempted, 'completed_at_utc'=>$later]);
    $sent = $intent('weekly-fkr-report', ['status'=>'delivered', 'delivered_at_utc'=>$accepted]);
    $event($sent, $job('outbox.dispatch'), 1, $created, 'retryable', 'TRANSPORT_TIMEOUT');
    $event($sent, $job('outbox.dispatch'), 1, $accepted, 'delivered', null);
    $failed = $intent('factory-reconciliation-problems', ['status'=>'dead']);
    $event($failed, $job('outbox.dispatch'), 1, $attempted, 'permanent', 'RECIPIENT_INVALID');
    $pending = $intent($private);
    for ($i = 0; $i < 25; ++$i) {
        if ($i % 5 === 0) $dispatch = $job('outbox.dispatch');
        $event($pending, $dispatch, 1 + $i % 5, $created, 'retryable', 'TRANSPORT_UNAVAILABLE');
    }
    $event($pending, $job('outbox.dispatch'), 1, $accepted, 'ambiguous_retryable', $private);
    $other = $intent($private, ['channel'=>'sms', 'status'=>'delivered', 'delivered_at_utc'=>$later]);
    $event($other, $job('outbox.dispatch', ['created_at_utc'=>$later]), 1, $later, 'delivered', null);
    for ($i = 0; $i < 97; ++$i) $intent('weekly-fkr-report', ['created_at_utc'=>$later]);

    $history = $read->history(0);
    assertSameValue([1, 101, 25, 99, 1, 1], [$history['page'], $history['total'], count($history['rows']), $history['pending'], $history['dead'], $history['delivered']], 'one row per email across all pages');
    assertSameValue(['status'=>'completed', 'at'=>$later], $history['weekly'], 'report generation is independent of dispatch');
    assertSameValue(['started_at'=>$attempted, 'status'=>'dead', 'failure_code'=>'RECIPIENT_INVALID'], $history['attempt'], 'latest attempt by event time, not insertion or creation');
    assertSameValue(['finished_at'=>$accepted], $history['success'], 'latest email accepted by SMTP');
    $last = $read->history(PHP_INT_MAX);
    assertSameValue([5, [$sent], $history['attempt'], $history['success']], [$last['page'], array_column($last['rows'], 'id'), $last['attempt'], $last['success']], 'clamp with stable id tie-breaker; summary is global');
    $row = $last['rows'][0];
    assertSameValue(['Еженедельный отчёт ФКР', $created, $accepted, 'delivered', [], null], [$row['title'], $row['started_at'], $row['finished_at'], $row['status'], $row['counts'], $row['failure_code']], 'successful retry clears previous reason');
    $tail = array_slice($read->history(4)['rows'], -3);
    assertSameValue([$password, $pending, $failed], array_column($tail, 'id'), 'chronological sort across both creation formats');
    assertSameValue(['Восстановление пароля', 'Электронное письмо', 'Проблемы сверки заводских номеров'], array_column($tail, 'title'), 'closed template titles');
    assertSameValue([null, null, 'RECIPIENT_INVALID'], array_column($tail, 'failure_code'), 'no older failure substituted for an unknown latest code');
    $detail = $read->detail($pending, 0);
    assertSameValue([true, 1, 26, 25, ['Попыток'=>26]], [$detail['available'], $detail['page'], $detail['total'], count($detail['rows']), $detail['run']['counts']], 'attempts across retried jobs');
    assertSameValue(['attempt', 'occurred_at', 'outcome', 'reason'], array_keys($detail['columns']), 'only public detail columns');
    assertSameValue(['1', '21.09.2026 09:05:00', 'Результат неизвестен', '—'], array_values($detail['rows'][0]), 'ambiguous delivery, Moscow time, hidden diagnostics');
    $end = $read->detail($pending, PHP_INT_MAX);
    assertSameValue([2, 1, '1'], [$end['page'], count($end['rows']), $end['rows'][0]['attempt']], 'bounded attempts newest first with event id tie-breaker');
    $delivered = $read->detail($sent, 1);
    assertSameValue(['Принято SMTP', 'Временная ошибка'], array_column($delivered['rows'], 'outcome'), 'attempt outcomes, not current intent status');
    assertSameValue('Истекло время ожидания', $delivered['rows'][1]['reason'], 'safe Russian reason');
    foreach ([50, 100] as $size) {
        $wide = new MariaDbMailStatusRead($db, $prefix, $size);
        assertSameValue($size, count($wide->history(1)['rows']), 'selected size');
        assertSameValue([...$detail['rows'], ...$end['rows']], $wide->detail($pending, 2)['rows'], 'detail honors selected size');
    }
    foreach ([$other, '0', '01', '-1', $sent.' ', '1 OR 1=1', '99999999999999999999', '9999'] as $invalid) {
        assertSameValue(null, $read->detail($invalid, 1), 'only canonical existing email ids');
    }
    $event($password, $job('outbox.dispatch'), 1, $attempted, $private, null);
    $unknown = $read->detail($password, 1);
    assertSameValue(['Результат неизвестен', '—'], [$unknown['rows'][0]['outcome'], $unknown['rows'][0]['reason']], 'no raw outcome or invented reason');
    $latest = $read->history(1)['attempt'];
    assertSameValue(['started_at'=>$attempted, 'status'=>'pending', 'failure_code'=>null], $latest, 'event id breaks attempt time ties');
    $output = json_encode([$history, $last, $tail, $detail, $end, $delivered, $unknown, $latest], JSON_THROW_ON_ERROR);
    foreach ([$private, 'example.org', str_repeat('c', 64), 'safe_detail', 'data_json', 'provider_reference', 'domain_event_id', 'payload_json'] as $secret) {
        assertSameValue(false, str_contains($output, $secret), 'no private fields: '.$secret);
    }
    echo "PASS: MariaDbMailStatusRead — email history, generation and safe attempt details\n";
} finally {
    $db?->close();
    $fixture->close();
}
