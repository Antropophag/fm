<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/ObjectQueueFixture.php';

// MINIMAL-OPERATIONAL-DASHBOARD-001: active = installation + document_closeout.
$f = new ObjectQueueFixture(dirname(__DIR__, 2));
try {
    $f->object(451202, 6102, 'working', '2026-09-01', 'Монтаж');
    $f->order(6122, 6102, 1, 7301);
    $f->checklist(6102, 1, 1);
    $f->object(451203, 6103, 'working', '2026-09-01', 'Документарное закрытие');
    $f->order(6133, 6103, 1, 7301);
    foreach (range(1, 41) as $item) $f->checklist(6103, $item, $item);
    $f->object(451204, 6104, 'needs_assignment_change', '2026-09-01', 'Ожидает изменения состава');
    $f->order(6144, 6104, 1, 7301, 'registered');

    $before = $f->facts();
    $queue = $f->queue();
    $counts = [];
    foreach (['installation', 'document_closeout', 'needs_assignment_change'] as $stage) {
        $counts[$stage] = $queue->read(9101, '', $stage, 1)['filters']['total'];
    }
    assertSameValue([2, 1, 1], array_values($counts), 'independent four-object stage fixture retains the change case');
    $changeRows=$queue->read(9101, '', 'needs_assignment_change', 1)['objects'];
    assertSameValue([[451204,6104,'Требуется изменение']],array_map(static fn(array$row):array=>[$row['id'],$row['caseId'],$row['status']],$changeRows),'exact registered change case remains visible in its canonical filter');
    $owner = FMonitor2\YiiRuntime\InstallationProcessFactory::dashboard($f->connection(), $f->p, '');
    $dashboard = $owner->read(9101, '2026-09-20');
    assertSameValue(4, $dashboard['total'], 'change case remains in the total population');
    assertSameValue(3, $dashboard['active'], 'INTENDED_RED: registered change case is excluded from active installation and closeout');
    assertSameValue($counts['installation'] + $counts['document_closeout'], $dashboard['active'], 'dashboard and canonical queue have exact active parity');
    assertSameValue($before, $f->facts(), 'stage and dashboard reads create no facts');
    $f->checklist(6103, 41, 42, 'completion_retracted');
    $f->checklist(6103, 42, 43);
    $changed = $owner->read(9101, '2026-09-20');
    assertSameValue(0, array_column($changed['charts']['stages'], 'value', 'key')['document_closeout'], 'retraction immediately reopens installation; item 42 cannot replace it');
    assertSameValue(0, $queue->read(9101, '', 'document_closeout', 1)['filters']['total'], 'queue sees the retraction');
    $f->checklist(6103, 41, 44);
    $logger = Yii::getLogger();
    $logger->flush(true);
    assertSameValue($dashboard, $owner->read(9101, '2026-09-20'), 're-completion restores all metrics and charts');
    $historyReads = array_filter($logger->messages, static fn(array $m): bool =>
        $m[1] === yii\log\Logger::LEVEL_INFO && str_contains((string)$m[0], 'fm2_checklist_operations'));
    assertSameValue(1, count($historyReads), 'metrics, stages and risks share one checklist query');
    $populationReads = array_filter($logger->messages, static fn(array $m): bool =>
        $m[1] === yii\log\Logger::LEVEL_INFO && str_contains((string)$m[0], 'fm2_installation_cases` c'));
    assertSameValue(3, count($populationReads), 'two bounded lists and one aggregate including all weeks');
    $aggregate = (string) reset($historyReads)[0];
    assertSameValue(1, substr_count($aggregate, 'LAST_DAY('), 'validate planned start once for all risks and weeks');
    assertSameValue(1, substr_count($aggregate, 'dc.new_deadline REGEXP'), 'resolve deadline once for all weeks and overdue totals');
    assertSameValue(1, substr_count($aggregate, 'COALESCE(checklist.completed_count,0)<41'), 'reuse installation stage for active and risk totals');
    foreach (['starts_0', 'finishes_5'] as $alias) {
        assertSameValue(true, str_contains($aggregate, $alias), 'weekly totals share the stage aggregate');
    }
    $logger->flush(true);
    $page = $queue->read(9101, '451203', 'document_closeout', 1);
    assertSameValue([451203], array_column($page['objects'], 'id'), 'search and stage use the same current checklist');
    foreach ($logger->messages as $message) {
        if ($message[1] === yii\log\Logger::LEVEL_INFO) {
            assertSameValue(false, str_contains((string)$message[0], 'fm2_checklist_operations` later'), 'no per-operation history probes in queue filters');
        }
    }
    echo "PASS: dashboard active excludes registered assignment-change cases\n";
} finally {
    $f->close();
}
