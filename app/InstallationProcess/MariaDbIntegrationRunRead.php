<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

use FMonitor2\Jobs\MariaDbBitrixDocumentationStatusRead;
use FMonitor2\Workforce\BitrixWorkforceDeliveryReason;
use yii\db\Connection;
use yii\db\Expression;
use yii\db\Query;

final class MariaDbIntegrationRunRead
{
    public const PAGE_SIZE = 25;
    private const RUN_ID = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';
    private const WORKFORCE_COUNTS = [
        'delivered_count' => 'Доставлено', 'material_change_count' => 'Изменено',
        'missing_count' => 'Отсутствуют', 'page_count' => 'Страниц',
    ];
    private const EQUIPMENT_COUNTS = [
        'matched' => 'Сопоставлено', 'changed' => 'Изменено', 'unchanged' => 'Без изменений',
        'unmatched' => 'Не найдено', 'ambiguous' => 'Неоднозначно',
    ];

    public function __construct(
        private readonly Connection $db,
        private readonly string $prefix,
        private readonly MariaDbBitrixDocumentationStatusRead $documents,
    )
    {
        if (preg_match('/^[A-Za-z0-9_]*$/D', $prefix) !== 1) {
            throw new \RuntimeException('Invalid table prefix.');
        }
    }

    public function history(string $section, int $page): array
    {
        $runs = $this->runs($section);
        $total = (int) $runs->count('*', $this->db);
        $page = $this->page($page, $total);
        $time = $section === 'workforce' ? 'started_at' : 'observed_at';
        $rows = $runs->orderBy([$time => SORT_DESC, 'run_id' => SORT_DESC])
            ->limit(self::PAGE_SIZE)->offset(($page - 1) * self::PAGE_SIZE)->all($this->db);
        return [
            'available' => true, 'total' => $total, 'page' => $page,
            'rows' => array_map(fn(array $row): array => $this->run($section, $row), $rows),
        ];
    }

    public function detail(string $section, string $id, int $page): ?array
    {
        if ($section === 'documents') {
            $attempt = $this->documents->readAttempt($id);
            if ($attempt === null) return null;
            $run = [
                'id' => $id, 'job_id' => $attempt['job_id'], 'attempt' => $attempt['attempt'],
                'status' => $attempt['outcome'] ?? 'unknown', 'failure_code' => $attempt['failure_code'],
                'started_at' => $attempt['started_at'], 'finished_at' => $attempt['finished_at'], 'observed_at' => null,
                'counts' => $attempt['published'] === null ? [] : ['Опубликовано' => $attempt['published']],
            ];
            return [
                'available' => true, 'run' => $run, 'rows' => [], 'total' => 0, 'page' => 1, 'columns' => [],
                'notice' => 'Список связей заказов с папками для отдельных запусков не сохраняется.',
            ];
        }
        if (!in_array($section, ['workforce', 'equipment'], true) || preg_match(self::RUN_ID, $id) !== 1) return null;
        $row = $this->runs($section)->where(['run_id' => $id])->limit(1)->one($this->db);
        if (!$row || $row['run_id'] !== $id) return null;
        $run = $this->run($section, $row);
        $detail = $section === 'workforce' ? $this->workforce($id, $page) : $this->equipment($id, $page);
        return ['available' => true, 'run' => $run] + $detail;
    }

    private function runs(string $section): Query
    {
        return match ($section) {
            'workforce' => (new Query())->select([
                'run_id', 'status', 'started_at', 'observed_at', 'completed_at', 'failure_code', ...array_keys(self::WORKFORCE_COUNTS),
            ])->from($this->prefix.'fm2_workforce_sync_runs'),
            'equipment' => (new Query())->select([
                'run_id', 'status', 'observed_at', 'reason',
                'receipt' => new Expression('CASE WHEN LENGTH([[receipt_json]]) <= 4096 THEN [[receipt_json]] END'),
            ])->from($this->prefix.'fm2_equipment_fact_runs'),
        };
    }

    private function run(string $section, array $row): array
    {
        if (preg_match(self::RUN_ID, $row['run_id']) !== 1) throw new \RuntimeException('Invalid run ID.');
        $counts = [];
        if ($section === 'workforce') {
            foreach (self::WORKFORCE_COUNTS as $field => $label) {
                if ($row[$field] !== null && ($field === 'page_count' || $row['status'] === 'completed')) {
                    $counts[$label] = (int) $row[$field];
                }
            }
            $failure = $this->workforceFailure($row['failure_code']);
        } else {
            $receipt = json_decode((string) $row['receipt'], true, 8);
            if ($row['status'] === 'completed' && is_array($receipt)
                && ($receipt['runId'] ?? $row['run_id']) === $row['run_id'] && ($receipt['status'] ?? 'completed') === 'completed') {
                foreach (self::EQUIPMENT_COUNTS as $field => $label) {
                    if (is_int($receipt[$field] ?? null) && $receipt[$field] >= 0) $counts[$label] = $receipt[$field];
                }
            }
            $failure = in_array($row['reason'], ['SOURCE_INVALID', 'SOURCE_UNAVAILABLE'], true) ? $row['reason'] : null;
        }
        return [
            'id' => $row['run_id'], 'status' => $row['status'], 'failure_code' => $failure, 'counts' => $counts,
            'started_at' => $row['started_at'] ?? null, 'finished_at' => $row['completed_at'] ?? null,
            'observed_at' => $row['observed_at'],
        ];
    }

    private function workforceFailure(?string $code): ?string
    {
        if (in_array($code, ['IDENTITY_CONFLICT', 'IDENTITY_INVALID', 'DATABASE_PUBLICATION_FAILED', 'DELIVERY_TIMEOUT'], true)) return $code;
        foreach (BitrixWorkforceDeliveryReason::cases() as $reason) {
            if ($code === 'DELIVERY_'.strtoupper($reason->value)) return $code;
        }
        return null;
    }

    private function workforce(string $id, int $page): array
    {
        $columns = [
            'employee_number' => 'Табельный номер', 'full_name' => 'ФИО', 'position' => 'Должность',
            'employment_status' => 'Трудовой статус', 'reconciliation_state' => 'Поставка',
        ];
        $changes = (new Query())->from($this->prefix.'fm2_workforce_observations')->where(['sync_run_id' => $id]);
        $total = (int) $changes->count('*', $this->db);
        $page = $this->page($page, $total);
        $rows = $changes->select(array_keys($columns))->orderBy(['id' => SORT_ASC])
            ->limit(self::PAGE_SIZE)->offset(($page - 1) * self::PAGE_SIZE)->all($this->db);
        foreach ($rows as &$row) {
            $row['employee_number'] = (string) $row['employee_number'];
            $row['employment_status'] = $row['employment_status'] === 'employed' ? 'Трудоустроен' : 'Уволен';
            $row['reconciliation_state'] = $row['reconciliation_state'] === 'delivered' ? 'Получен' : 'Нет в поставке';
        }
        unset($row);
        $notice = 'Показаны только изменения. Для работников, отсутствующих в поставке, приведены последние известные сведения.';
        return compact('columns', 'rows', 'total', 'page', 'notice');
    }

    private function equipment(string $id, int $page): array
    {
        $columns = [
            'object_id' => 'ID объекта', 'order_ref' => 'Заказ (HMAC)', 'fact' => 'Факт или причина',
            'old_value' => 'Было', 'new_value' => 'Стало',
        ];
        $facts = (new Query())->from($this->prefix.'fm2_equipment_fact_history')->where(['run_id' => $id]);
        $diagnostics = (new Query())->from($this->prefix.'fm2_equipment_fact_diagnostics')->where(['run_id' => $id]);
        $factCount = (int) $facts->count('*', $this->db);
        $total = $factCount + (int) $diagnostics->count('*', $this->db);
        $page = $this->page($page, $total);
        $offset = ($page - 1) * self::PAGE_SIZE;
        $order = new Expression('LEFT([[source_order_hmac]], 12)');
        $rows = [];
        // Facts precede diagnostics; only the page crossing their boundary needs both slices.
        if ($offset < $factCount) {
            $rows = $facts->select(['object_id', 'order_ref' => $order, 'fact' => 'fact_type', 'old_value', 'new_value'])
                ->orderBy(['id' => SORT_ASC])->limit(self::PAGE_SIZE)->offset($offset)->all($this->db);
            foreach ($rows as &$row) {
                $row['object_id'] = (string) $row['object_id'];
                $row['fact'] = match ($row['fact']) {
                    'readiness' => 'Готовность', 'first_shipment' => 'Первая отгрузка', 'full_shipment' => 'Полная отгрузка',
                };
                foreach (['old_value', 'new_value'] as $date) {
                    $row[$date] = $row[$date] === null ? '—' : implode('.', array_reverse(explode('-', $row[$date])));
                }
            }
            unset($row);
        }
        if (count($rows) < self::PAGE_SIZE && $total > $factCount) {
            $issues = $diagnostics->select(['order_ref' => $order, 'reason'])->orderBy(['id' => SORT_ASC])
                ->limit(self::PAGE_SIZE - count($rows))->offset(max(0, $offset - $factCount))->all($this->db);
            foreach ($issues as $issue) {
                $rows[] = [
                    'object_id' => '—', 'order_ref' => $issue['order_ref'],
                    'fact' => strtoupper($issue['reason']) === 'OBJECT_NOT_FOUND' ? 'Объект не найден' : 'Найдено несколько объектов',
                    'old_value' => '—', 'new_value' => '—',
                ];
            }
        }
        $notice = 'Показаны изменения дат и ошибки сопоставления. У одного объекта могли измениться несколько дат.';
        return compact('columns', 'rows', 'total', 'page', 'notice');
    }

    private function page(int $requested, int $total): int
    {
        return max(1, min($requested, (int) ceil($total / self::PAGE_SIZE)));
    }
}
