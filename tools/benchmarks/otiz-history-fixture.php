<?php
declare(strict_types=1);

use FMonitor2\Otiz\{MariaDbNativePremiumInputs, MariaDbOtizSettlementV2Access, OtizSettlementV2, OtizSettlementV2DraftBuilder};
use FMonitor2\Tests\Support\OtizContractFixture;
use yii\db\Connection;

function historyClock(): string
{
    // Include the actual HTTP receipt times in the financial snapshot.
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow')))->modify('+1 day')->format(DATE_ATOM);
}

/** Complete the first section through Yii and pay it before adding any other cases. */
function seedPaidHistory(InspectionFixture $fixture, Connection $yii, int $depth): int
{
    $http = $fixture->http;
    $db = $http->db;
    $p = $http->p;
    OtizContractFixture::seed($http, 30);
    $csrf = InspectionFixture::csrf($fixture->page());
    for ($i = 0; $i < $depth; ++$i) {
        $operation = InspectionFixture::operation(20000 + $i, $i, $i < 9 ? 28 + $i : 29);
        $operation['deviceTime'] = '2026-09-03T10:00:00+03:00';
        $operation['installerTabIds'] = [7001, 7002];
        if ($i >= 9) {
            // Preserve item 28 as a single attribution for the same-revision correction.
            $operation['type'] = 'item_installers_changed';
            if ($i % 2) $operation['installerTabIds'] = [7002, 7001];
        }
        $result = InspectionFixture::result($fixture->send($operation, $csrf), 200, 'accepted');
        assertSameValue($i + 1, $result['revision'], 'accepted history depth');
    }
    $db->query("INSERT INTO {$p}fm2_pilot_role_permissions(role_id,permission) VALUES(7,'otiz.manage')");
    $raw = $db->query("SELECT payload_json FROM {$p}fm2_pilot_object_details WHERE object_id=4512")->fetch_column();
    $card = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
    $card['fields']['lift_type'] = ['raw'=>'1', 'display'=>'Пассажирский'];
    $json = json_encode($card, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512")
        ->execute([$json, hash('sha256', $json)]);
    $db->query("UPDATE {$p}fm_maintable SET plan_finish_date='2026-10-01' WHERE id=4512");
    $access = new MariaDbOtizSettlementV2Access($yii, $p);
    $builder = new OtizSettlementV2DraftBuilder($yii, $p, $p, historyClock(...));
    $owner = new OtizSettlementV2($yii, $p, historyClock(...), fn(int $id) => $access->admission($id), $p);
    $uuid = static fn(int $i) => sprintf('dddddddd-dddd-4ddd-8ddd-%012d', $i);
    $draft = $owner->createDraft(73, $builder->build(73, '2026-09-10'), $uuid(1));
    $id = $draft['calculationId'];
    $accepted = $owner->accept(73, $id, $draft['revision'], $uuid(2));
    $paid = $owner->markPaid(73, $id, $accepted['revision'], '2026-09-10', $uuid(3));
    assertSameValue(9750000, $paid['paidCents'], 'paid original');
    return $id;
}

/** Bulk copy a single case's evidence; keep the HTTP operation and both assignment snapshots together. */
function insertEvidence(mysqli $db, string $table, array $rows): void
{
    $fields = implode('`,`', array_keys($rows[0]));
    $marks = '(' . implode(',', array_fill(0, count($rows[0]), '?')) . ')';
    $values = implode(',', array_fill(0, count($rows), $marks));
    $db->prepare("INSERT INTO `$table` (`$fields`) VALUES $values")->execute(array_merge(...array_map('array_values', $rows)));
}

function cloneHistories(PreopeningFixture $http, int $depth): void
{
    $p = $http->p;
    $db = $http->db;
    $one = static fn($table, $where) => $db->query("SELECT * FROM {$p}fm2_{$table} WHERE $where")->fetch_assoc();
    $app = $one('assignment_order_applications', 'installation_case_id=6101');
    $order = $app['assignment_order_id'];
    $rows = [
        'installation_cases'=>$one('installation_cases', 'id=6101'),
        'checklist_template_associations'=>$one('checklist_template_associations', "subject_kind='operational_case' AND subject_id='6101'"),
        'checklist_revisions'=>$one('checklist_revisions', 'installation_case_id=6101'),
        'assignment_order_identities'=>$one('assignment_order_identities', "assignment_order_id=$order"),
        'process_events'=>$one('process_events', 'id='.$app['process_event_id']),
        'assignment_order_original_roots'=>$one('assignment_order_original_roots', "assignment_order_id=$order"),
        'assignment_order_original_revisions'=>$one('assignment_order_original_revisions', "revision_id='".$db->real_escape_string($app['original_revision_id'])."'"),
        'assignment_order_applications'=>$app,
    ];
    $operations = $http->rows('fm2_checklist_operations');
    assertSameValue($depth, count($operations), 'original history');
    $installers = [];
    foreach ($http->rows('fm2_checklist_operation_installers') as $row) $installers[$row['client_operation_id']][] = $row;
    $db->begin_transaction();
    for ($i = 1; $i < 243; ++$i) {
        $case = 6101 + $i;
        $object = 4512 + $i;
        $id = 10000 + $i;
        $identity = 'composition-'.$id.'-v'.$app['order_version'];
        $hash = hash('sha256', json_encode(['caseId'=>$case, 'compositionIdentity'=>$identity,
            'engineerUserId'=>73, 'installers'=>[7001,7002], 'orderId'=>$id], JSON_THROW_ON_ERROR));
        $root = 'test-root-'.$i;
        $rev = 'test-revision-'.$i;
        $request = sprintf('eedddddd-dddd-4ddd-8ddd-%012d', $i);
        $composition = ['installation_case_id'=>$case, 'assignment_order_id'=>$id,
            'composition_identity'=>$identity, 'composition_sha256'=>$hash];
        $changes = [
            'installation_cases'=>['id'=>$case, 'legacy_installation_object_id'=>$object],
            'checklist_template_associations'=>['id'=>null, 'subject_id'=>$case],
            'checklist_revisions'=>['installation_case_id'=>$case],
            'assignment_order_identities'=>['assignment_order_id'=>$id, 'installation_case_id'=>$case],
            'process_events'=>['id'=>$id, 'installation_case_id'=>$case],
            'assignment_order_original_roots'=>$composition + ['root_original_id'=>$root, 'current_revision_id'=>$rev],
            'assignment_order_original_revisions'=>['root_original_id'=>$root, 'revision_id'=>$rev,
                'operation_fingerprint'=>hash('sha256', $rev), 'request_id'=>$request],
            'assignment_order_applications'=>$composition + ['application_id'=>null, 'object_id'=>$object,
                'original_revision_id'=>$rev, 'process_event_id'=>$id, 'request_id'=>$request],
        ];
        foreach ($rows as $name => $row) $http->insert($p.'fm2_'.$name, array_replace($row, $changes[$name]));
        $history = $assignments = [];
        foreach ($operations as $k => $op) {
            $client = sprintf('bbdddddd-dddd-4ddd-8ddd-%012d', $i * 100 + $k);
            $history[] = array_replace($op, ['id'=>null, 'installation_case_id'=>$case, 'client_operation_id'=>$client]);
            foreach ($installers[$op['client_operation_id']] as $ins) {
                $assignments[] = array_replace($ins, ['client_operation_id'=>$client]);
            }
        }
        insertEvidence($db, $p.'fm2_checklist_operations', $history);
        insertEvidence($db, $p.'fm2_checklist_operation_installers', $assignments);
    }
    $db->query("UPDATE {$p}fm2_checklist_revisions SET history_version=0");
    assertSameValue(243, $db->affected_rows, 'initialize every revision');
    $db->commit();
}

/** Simulate a correction without changing the revision number in the disposable fixture only. */
function changeInstaller(PreopeningFixture $http, int $case): void
{
    $db = $http->db;
    $p = $http->p;
    $db->begin_transaction();
    $db->query("UPDATE {$p}fm2_checklist_revisions SET history_version=history_version+1 WHERE installation_case_id=$case");
    assertSameValue(1, $db->affected_rows, 'one changed history');
    $db->query("UPDATE {$p}fm2_checklist_operation_installers i JOIN {$p}fm2_checklist_operations o USING(client_operation_id)
        SET i.installer_tab_id=7010 WHERE o.installation_case_id=$case AND o.item_id=28 AND i.installer_tab_id=7001");
    assertSameValue(1, $db->affected_rows, 'one changed installer');
    $db->commit();
}

function seedReconstructions(PreopeningFixture $http): void
{
    $db = $http->db;
    $p = $http->p;
    $db->begin_transaction();
    $db->query("UPDATE {$p}fm2_checklist_operation_installers i JOIN {$p}fm2_checklist_operations o USING(client_operation_id)
        SET i.assignment_source='payroll_historical_reconstruction' WHERE o.installation_case_id IN (6101,6102) AND o.item_id=28");
    assertSameValue(4, $db->affected_rows, 'paid and unproven attributions');
    $reader = new MariaDbNativePremiumInputs($db, $p, $p, historyClock(...));
    $works = $reader->forDate('2026-09-10')[0]['sourceEvidence']['progress']['works'];
    $source = 'case-6101-item-28';
    $hash = array_column($works, 'sourceRevision', 'sourceId')[$source];
    $binding = ['classification'=>'OWNER_AUTHORIZED_PAYROLL_ATTRIBUTION_RECONSTRUCTION',
        'rightKey'=>"4512|checklist|$source|progress", 'sourceRevisionAfter'=>$hash];
    $db->prepare("UPDATE {$p}fm2_checklist_operations SET payload_json=JSON_SET(payload_json,'$.payrollAttributionCorrection',JSON_EXTRACT(?,'$'))
        WHERE installation_case_id=6101 AND item_id=28")->execute([json_encode($binding, JSON_THROW_ON_ERROR)]);
    $db->prepare("UPDATE {$p}fm2_otiz_entitlement_claims SET source_revision=? WHERE active=1 AND source_id=?")->execute([$hash, $source]);
    $db->query("UPDATE {$p}fm2_checklist_revisions SET history_version=1 WHERE installation_case_id IN (6101,6102)");
    $db->commit();
}

function seedDrafts(PreopeningFixture $http, array $ids): array
{
    $db = $http->db;
    $insert = $db->prepare("INSERT INTO {$http->p}fm2_otiz_calculation_revisions
        (status,report_date,actor_user_id,input_json,projection_json,created_at,updated_at)
        VALUES('draft',?,73,'{}',?,'2026-09-10T00:00:00+03:00','2026-09-10T00:00:00+03:00')");
    $drafts = [];
    for ($i = 0; $i < 27; ++$i) {
        $members = $i === 0 ? [4512,4513,4514] : array_slice($ids, ($i - 1) * 9, 9);
        $projection = ['objects'=>array_map(static fn($id) => ['objectId'=>$id], $members),
            'totalCents'=>10000, 'blockingReason'=>null];
        $insert->execute([$i === 26 ? '2025-09-10' : '2026-09-10', json_encode($projection, JSON_THROW_ON_ERROR)]);
        $drafts[] = $db->insert_id;
    }
    return $drafts;
}
