<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

use yii\db\Connection;
use yii\db\Expression;
use yii\db\Query;

final class MariaDbAddressReconciliationRead
{
    private const ATTEMPT_ID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di';
    private const SUCCESS = ['published' => 'applied', 'replayed' => 'replayed', 'unchanged' => 'unchanged'];
    private const FAILURES = ['SOURCE_INVALID', 'SOURCE_UNAVAILABLE', 'PERSISTENCE_UNAVAILABLE', 'INPUT_CHANGED'];

    public function __construct(
        private readonly Connection $db,
        private readonly string $prefix,
        private readonly int $pageSize = 25,
    ) {
        if (preg_match('/^[A-Za-z0-9_]*$/D', $prefix) !== 1) {
            throw new \RuntimeException('Invalid table prefix.');
        }
        if (!in_array($pageSize, [25, 50, 100], true)) {
            throw new \InvalidArgumentException('Invalid page size.');
        }
    }

    public function history(int $page): array
    {
        $attempts = $this->attempts()->orderBy(['recorded_at_utc' => SORT_DESC, 'attempt_id' => SORT_DESC]);
        $total = (int) $attempts->count('*', $this->db);
        $page = max(1, min($page, (int) ceil($total / $this->pageSize)));
        $rows = (clone $attempts)->limit($this->pageSize)->offset(($page - 1) * $this->pageSize)->all($this->db);
        $rows = array_map(fn(array $row): array => $this->describe($row)['run'], $rows);
        $attempt = $page === 1 ? ($rows[0] ?? null) : $this->latest(clone $attempts);
        $success = $this->latest($attempts->where(['status' => array_keys(self::SUCCESS)]));
        return ['available' => true, 'rows' => $rows, 'total' => $total, 'page' => $page, 'attempt' => $attempt, 'success' => $success];
    }

    public function detail(string $id, int $page): ?array
    {
        if (preg_match(self::ATTEMPT_ID, $id) !== 1) return null;
        $row = $this->attempts()->where(['attempt_id' => $id])->limit(1)->one($this->db);
        if (!$row || $row['attempt_id'] !== $id) return null;

        // The job's attempt ID is not a publication run ID. The current projection belongs to a different permission boundary.
        return ['available' => true, 'columns' => [], 'rows' => [], 'total' => 0, 'page' => 1] + $this->describe($row);
    }

    private function attempts(): Query
    {
        return (new Query())->select([
            'attempt_id', 'kind', 'requested_revision', 'status', 'failure_code', 'observed_at_utc', 'recorded_at_utc',
            'result_sha256', 'receipt' => new Expression('CASE WHEN LENGTH([[result_json]]) <= 4096 THEN [[result_json]] END'),
        ])->from($this->prefix.'fm2_factory_daily_attempts');
    }

    private function latest(Query $attempts): ?array
    {
        $row = $attempts->limit(1)->one($this->db);
        return $row ? $this->describe($row)['run'] : null;
    }

    private function describe(array $row): array
    {
        if (preg_match(self::ATTEMPT_ID, $row['attempt_id']) !== 1 || !in_array($row['kind'], ['daily', 'rematch'], true)) {
            throw new \RuntimeException('Invalid reconciliation attempt.');
        }
        $status = $row['status'];
        $success = isset(self::SUCCESS[$status]);
        $counts = [];
        if ($row['kind'] === 'rematch') {
            $counts['Запрошенная версия'] = (int) $row['requested_revision'];
        }
        $result = [];
        if ($success && is_string($row['receipt']) && hash_equals($row['result_sha256'], hash('sha256', $row['receipt']))) {
            $receipt = json_decode($row['receipt'], true, 8);
            if (($receipt['status'] ?? null) === self::SUCCESS[$status]) {
                $result = $receipt;
                if (is_int($result['revision'] ?? null) && $result['revision'] >= 0) {
                    $counts['Итоговая версия'] = $result['revision'];
                }
            }
        }
        $run = [
            'id' => $row['attempt_id'], 'kind' => $row['kind'], 'status' => $status, 'counts' => $counts,
            'failure_code' => !$success && in_array($row['failure_code'], self::FAILURES, true) ? $row['failure_code'] : null,
            'started_at' => $row['recorded_at_utc'], 'finished_at' => $success ? $row['recorded_at_utc'] : null,
            'observed_at' => $row['observed_at_utc'],
        ];
        $notice = match ($status) {
            'published' => 'Результаты сверки опубликованы.',
            'replayed' => ($result['recoveredAfterPublication'] ?? false) === true
                ? 'Подтверждена ранее завершённая публикация.' : 'Повторно получен результат сверки.',
            'unchanged' => ($result['coalesced'] ?? false) === true
                ? 'Запрошенная версия уже обработана.' : 'Данные не изменились.',
            'failed' => 'Сверку не удалось завершить.',
            'conflict' => 'Исходные данные изменились до публикации.',
        };
        return ['run' => $run, 'notice' => $notice.' Список адресов для отдельной попытки не сохраняется.'];
    }
}
