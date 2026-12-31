<?php
declare(strict_types=1);

use FMonitor2\InspectionEvidence\{CompleteInspectionItem, MariaDbYiiChecklist, ProductionInspectionEvidenceConfig, ProductionInspectionEvidenceFactory};
use FMonitor2\YiiRuntime\InstallationProcessFactory;

require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/ObjectQueueFixture.php';

function personalRequest(int $n): string
{
    return sprintf('17171717-1717-4717-8717-%012d', $n);
}

function assignControlEngineer(ObjectQueueFixture $f, int $object, int $case, int $engineer): void
{
    $f->insert($f->p.'fm2_control_engineer_assignments', [
        'installation_case_id' => $case, 'object_id' => $object, 'assignment_sequence' => 1,
        'engineer_user_id' => $engineer, 'engineer_fio_snapshot' => 'Fixture '.$engineer,
        'engineer_position_snapshot' => 'Инженер строительного контроля',
        'assigned_by_user_id' => 9101, 'assigned_at_utc' => '2026-09-10 06:00:00',
        'request_id' => personalRequest($object), 'request_fingerprint' => hash('sha256', 'assignment-'.$object),
    ]);
}

function personalHistory(ObjectQueueFixture $f): array
{
    return [
        $f->rows('fm2_control_list_events'),
        $f->rows('fm2_pilot_inspection_schedules'),
        $f->rows('fm2_pilot_inspection_schedule_events'),
    ];
}

function recordCoverInspection(ObjectQueueFixture $f, int $cover): void
{
    $p = $f->p;
    $template = '{"sections":[{"id":1,"items":[{"id":28}]}]}';
    $hash = hash('sha256', $template);
    $f->db->query("INSERT INTO {$p}fm2_checklist_template_snapshots
        VALUES(9101,'fixture-v1','2026-08-01','2026-08-01','installation','fixture','$hash','$template','2026-08-01')");
    $f->db->query("INSERT INTO {$p}fm2_checklist_template_associations
        VALUES(9001,'fixture-v1','operational_case','6101','2026-08-01',9101,'fixture-v1','$hash','2026-08-01')");
    $f->insert($p.'fm2_pilot_role_permissions', ['role_id' => 9212, 'permission' => 'inspection.item.complete']);
    $recording = ProductionInspectionEvidenceFactory::create($f->db, new ProductionInspectionEvidenceConfig($p));
    $result = $recording->completeItem(new CompleteInspectionItem(
        $cover, 6101, personalRequest(100), personalRequest(101), '2026-09-10T09:30:00+03:00', 0, 1, 28, [7001],
    ));
    assertSameValue('ACCEPTED', $result->status, 'cover engineer records a real checklist item');
    assertSameValue([(string)$cover], array_column($f->rows('fm2_checklist_operations'), 'actor_user_id'), 'actual inspector recorded');
}

$f = new ObjectQueueFixture(dirname(__DIR__, 2));
try {
    $p = $f->p;
    $assigned = 9403;
    $cover = 9401;
    $manager = 9402;
    $object = 451201;
    $f->db->query("UPDATE {$p}fm2_pilot_roles SET code='manager' WHERE role_id=9211");
    $f->db->query("UPDATE {$p}fm2_pilot_roles SET code='construction_control_engineer' WHERE role_id=9212");
    $f->db->query("INSERT INTO {$p}fm2_pilot_user_roles(user_id,role_id,origin,assigned_at,assigned_by_user_id)
        VALUES(9401,9212,'fixture','2026-09-10',9101)");
    foreach ([9211, 9212] as $role) {
        foreach (['inspection.schedule', 'objects.read', 'construction_control.read', 'checklist.read'] as $permission) {
            $f->insert($p.'fm2_pilot_role_permissions', ['role_id' => $role, 'permission' => $permission]);
        }
    }
    $f->order(6113, 6101, 3, $assigned);
    assignControlEngineer($f, $object, 6101, $assigned);
    $assignments = $f->rows('fm2_control_engineer_assignments');
    $planning = $f->planning();
    $queue = static fn() => new MariaDbYiiChecklist($f->db, $p, '', $f->http->artifacts, '2026-09-10T09:30:00+03:00');
    $first = $planning->createInspectionPlan($assigned, $object, 0, '2099-06-18', personalRequest(1));
    assertSameValue('scheduled', $first['status'], 'assigned engineer plans a visit');
    $second = $planning->createInspectionPlan($cover, $object, 0, '2099-06-17', personalRequest(2));
    assertSameValue('scheduled', $second['status'], 'second engineer plans a separate visit on the same object');
    assertSameValue(false, $first['scheduleId'] === $second['scheduleId'], 'each engineer has their own root');
    [$marks, $roots, $events] = $history = personalHistory($f);
    assertSameValue(['9403','9401'], array_column($roots, 'control_engineer_user_id'), 'owners are not both the assignee');
    assertSameValue(['9403','9401'], array_column($events, 'actor_user_id'), 'each plan records its author');
    assertSameValue(['9401'], array_column($marks, 'user_id'), 'only the covering engineer gets an automatic addition');
    assertSameValue($second, $f->planning()->createInspectionPlan($cover, $object, 0, '2099-06-17', personalRequest(2)), 'exact replay');
    assertSameValue('conflict', $planning->createInspectionPlan($cover, $object, 0, '2099-06-19', personalRequest(3))['status'], 'one active plan per engineer');
    foreach ([$assigned => $first, $cover => $second, $manager => $first] as $actor => $editable) {
        $rows = $queue()->queue($actor, 1, 50, $actor === $manager ? 'all' : 'mine');
        assertSameValue([$object], array_column($rows, 'id'), 'one object despite two plans');
        $row = $rows[0];
        assertSameValue(1, $row['_pagination']['total'], 'count objects, not plans');
        assertSameValue($assigned, $row['controlEngineer']['userId'], 'assignment remains visible');
        assertSameValue([$actor === $cover, (int)($actor === $cover), $actor === $cover, $actor === $assigned],
            [$row['personalAdded'], $row['personalVersion'], $row['canTogglePersonal'], $row['assignedToMe']], 'actor-local list projection');
        unset($editable['status']);
        assertSameValue($editable, $row['inspectionPlan'], 'editable plan selected by owner, not date');
        assertSameValue([
            ['scheduleId' => $second['scheduleId'], 'version' => 1, 'inspectionDate' => '2099-06-17', 'engineerId' => $cover, 'engineerName' => 'Fixture 9401'],
            ['scheduleId' => $first['scheduleId'], 'version' => 1, 'inspectionDate' => '2099-06-18', 'engineerId' => $assigned, 'engineerName' => 'Fixture 9403'],
        ], $row['inspectionPlans'], 'both visits in date order without other list membership');
    }
    $foreignId = $first['scheduleId'];
    $ownId = $second['scheduleId'];
    $colleague = ['objectId' => $object, 'scheduleId' => $foreignId, 'version' => 1, 'inspectionDate' => '2099-06-18'];
    assertSameValue('stale_plan', $planning->cancelInspectionPlan($cover, $object, $foreignId, 1, personalRequest(4))['status'], 'cannot cancel a colleague visit');
    assertSameValue('stale_plan', $planning->rescheduleInspectionPlan($cover, $object, $foreignId, 1, '2099-06-20', personalRequest(5))['status'], 'cannot move a colleague visit');
    recordCoverInspection($f, $cover);
    assertSameValue($colleague, $planning->currentPlan($assigned, $object), 'inspection preserves colleague visit');
    assertSameValue($history, personalHistory($f), 'replay, rejected edits and actual inspection do not alter plans or list');

    $remove = static fn(?int $id, int $planVersion, int $request) =>
        $planning->setPersonalObject($cover, $object, false, 1, $id, $planVersion, personalRequest($request));
    assertSameValue('stale_plan', $remove(null, 0, 6)['status'], 'no cancellation without confirmation');
    assertSameValue('stale_plan', $remove($foreignId, 1, 7)['status'], 'confirmation is bound to the exact plan');
    assertSameValue($history, personalHistory($f), 'unconfirmed removal does not write');
    $moved = $planning->rescheduleInspectionPlan($cover, $object, $ownId, 1, '2099-06-18', personalRequest(8));
    assertSameValue('scheduled', $moved['status'], 'colleagues can visit on the same day');
    $calendar = InstallationProcessFactory::calendar($f->connection(), $p, '');
    $visits = $calendar->readCalendar($cover, '2026-09-10', '2099-06-18', '2099-06-18');
    assertSameValue([$foreignId, $ownId], array_column($visits, 'scheduleId'), 'both same-day visits in calendar');
    assertSameValue(['Fixture 9403','Fixture 9401'], array_column($visits, 'engineerName'), 'calendar names each owner');
    $history = personalHistory($f);
    assertSameValue('stale_plan', $remove($ownId, 1, 9)['status'], 'old date confirmation rejected');
    $f->db->query("DELETE FROM {$p}fm2_pilot_role_permissions WHERE role_id=9212 AND permission='inspection.schedule'");
    assertSameValue(false, $queue()->queue($cover)[0]['canTogglePersonal'], 'no removal offered without permission to cancel');
    assertSameValue('access_denied', $remove($ownId, 2, 10)['status'], 'lost planning rights prevent atomic removal');
    $f->insert($p.'fm2_pilot_role_permissions', ['role_id' => 9212, 'permission' => 'inspection.schedule']);
    assertSameValue($history, personalHistory($f), 'stale and revoked requests leave both records intact');

    foreach (['fm2_control_list_events', 'fm2_pilot_inspection_schedule_events'] as $table) {
        $f->db->query("CREATE TRIGGER {$p}deny_insert BEFORE INSERT ON $p$table FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='isolated personal removal failure'");
        try {
            $remove($ownId, 2, 11);
            throw new TestFailure('failed removal was not reported');
        } catch (yii\db\Exception $error) {
            assertSameValue(true, str_contains($error->getMessage(), 'isolated personal removal failure'), 'injected event failure');
        } finally {
            $f->db->query("DROP TRIGGER {$p}deny_insert");
        }
        assertSameValue($history, personalHistory($f), 'both writes roll back when '.$table.' fails');
    }
    $removed = $remove($ownId, 2, 11);
    assertSameValue('removed', $removed['status'], 'confirmed cancellation and removal');
    [$marks, , $events] = $history = personalHistory($f);
    assertSameValue(['1','0'], array_column($marks, 'added'), 'list history retained');
    assertSameValue(['9401','9401'], array_column($marks, 'user_id'), 'both list events belong to the covering engineer');
    assertSameValue(['2026-09-10T09:30:00+03:00','2026-09-10T09:30:00+03:00'], array_column($marks, 'occurred_at'), 'list events use application clock');
    assertSameValue(['inspection_scheduled','inspection_scheduled','inspection_rescheduled','inspection_cancelled'], array_column($events, 'event_type'), 'plan history retained');
    assertSameValue((string)$ownId, $events[3]['schedule_id'], 'only the confirmed plan cancelled');
    assertSameValue($removed, $remove($ownId, 2, 11), 'atomic removal replays');
    assertSameValue($history, personalHistory($f), 'replay emits no extra event');
    assertSameValue([], $queue()->queue($cover), 'cover list empty after removal');
    assertSameValue($colleague, $planning->currentPlan($assigned, $object), 'colleague visit survives');
    assertSameValue(null, $queue()->queue($cover, 1, 50, 'all')[0]['inspectionPlan'], 'remaining colleague plan is not editable');
    assertSameValue($assignments, $f->rows('fm2_control_engineer_assignments'), 'planning and removal never reassign');

    // The first two objects in «Все» must not occupy either slot in «Мои».
    $own = 451203;
    $other = 451204;
    foreach ([451202 => $assigned, $own => $cover, $other => $assigned] as $id => $engineer) {
        $case = 6101 + $id - $object;
        $f->object($id, $case, 'working', address: $id === $other ? 'Лесная улица, 84' : 'Синтетический адрес');
        assignControlEngineer($f, $id, $case, $engineer);
    }
    $assignments = $f->rows('fm2_control_engineer_assignments');
    $toggle = static fn(int $actor, int $id, bool $add, int $version, int $request) =>
        $planning->setPersonalObject($actor, $id, $add, $version, null, 0, personalRequest($request));
    $others = static fn() => [$queue()->queue($assigned), $queue()->queue($manager, 1, 50, 'all')];
    $before = $others();
    assertSameValue([$own], array_column($queue()->queue($cover), 'id'), 'assigned objects always included');
    assertSameValue([], $queue()->queue($cover, 1, 50, 'mine', 'лесная'), 'search does not widen mine');
    $offlineIds = static fn(int $actor) => array_column($queue()->offlineManifest($actor)['items'], 'objectId');
    assertSameValue([$own], $offlineIds($cover), 'only assigned checklist before starring');
    $added = $toggle($cover, $other, true, 0, 12);
    assertSameValue('added', $added['status'], 'add without a plan');
    assertSameValue($added, $toggle($cover, $other, true, 0, 12), 'repeat addition from another submission');
    assertSameValue($before, $others(), 'personal addition invisible to both colleague and manager');
    assertSameValue([$own, $other], $offlineIds($cover), 'starred checklist prepared alongside assignment');
    assertSameValue([], $offlineIds($manager), 'personal checklist not shared with manager');
    $one = $queue()->queue($cover, 1, 1);
    $two = $queue()->queue($cover, 2, 1);
    assertSameValue([2, 2, $own, $other], [$one[0]['_pagination']['total'], $two[0]['_pagination']['pages'], $one[0]['id'], $two[0]['id']], 'union before pagination');
    assertSameValue([$other], array_column($queue()->queue($cover, 1, 1, 'mine', 'лесная'), 'id'), 'search finds personal addition on a new reader');
    assertSameValue([true, 1, $assigned], [$two[0]['personalAdded'], $two[0]['personalVersion'], $two[0]['controlEngineer']['userId']], 'added once with original assignee');
    $history = personalHistory($f);
    assertSameValue('request_conflict', $toggle($cover, $other, false, 1, 12)['status'], 'same key cannot change intent');
    assertSameValue('conflict', $toggle($cover, $other, false, 0, 13)['status'], 'stale list version');
    assertSameValue('access_denied', $toggle($cover, $own, false, 0, 14)['status'], 'cannot remove assigned object');
    assertSameValue('access_denied', $toggle($manager, $other, false, 1, 15)['status'], 'management access does not confer list control');
    assertSameValue('not_found', $toggle($cover, 999999, true, 0, 16)['status'], 'missing object is not addable');
    $f->completion(6102, 'pto_act');
    assertSameValue('not_found', $toggle($cover, 451202, true, 0, 17)['status'], 'PTO-only object not in queue cannot be added');
    $f->db->query("DELETE FROM {$p}fm2_pilot_role_permissions WHERE role_id=9212 AND permission='construction_control.read'");
    assertSameValue('access_denied', $toggle($cover, $other, false, 1, 22)['status'], 'existing mark grants no list access');
    assertSameValue('not_found', $planning->createInspectionPlan($cover, $other, 0, '2099-06-22', personalRequest(23))['status'], 'existing mark grants no planning access');
    $f->insert($p.'fm2_pilot_role_permissions', ['role_id' => 9212, 'permission' => 'construction_control.read']);
    $f->db->query("UPDATE {$p}fm2_pilot_users SET status=0 WHERE user_id=$cover");
    assertSameValue('access_denied', $toggle($cover, $other, false, 1, 18)['status'], 'inactive engineer cannot change list');
    $f->db->query("UPDATE {$p}fm2_pilot_users SET status=1 WHERE user_id=$cover");
    assertSameValue($history, personalHistory($f), 'denials never mutate list or plans');
    $plan = $planning->createInspectionPlan($cover, $other, 0, '2099-06-22', personalRequest(19));
    assertSameValue('scheduled', $plan['status'], 'plan an already added object');
    assertSameValue('cancelled', $planning->cancelInspectionPlan($cover, $other, $plan['scheduleId'], 1, personalRequest(20))['status'], 'cancel plan separately');
    assertSameValue($history[0], $f->rows('fm2_control_list_events'), 'standalone cancellation preserves personal addition');
    assertSameValue('removed', $toggle($cover, $other, false, 1, 21)['status'], 'remove immediately without a plan');
    assertSameValue([$own], $offlineIds($cover), 'unstar drops only the personal checklist');
    assertSameValue([$own], array_column($queue()->queue($cover), 'id'), 'assigned object remains');
    assertSameValue($assignments, $f->rows('fm2_control_engineer_assignments'), 'adding and removing preserve assignments');
    $joint = $planning->createInspectionPlan($cover, $object, 0, '2099-06-18', personalRequest(301));
    assertSameValue('scheduled', $joint['status'], 'different engineers can create plans for the same day');
    $beforeRetry = personalHistory($f);
    $retry = FMonitor2\InstallationProcess\InspectionPlanningObjectBoundSchemaMigration::apply($f->db, $p, '2026-09-10');
    assertSameValue([], $retry['tablesUpgraded'] ?? null, 'replaying the earlier migration accepts parallel plans');
    assertSameValue($beforeRetry, personalHistory($f), 'migration retry preserves both owners and events');
    $card = $queue()->cardInspectionPlans($cover, $object);
    assertSameValue([$foreignId, $joint['scheduleId']], array_column($card, 'scheduleId'), 'both visits in the card');
    assertSameValue(['2099-06-18','2099-06-18'], array_column($card, 'inspectionDate'), 'no synthetic date shown');
    echo "PASS: personal-control-objects list, independent visits, confirmation and rollback\n";
} finally {
    $f->close();
}
