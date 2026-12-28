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
        [$joins, $where, $start, $finish, $stages] = $this->source();
        $completed = $stages['completed'];
        $base = $joins['base'];
        $tables = $base . $joins['orders'] . $joins['deadlines'];
        $params = [':cutoff' => $cutoff, ':windowEnd' => $windowEnd];
        $facts = ["{$start} planned_start", "{$finish} planned_finish"];
        $stageRefs = [];
        foreach ($stages as $key => $predicate) {
            $facts[] = "({$predicate}) `{$key}`";
            $stageRefs[$key] = "cases.`{$key}`";
        }
        $columns = [
            'COUNT(*) total',
            'COALESCE(SUM(cases.installation OR cases.document_closeout),0) active',
            'COALESCE(SUM(NOT cases.completed AND planned_finish IS NOT NULL AND planned_finish<:cutoff),0) overdue',
            'COALESCE(SUM(planned_start BETWEEN :cutoff AND :windowEnd),0) upcoming',
        ];
        $risk = MariaDbYiiObjectQueue::startRiskPredicates($stageRefs, 'planned_start');
        foreach ($stageRefs + $risk as $key => $predicate) {
            $columns[] = "COALESCE(SUM({$predicate}),0) `{$key}`";
        }

        $upcoming = $this->db->createCommand(
            "SELECT c.legacy_installation_object_id object_id,l.regnumber,{$start} relevant_date{$base}{$where} AND {$start} BETWEEN :cutoff AND :windowEnd ORDER BY {$start},BINARY COALESCE(l.regnumber,''),c.legacy_installation_object_id LIMIT 5",
            $params,
        )->queryAll();
        $overdue = $this->db->createCommand(
            "SELECT c.legacy_installation_object_id object_id,l.regnumber,{$finish} relevant_date{$tables}{$where} AND NOT({$completed}) AND {$finish} IS NOT NULL AND {$finish}<:cutoff ORDER BY {$finish},BINARY COALESCE(l.regnumber,''),c.legacy_installation_object_id LIMIT 5",
            [':cutoff' => $cutoff],
        )->queryAll();

        // Weekly counts use the same cases as the stage and risk totals.
        foreach ($weeks as $index => [$weekStart, $weekEnd]) {
            $columns[] = "COALESCE(SUM(planned_start BETWEEN :ws{$index} AND :we{$index}),0) starts_{$index}";
            $columns[] = "COALESCE(SUM(planned_finish BETWEEN :ws{$index} AND :we{$index}),0) finishes_{$index}";
            $params[":ws{$index}"] = $weekStart;
            $params[":we{$index}"] = $weekEnd;
        }

        // Rank once per item instead of probing the same case history for every stage and risk.
        $checklist = MariaDbYiiObjectQueue::checklistJoin($this->prefix);
        $metrics = $this->db->createCommand(
            // MariaDB's unlimited LIMIT prevents derived-table merging: validate dates once per case.
            'SELECT ' . implode(',', $columns) . ' FROM (SELECT ' . implode(',', $facts)
            . $tables . $joins['originals'] . $checklist . $where . ' LIMIT 18446744073709551615) cases',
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
                'weeks' => array_map(static fn(array $week, int $index): array => ['start'=>$week[0],'end'=>$week[1],'starts'=>(int)$metrics['starts_'.$index],'finishes'=>(int)$metrics['finishes_'.$index]], $weeks, array_keys($weeks)),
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
        $base = " FROM `{$p}fm2_installation_cases` c JOIN `{$l}fm_maintable` l ON l.id=c.legacy_installation_object_id LEFT JOIN `{$p}fm2_migration_classification_provenance` m ON m.output_kind='operational_case' AND m.output_id=c.id AND m.legacy_object_id=c.legacy_installation_object_id LEFT JOIN `{$p}fm2_pilot_object_details` d ON d.object_id=c.legacy_installation_object_id";
        $orders = " LEFT JOIN `{$p}fm2_assignment_orders` o ON o.installation_case_id=c.id AND o.version_no=(SELECT MAX(x.version_no) FROM `{$p}fm2_assignment_orders` x WHERE x.installation_case_id=c.id)";
        // Stage predicates only test a.application_id IS [NOT] NULL. Keep one row per case.
        $orders .= " LEFT JOIN (SELECT installation_case_id, MAX(application_id) application_id"
            . " FROM `{$p}fm2_assignment_order_applications` GROUP BY installation_case_id) a"
            . " ON a.installation_case_id=c.id";
        $originals = " LEFT JOIN `{$p}fm2_assignment_order_selections` s ON s.installation_case_id=c.id AND s.selection_revision=(SELECT MAX(x.selection_revision) FROM `{$p}fm2_assignment_order_selections` x WHERE x.installation_case_id=c.id) LEFT JOIN `{$p}fm2_assignment_order_original_roots` r ON r.installation_case_id=c.id AND r.assignment_order_id=s.assignment_order_id AND r.composition_identity=s.composition_identity AND r.composition_sha256=s.composition_sha256 LEFT JOIN `{$p}fm2_assignment_order_original_revisions` v ON v.root_original_id=r.root_original_id AND v.revision_id=r.current_revision_id";
        $deadlines = " LEFT JOIN `{$p}fm2_deadline_certificate_roots` dr ON dr.installation_case_id=c.id LEFT JOIN `{$p}fm2_deadline_certificate_revisions` dc ON dc.id=dr.current_revision_id";
        $start = MariaDbYiiObjectQueue::plannedStartDateExpression('l.workdatestart');
        $finish = "CASE WHEN dc.new_deadline REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' THEN dc.new_deadline WHEN LEFT(NULLIF(l.workdateendadjusted,''),10) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' AND LEFT(l.workdateendadjusted,4)<>'0000' THEN LEFT(l.workdateendadjusted,10) WHEN LEFT(l.plan_finish_date,10) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' AND LEFT(l.plan_finish_date,4)<>'0000' THEN LEFT(l.plan_finish_date,10) ELSE NULL END";
        $stages = MariaDbYiiObjectQueue::stagePredicates($p);
        $stages['completed'] = $completed;
        return [compact('base', 'orders', 'originals', 'deadlines'), " WHERE {$source}", $start, $finish, $stages];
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
