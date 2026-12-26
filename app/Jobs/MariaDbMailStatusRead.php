<?php

declare(strict_types=1);

namespace FMonitor2\Jobs;

use yii\db\Connection;
use yii\db\Expression;
use yii\db\Query;

final class MariaDbMailStatusRead
{
    public const PAGE_SIZE = 25;
    private const NEWEST_ATTEMPT = ['e.occurred_at_utc' => SORT_DESC, 'e.attempt_event_id' => SORT_DESC];
    private const REASONS = [
        'TRANSPORT_TIMEOUT' => 'Истекло время ожидания',
        'TRANSPORT_UNAVAILABLE' => 'Почтовый сервер недоступен',
        'TRANSPORT_REJECTED' => 'Сервер отклонил письмо',
        'TRANSPORT_RESULT_INVALID' => 'Некорректный ответ сервера',
        'RECIPIENT_INVALID' => 'Некорректный адрес получателя',
        'UNKNOWN_DELIVERY' => 'Приём письма не подтверждён',
    ];

    public function __construct(
        private readonly Connection $db,
        private readonly string $prefix,
        private readonly int $pageSize = self::PAGE_SIZE,
    ) {
        if (!in_array($pageSize, [25, 50, 100], true)) throw new \InvalidArgumentException();
        if (preg_match('/^[A-Za-z0-9_]*$/D', $prefix) !== 1) throw new \RuntimeException('Invalid table prefix.');
    }

    public function history(int $page): array
    {
        $counts = ['pending' => 0, 'dead' => 0, 'delivered' => 0];
        $success = null;
        $groups = $this->emails()->select([
            'status', 'amount' => new Expression('COUNT(*)'), 'accepted' => new Expression('MAX([[delivered_at_utc]])'),
        ])->groupBy('status')->all($this->db);
        foreach ($groups as $group) {
            $counts[$group['status']] = (int) $group['amount'];
            if ($group['status'] === 'delivered' && $group['accepted'] !== null) {
                $success = ['finished_at' => JobValues::date($group['accepted'])];
            }
        }
        $total = array_sum($counts);
        $page = $this->page($page, $total);
        $rows = $this->intents()->orderBy(['started_at' => SORT_DESC, 'i.intent_id' => SORT_DESC])
            ->limit($this->pageSize)->offset(($page - 1) * $this->pageSize)->all($this->db);
        return [
            'available' => true, 'rows' => array_map($this->run(...), $rows), 'total' => $total, 'page' => $page,
            'attempt' => $this->latestAttempt(), 'success' => $success, 'weekly' => $this->weekly(),
        ] + $counts;
    }

    public function detail(string $id, int $page): ?array
    {
        if (preg_match('/^[1-9][0-9]{0,19}$/D', $id) !== 1) return null;
        $row = $this->intents()->andWhere(['i.intent_id' => $id])->limit(1)->one($this->db);
        if (!$row || (string) $row['intent_id'] !== $id) return null;
        $events = (new Query())->from(['e' => $this->prefix.'fm2_outbox_attempt_events'])->where(['e.intent_id' => $id]);
        $total = (int) $events->count('*', $this->db);
        $page = $this->page($page, $total);
        $run = $this->run($row);
        $run['counts'] = ['Попыток' => $total];
        $attempts = $events->select(['attempt', 'occurred_at_utc', 'outcome', 'failure_code'])->orderBy(self::NEWEST_ATTEMPT)
            ->limit($this->pageSize)->offset(($page - 1) * $this->pageSize)->all($this->db);
        $moscow = new \DateTimeZone('Europe/Moscow');
        $rows = [];
        foreach ($attempts as $event) {
            $time = new \DateTimeImmutable(JobValues::date($event['occurred_at_utc']));
            $rows[] = [
                'attempt' => (string) $event['attempt'], 'occurred_at' => $time->setTimezone($moscow)->format('d.m.Y H:i:s'),
                'outcome' => match ($event['outcome']) {
                    'delivered' => 'Принято SMTP', 'permanent' => 'Отправка отклонена',
                    'retryable' => 'Временная ошибка', default => 'Результат неизвестен',
                },
                'reason' => $event['outcome'] === 'delivered' ? '—' : (self::REASONS[$event['failure_code'] ?? ''] ?? '—'),
            ];
        }
        return [
            'available' => true, 'run' => $run, 'rows' => $rows, 'total' => $total, 'page' => $page,
            'columns' => ['attempt' => 'Попытка', 'occurred_at' => 'Время (МСК)', 'outcome' => 'Результат', 'reason' => 'Причина'],
            'notice' => 'Приём письма сервером SMTP не подтверждает доставку в почтовый ящик.',
        ];
    }

    private function emails(): Query
    {
        return (new Query())->from(['i' => $this->prefix.'fm2_outbox_intents'])->where(['i.channel' => 'email']);
    }

    private function intents(): Query
    {
        $failure = (new Query())->select('e.failure_code')->from(['e' => $this->prefix.'fm2_outbox_attempt_events'])
            ->where('[[e.intent_id]] = [[i.intent_id]]')->orderBy(self::NEWEST_ATTEMPT)->limit(1);
        // Password recovery writes MySQL UTC timestamps; sort them together with the outbox's ISO instants.
        $created = new Expression("CASE WHEN CHAR_LENGTH([[i.created_at_utc]]) = 26
            THEN CONCAT(REPLACE([[i.created_at_utc]], ' ', 'T'), 'Z') ELSE [[i.created_at_utc]] END");
        return $this->emails()->select([
            'i.intent_id', 'i.template_reference', 'i.status', 'started_at' => $created,
            'i.delivered_at_utc', 'failure_code' => $failure,
        ]);
    }

    private function run(array $row): array
    {
        return [
            'id' => (string) $row['intent_id'],
            'title' => match ($row['template_reference']) {
                'weekly-fkr-report' => 'Еженедельный отчёт ФКР',
                'password-recovery' => 'Восстановление пароля',
                'factory-reconciliation-problems' => 'Проблемы сверки заводских номеров',
                default => 'Электронное письмо',
            },
            'started_at' => JobValues::date($row['started_at']),
            'finished_at' => $row['delivered_at_utc'] === null ? null : JobValues::date($row['delivered_at_utc']),
            'status' => $row['status'], 'counts' => [], 'failure_code' => $this->failureCode($row),
        ];
    }

    private function latestAttempt(): ?array
    {
        $event = $this->emails()->select(['i.status', 'e.occurred_at_utc', 'e.failure_code'])
            ->innerJoin(['e' => $this->prefix.'fm2_outbox_attempt_events'], '[[e.intent_id]] = [[i.intent_id]]')
            ->orderBy(self::NEWEST_ATTEMPT)->limit(1)->one($this->db);
        if (!$event) return null;
        return [
            'started_at' => JobValues::date($event['occurred_at_utc']), 'status' => $event['status'],
            'failure_code' => $this->failureCode($event),
        ];
    }

    private function failureCode(array $row): ?string
    {
        $code = $row['failure_code'];
        return $row['status'] !== 'delivered' && $code !== null && isset(self::REASONS[$code]) ? $code : null;
    }

    private function weekly(): ?array
    {
        $event = (new Query())->select('occurred_at_utc')->from($this->prefix.'fm2_job_events')
            ->where('[[job_id]] = [[j.job_id]]')->orderBy(['occurred_at_utc' => SORT_DESC, 'event_id' => SORT_DESC])->limit(1);
        $job = (new Query())->select(['status', 'completed_at_utc', 'event_at' => $event, 'leased_at_utc', 'created_at_utc'])
            ->from(['j' => $this->prefix.'fm2_jobs'])->where(['job_type' => 'weekly-fkr-report.generate'])
            ->orderBy(['created_at_utc' => SORT_DESC, 'job_id' => SORT_DESC])->limit(1)->one($this->db);
        if (!$job) return null;
        $at = $job['completed_at_utc'] ?? $job['event_at'] ?? $job['leased_at_utc'] ?? $job['created_at_utc'];
        return ['status' => $job['status'], 'at' => JobValues::date($at)];
    }

    private function page(int $requested, int $total): int
    {
        return max(1, min($requested, (int) ceil($total / $this->pageSize)));
    }
}
