<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

use yii\db\Connection;

final readonly class MariaDbYiiOperationalDashboard implements YiiOperationalDashboardStore
{
    public function __construct(private Connection $db, private string $prefix, private string $legacyPrefix)
    {
        foreach ([$prefix, $legacyPrefix] as $value) {
            if (strlen($value) > 28 || preg_match('/^[A-Za-z0-9_]*$/D', $value) !== 1) {
                throw new \InvalidArgumentException('Invalid table prefix.');
            }
        }
    }

    public function authorized(int $actorId): bool
    {
        $p = $this->prefix;
        $sql = "SELECT 1 FROM `{$p}fm2_pilot_users` u WHERE u.user_id=:id AND u.status=1 AND u.activation_state='active' LIMIT 1";
        return (bool) $this->db->createCommand($sql, [':id' => $actorId])->queryScalar();
    }

    public function read(string $cutoff, string $windowEnd, array $weeks): array
    {
        [$tables, $where, $active, $completed, $start, $finish, $stages] = $this->source();
        $from = $tables . $where;
        $params = [':cutoff' => $cutoff, ':windowEnd' => $windowEnd];
        $columns = [
            'COUNT(*) total',
            "COALESCE(SUM({$active}),0) active",
            "COALESCE(SUM(NOT({$completed}) AND {$finish} IS NOT NULL AND {$finish}<:cutoff),0) overdue",
            "COALESCE(SUM({$start} BETWEEN :cutoff AND :windowEnd),0) upcoming",
        ];
        $risk = MariaDbYiiObjectQueue::startRiskPredicates($stages, $start);
        foreach ($stages + $risk as $key => $predicate) {
            $columns[] = "COALESCE(SUM({$predicate}),0) `{$key}`";
        }

        $upcoming = $this->db->createCommand(
            "SELECT c.legacy_installation_object_id object_id,l.regnumber,{$start} relevant_date{$from} AND {$start} BETWEEN :cutoff AND :windowEnd ORDER BY {$start},BINARY COALESCE(l.regnumber,''),c.legacy_installation_object_id LIMIT 5",
            $params,
        )->queryAll();
        $overdue = $this->db->createCommand(
            "SELECT c.legacy_installation_object_id object_id,l.regnumber,{$finish} relevant_date{$from} AND NOT({$completed}) AND {$finish} IS NOT NULL AND {$finish}<:cutoff ORDER BY {$finish},BINARY COALESCE(l.regnumber,''),c.legacy_installation_object_id LIMIT 5",
            [':cutoff' => $cutoff],
        )->queryAll();

        $weekColumns = [];
        $weekParams = [];
        foreach ($weeks as $index => [$weekStart, $weekEnd]) {
            $weekColumns[] = "COALESCE(SUM({$start} BETWEEN :ws{$index} AND :we{$index}),0) starts_{$index}";
            $weekColumns[] = "COALESCE(SUM({$finish} BETWEEN :ws{$index} AND :we{$index}),0) finishes_{$index}";
            $weekParams[":ws{$index}"] = $weekStart;
            $weekParams[":we{$index}"] = $weekEnd;
        }
        $weekRow = $this->db->createCommand('SELECT ' . implode(',', $weekColumns) . $from, $weekParams)->queryOne();
        if ($weekRow === false) throw new \RuntimeException('Dashboard week aggregate unavailable.');

        // Rank once per item instead of probing the same case history for every stage and risk.
        $checklist = " LEFT JOIN (
            SELECT installation_case_id, COUNT(*) AS completed_count FROM (
                SELECT installation_case_id, operation_type,
                    ROW_NUMBER() OVER (PARTITION BY installation_case_id, item_id
                        ORDER BY COALESCE(accepted_revision,-1) DESC, id DESC) AS position_no
                FROM `{$this->prefix}fm2_checklist_operations`
                WHERE item_id<>42 AND operation_type IN ('item_completed','completion_retracted')
            ) ranked WHERE position_no=1 AND operation_type='item_completed'
            GROUP BY installation_case_id
        ) checklist ON checklist.installation_case_id=c.id";
        $metrics = $this->db->createCommand(
            'SELECT ' . implode(',', $columns) . $tables . $checklist . $where,
            $params + MariaDbYiiObjectQueue::startRiskParams($cutoff),
        )->queryOne();
        if ($metrics === false) throw new \RuntimeException('Dashboard aggregate unavailable.');

        $stageLabels = ['needs_assignment_order'=>'Требуется распоряжение','ready_to_open'=>'Готов к открытию','installation'=>'Монтажные работы','document_closeout'=>'Документарное закрытие','completed'=>'Работы завершены','needs_assignment_change'=>'Требуется изменение'];
        $riskLabels = ['overdue_start'=>'Плановый старт прошёл','order_0_7'=>'0–7 дней: нет распоряжения','order_8_14'=>'8–14 дней: нет распоряжения','ready_0_14'=>'Готовы к открытию','opened_0_14'=>'Уже открыты'];

        return [
            'cutoff' => $cutoff,
            'total' => (int) $metrics['total'],
            'active' => (int) $metrics['active'],
            'overdueCount' => (int) $metrics['overdue'],
            'upcomingCount' => (int) $metrics['upcoming'],
            'upcoming' => self::rows($upcoming),
            'overdue' => self::rows($overdue),
            'charts' => [
                'stages' => array_map(static fn(string $key, string $label): array => ['key'=>$key,'label'=>$label,'value'=>(int)$metrics[$key]], array_keys($stageLabels), array_values($stageLabels)),
                'weeks' => array_map(static fn(array $week, int $index): array => ['start'=>$week[0],'end'=>$week[1],'starts'=>(int)$weekRow['starts_'.$index],'finishes'=>(int)$weekRow['finishes_'.$index]], $weeks, array_keys($weeks)),
                'startRisk' => array_map(static fn(string $key, string $label): array => ['key'=>$key,'label'=>$label,'value'=>(int)$metrics[$key]], array_keys($riskLabels), array_values($riskLabels)),
            ],
        ];
    }

    private function source(): array
    {
        $p = $this->prefix;
        $l = $this->legacyPrefix;
        $legacyCompleted = "c.process_state IN('working','needs_assignment_change') AND (a.application_id IS NOT NULL OR o.status IN('prepared','registered')) AND EXISTS(SELECT 1 FROM `{$p}fm2_pilot_completion_facts` cf WHERE cf.installation_case_id=c.id AND cf.fact_type='pto_act') AND EXISTS(SELECT 1 FROM `{$p}fm2_pilot_completion_facts` cf WHERE cf.installation_case_id=c.id AND cf.fact_type='declaration')";
        $completed = "(c.process_state='completed' OR ({$legacyCompleted}))";
        $source = "(m.category='native_candidate' OR (m.output_id IS NULL AND d.object_id=c.legacy_installation_object_id AND d.content_sha256=SHA2(d.payload_json,256)))";
        $from = " FROM `{$p}fm2_installation_cases` c JOIN `{$l}fm_maintable` l ON l.id=c.legacy_installation_object_id LEFT JOIN `{$p}fm2_migration_classification_provenance` m ON m.output_kind='operational_case' AND m.output_id=c.id AND m.legacy_object_id=c.legacy_installation_object_id LEFT JOIN `{$p}fm2_pilot_object_details` d ON d.object_id=c.legacy_installation_object_id LEFT JOIN `{$p}fm2_assignment_orders` o ON o.installation_case_id=c.id AND o.version_no=(SELECT MAX(x.version_no) FROM `{$p}fm2_assignment_orders` x WHERE x.installation_case_id=c.id) LEFT JOIN `{$p}fm2_assignment_order_applications` a ON a.application_id=(SELECT x.application_id FROM `{$p}fm2_assignment_order_applications` x WHERE x.installation_case_id=c.id ORDER BY x.application_sequence DESC LIMIT 1) LEFT JOIN `{$p}fm2_assignment_order_selections` s ON s.installation_case_id=c.id AND s.selection_revision=(SELECT MAX(x.selection_revision) FROM `{$p}fm2_assignment_order_selections` x WHERE x.installation_case_id=c.id) LEFT JOIN `{$p}fm2_assignment_order_original_roots` r ON r.installation_case_id=c.id AND r.assignment_order_id=s.assignment_order_id AND r.composition_identity=s.composition_identity AND r.composition_sha256=s.composition_sha256 LEFT JOIN `{$p}fm2_assignment_order_original_revisions` v ON v.root_original_id=r.root_original_id AND v.revision_id=r.current_revision_id LEFT JOIN `{$p}fm2_deadline_certificate_roots` dr ON dr.installation_case_id=c.id LEFT JOIN `{$p}fm2_deadline_certificate_revisions` dc ON dc.id=dr.current_revision_id";
        $start = MariaDbYiiObjectQueue::plannedStartDateExpression('l.workdatestart');
        $finish = "CASE WHEN dc.new_deadline REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' THEN dc.new_deadline WHEN LEFT(NULLIF(l.workdateendadjusted,''),10) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' AND LEFT(l.workdateendadjusted,4)<>'0000' THEN LEFT(l.workdateendadjusted,10) WHEN LEFT(l.plan_finish_date,10) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' AND LEFT(l.plan_finish_date,4)<>'0000' THEN LEFT(l.plan_finish_date,10) ELSE NULL END";
        $stages = MariaDbYiiObjectQueue::stagePredicates($p, 'COALESCE(checklist.completed_count,0)');
        $active = "({$stages['installation']}) OR ({$stages['document_closeout']})";
        $stages['completed'] = $completed;
        return [$from, " WHERE {$source}", $active, $completed, $start, $finish, $stages];
    }

    private static function rows(array $rows): array
    {
        return array_map(static fn(array $row): array => [
            'id' => (int) $row['object_id'],
            'registrationNumber' => trim((string) ($row['regnumber'] ?? '')),
            'date' => (string) $row['relevant_date'],
        ], $rows);
    }
}
