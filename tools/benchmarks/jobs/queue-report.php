<?php
declare(strict_types=1);

// Standalone CLI; also runs as php -r after removing the opening tag.
if (PHP_SAPI !== 'cli') exit(1);
const ROW_LIMIT = 10000;
const JOB_TYPES = [
    'installer-utilization.capture', 'workforce.sync', 'outbox.dispatch', 'bitrix.order-document-links.sync',
    'weekly-fkr-report.generate', 'erp.equipment-facts.sync', 'erp.factory-number.reconcile',
    'legacy.checklist.sync', 'osticket.sync',
];

function snapshot(): array
{
    $prefix = getenv('FMONITOR_PROCESS_TABLE_PREFIX');
    $port = filter_var(getenv('FMONITOR_DB_PORT'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>65535]]);
    if (!is_string($prefix) || !preg_match('/^[A-Za-z0-9_]{0,25}$/D', $prefix) || !$port) throw new InvalidArgumentException();
    $connection = [];
    foreach (['HOST','USER','PASSWORD','NAME'] as $key) {
        $value = getenv('FMONITOR_DB_'.$key);
        if ($value === false || $value === '') throw new InvalidArgumentException();
        $connection[] = $value;
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = mysqli_init();
    $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
    $db->options(MYSQLI_OPT_READ_TIMEOUT, 5);
    $connection[] = $port;
    $db->real_connect(...$connection);
    $db->query('SET SESSION max_statement_time=3');
    $db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT);
    try {
        $now = $db->query("SELECT DATE_FORMAT(UTC_TIMESTAMP(6),'%Y-%m-%dT%H:%i:%s.%fZ')")->fetch_column();
        $limit = ROW_LIMIT + 1;
        // No occurred_at index: walk a bounded PK tail *before* applying the time window.
        $events = $db->query("SELECT e.job_id,e.attempt,e.event_type,e.occurred_at_utc,
                j.job_type,j.created_at_utc,j.available_at_utc,j.retry_of_job_id IS NOT NULL AS operator_retry,
                CASE WHEN j.job_type='outbox.dispatch' AND e.event_type='completed'
                    AND JSON_TYPE(JSON_EXTRACT(j.result_json,'$.smtpHandoffMs'))='INTEGER'
                    THEN JSON_VALUE(j.result_json,'$.smtpHandoffMs') END AS smtp_ms
            FROM `{$prefix}fm2_job_events` e FORCE INDEX (PRIMARY)
            STRAIGHT_JOIN `{$prefix}fm2_jobs` j ON j.job_id=e.job_id
            ORDER BY e.event_id DESC LIMIT $limit")->fetch_all(MYSQLI_ASSOC);
        $ready = $db->execute_query("SELECT job_type,created_at_utc,available_at_utc
            FROM `{$prefix}fm2_jobs` FORCE INDEX (`{$prefix}jobs_ix_ready`)
            WHERE status='ready' AND available_at_utc<=? ORDER BY available_at_utc,job_id LIMIT $limit", [$now])->fetch_all(MYSQLI_ASSOC);
        return [$now, $events, $ready];
    } finally {
        $db->rollback();
        $db->close();
    }
}

function micros(string $instant): int
{
    return (int)(new DateTimeImmutable($instant))->format('Uu');
}

function jobType(string $name): string
{
    return in_array($name, JOB_TYPES, true) ? $name : 'other';
}

function distribution(array $values): array
{
    sort($values, SORT_NUMERIC);
    $n = count($values);
    return ['n'=>$n, 'p50'=>$values[(int)ceil(.50*$n)-1] ?? null,
        'p95'=>$values[(int)ceil(.95*$n)-1] ?? null, 'max'=>$values[$n-1] ?? null];
}

function queueReport(int $hours): array
{
    [$now, $events, $ready] = snapshot();
    $historyCapped = count($events) > ROW_LIMIT;
    if ($historyCapped) array_pop($events);
    $readyCapped = count($ready) > ROW_LIMIT;
    $end = micros($now);
    $start = $end - $hours * 3600_000_000;
    $empty = ['claims'=>0, 'wait_ms'=>[], 'runtime_ms'=>[], 'retry_scheduled'=>0, 'operator_retries'=>0,
        'expired'=>0, 'reclaimed'=>0, 'ready'=>$readyCapped ? null : 0, 'oldest_ready_ms'=>null];
    $types = $claims = $leaseEnds = $due = $overwritten = [];
    foreach ($events as $row) {
        if ($row['event_type'] === 'retry_scheduled') $overwritten[$row['job_id']] = true;
    }
    // These are the lease and backoff rules of MariaDbJobQueue, not time spent running a handler.
    $backoff = [1=>60, 2=>300, 3=>900, 4=>3600];
    foreach (array_reverse($events) as $row) {
        $at = micros($row['occurred_at_utc']);
        $event = $row['event_type'];
        $attempt = (int)$row['attempt'];
        $key = $row['job_id'].':'.$attempt;
        $next = $row['job_id'].':'.($attempt+1);
        // Retain context even for attempts that straddle the start of the window.
        if ($event === 'claimed') $claims[$key] = $at;
        if ($event === 'claimed' || $event === 'heartbeat') $leaseEnds[$key] = $at + 300_000_000;
        if ($event === 'retry_scheduled') $due[$next] = $at + $backoff[$attempt] * 1_000_000;
        if ($event === 'expired') {
            $due[$next] = $leaseEnds[$key] ?? null;
            unset($claims[$key]); // A fifth expiry also emits dead, not a measured runtime.
        }
        if ($at < $start || $at > $end) continue;
        $type = jobType($row['job_type']);
        $types[$type] ??= $empty;
        $stats = &$types[$type];
        if (in_array($event, ['retry_scheduled','expired','reclaimed'], true)) ++$stats[$event];
        if ($event === 'created' && $row['operator_retry']) ++$stats['operator_retries'];
        if ($event === 'claimed') {
            ++$stats['claims'];
            // A retry overwrites available_at with a later instant. Never invent the lost original due time.
            $from = $attempt === 1 && !isset($overwritten[$row['job_id']])
                ? micros(max($row['created_at_utc'], $row['available_at_utc'])) : ($due[$key] ?? null);
            if ($from !== null && $from <= $at) $stats['wait_ms'][] = ($at-$from)/1000;
        }
        if (in_array($event, ['completed','retry_scheduled','dead'], true) && isset($claims[$key]) && $claims[$key] <= $at) {
            $stats['runtime_ms'][] = ($at-$claims[$key])/1000;
        }
        if ($row['smtp_ms'] !== null && (int)$row['smtp_ms'] >= 0) $stats['smtp_handoff_ms'][] = (int)$row['smtp_ms'];
        unset($stats);
    }
    $oldest = null;
    if (!$readyCapped) {
        foreach ($ready as $row) {
            $type = jobType($row['job_type']);
            $types[$type] ??= $empty;
            ++$types[$type]['ready'];
            $age = ($end - micros(max($row['created_at_utc'], $row['available_at_utc'])))/1000;
            $types[$type]['oldest_ready_ms'] = max($types[$type]['oldest_ready_ms'] ?? 0, $age);
            $oldest = max($oldest ?? 0, $age);
        }
    }
    ksort($types);
    foreach ($types as $type => &$stats) {
        $stats['wait_unknown'] = $stats['claims'] - count($stats['wait_ms']);
        $stats['wait_ms'] = distribution($stats['wait_ms']);
        $stats['runtime_ms'] = distribution($stats['runtime_ms']);
        if ($type === 'outbox.dispatch') $stats['smtp_handoff_ms'] = distribution($stats['smtp_handoff_ms'] ?? []);
    }
    return ['as_of_utc'=>$now, 'hours'=>$hours, 'history_rows'=>count($events), 'history_capped'=>$historyCapped,
        'oldest_event_utc'=>end($events)['occurred_at_utc'] ?? null, 'ready_capped'=>$readyCapped,
        'oldest_ready_ms'=>$oldest, 'by_type'=>(object)$types];
}

set_error_handler(static function (): never { throw new RuntimeException(); });
try {
    $hours = filter_var($argv[1] ?? '24', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>168]]);
    if (!$hours || isset($argv[2])) throw new InvalidArgumentException();
    echo json_encode(queueReport($hours), JSON_THROW_ON_ERROR), "\n";
} catch (Throwable) {
    fwrite(STDERR, "QUEUE_REPORT_UNAVAILABLE\n");
    exit(1);
}
