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
    private const WORKFORCE_CHANGE_FIELDS = [
        'full_name' => 'ФИО', 'position' => 'Должность', 'employment_status' => 'Трудовой статус',
        'employed_from' => 'Дата приёма', 'dismissal_effective_at' => 'Дата увольнения',
    ];
    private const EQUIPMENT_COUNTS = [
        'matched' => 'Сопоставлено', 'changed' => 'Изменено', 'unchanged' => 'Без изменений',
        'unmatched' => 'Не найдено', 'ambiguous' => 'Неоднозначно',
    ];

    public function __construct(
        private readonly Connection $db,
        private readonly string $prefix,
        private readonly MariaDbBitrixDocumentationStatusRead $documents,
        private readonly int $pageSize = self::PAGE_SIZE,
    )
    {
        if (!in_array($pageSize, [25, 50, 100], true)) throw new \InvalidArgumentException();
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
            ->limit($this->pageSize)->offset(($page - 1) * $this->pageSize)->all($this->db);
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
            'employee_number' => 'Табельный номер', 'full_name' => 'ФИО', 'changes' => 'Что изменилось',
            'position' => 'Должность', 'employment_status' => 'Трудовой статус', 'reconciliation_state' => 'Поставка',
        ];
        $table = $this->prefix.'fm2_workforce_observations';
        $changes = (new Query())->from($table)->where(['sync_run_id' => $id]);
        $total = (int) $changes->count('*', $this->db);
        $page = $this->page($page, $total);

        // Limit the run before looking up each employee's preceding observation, which can belong to any run.
        $fields = [...array_keys(self::WORKFORCE_CHANGE_FIELDS), 'reconciliation_state'];
        $slice = $changes->select(['id', 'employee_number', ...$fields])->orderBy(['id' => SORT_ASC])
            ->limit($this->pageSize)->offset(($page - 1) * $this->pageSize);
        $previousId = (new Query())->select(new Expression('MAX([[o.id]])'))->from(['o' => $table])
            ->where('[[o.employee_number]] = [[cur.employee_number]] AND [[o.id]] < [[cur.id]]');
        $select = ['cur.*'];
        foreach ($fields as $field) $select['old_'.$field] = 'prev.'.$field;
        $observations = (new Query())->select($select)->from(['cur' => $slice])
            ->leftJoin(['prev' => $table], ['=', 'prev.id', $previousId])->orderBy(['cur.id' => SORT_ASC])->all($this->db);

        $rows = [];
        foreach ($observations as $row) {
            $rows[] = [
                'employee_number' => (string) $row['employee_number'], 'full_name' => $row['full_name'],
                'changes' => $this->workforceChanges($row), 'position' => $row['position'],
                'employment_status' => $this->workforceValue('employment_status', $row['employment_status']),
                'reconciliation_state' => $row['reconciliation_state'] === 'delivered' ? 'Получен' : 'Нет в поставке',
            ];
        }
        $notice = 'Показаны только изменения по сравнению с предыдущим наблюдением по тому же табельному номеру. '
            .'Отсутствие в поставке не означает увольнение. Для таких работников приведены последние известные сведения.';
        return compact('columns', 'rows', 'total', 'page', 'notice');
    }

    private function workforceChanges(array $row): array
    {
        if ($row['old_reconciliation_state'] === null) return ['Впервые в истории'];
        $changes = [];
        if ($row['old_reconciliation_state'] !== $row['reconciliation_state']) {
            $changes[] = $row['reconciliation_state'] === 'delivered' ? 'Вернулся в поставку' : 'Пропал из поставки';
        }
        foreach (self::WORKFORCE_CHANGE_FIELDS as $field => $label) {
            $old = $row['old_'.$field];
            $new = $row[$field];
            if ($old !== $new) {
                $changes[] = $label.': '.$this->workforceValue($field, $old).' → '.$this->workforceValue($field, $new);
            }
        }
        // Synchronization also records changes to internal source and delivery identifiers.
        return $changes ?: ['Изменились служебные данные'];
    }

    private function workforceValue(string $field, ?string $value): string
    {
        if ($value === null) return '—';
        return match ($field) {
            'employment_status' => $value === 'employed' ? 'Трудоустроен' : 'Уволен',
            'employed_from', 'dismissal_effective_at' => implode('.', array_reverse(explode('-', $value))),
            default => $value,
        };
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
        $offset = ($page - 1) * $this->pageSize;
        $order = new Expression('LEFT([[source_order_hmac]], 12)');
        $rows = [];
        // Facts precede diagnostics; only the page crossing their boundary needs both slices.
        if ($offset < $factCount) {
            $rows = $facts->select(['object_id', 'order_ref' => $order, 'fact' => 'fact_type', 'old_value', 'new_value'])
                ->orderBy(['id' => SORT_ASC])->limit($this->pageSize)->offset($offset)->all($this->db);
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
        if (count($rows) < $this->pageSize && $total > $factCount) {
            $issues = $diagnostics->select(['order_ref' => $order, 'reason'])->orderBy(['id' => SORT_ASC])
                ->limit($this->pageSize - count($rows))->offset(max(0, $offset - $factCount))->all($this->db);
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
        return max(1, min($requested, (int) ceil($total / $this->pageSize)));
    }
}
