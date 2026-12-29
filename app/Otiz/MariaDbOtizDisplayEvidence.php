<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;

use FMonitor2\InspectionEvidence\MariaDbLegacyChecklistSync;
use yii\db\Connection;

/** Read-only evidence for a bounded group of objects in one committed snapshot. */
final class MariaDbOtizDisplayEvidence
{
    public array $cases = [], $revisions = [], $templates = [], $applications = [],
        $originals = [], $operations = [], $installers = [], $historicalCases = [];

    public function __construct(private readonly Connection $db, private readonly string $prefix, array $objects)
    {
        $in = implode(',', array_map('intval', $objects));
        $cases = $db->createCommand("SELECT id,legacy_installation_object_id,process_state FROM `{$prefix}fm2_installation_cases`
            WHERE legacy_installation_object_id IN ($in) AND process_state IN ('working','completed')")->queryAll();
        foreach ($cases as $row) $this->cases[$row['legacy_installation_object_id']][] = $row;
        if (!$cases) return;
        $ids = implode(',', array_map('intval', array_column($cases, 'id')));
        foreach ($db->createCommand("SELECT installation_case_id,revision_no FROM `{$prefix}fm2_checklist_revisions`
            WHERE installation_case_id IN ($ids)")->queryAll() as $row) {
            $this->revisions[$row['installation_case_id']] = $row;
        }
        $subjects = "'" . str_replace(',', "','", $ids) . "'";
        $links = $db->createCommand("SELECT subject_id,template_snapshot_id,template_snapshot_version,template_content_sha256,effective_at
            FROM `{$prefix}fm2_checklist_template_associations`
            WHERE subject_kind='operational_case' AND subject_id IN ($subjects)")->queryAll();
        if (!$links) return;
        // Transfer each snapshot once, without trusting the digest claimed by a link.
        $snapshotIds = array_unique(array_column($links, 'template_snapshot_id'));
        $marks = implode(',', array_fill(0, count($snapshotIds), '?'));
        $payloads = $snapshots = [];
        foreach ($db->createCommand("SELECT id,snapshot_version,content_sha256,payload_json
            FROM `{$prefix}fm2_checklist_template_snapshots` WHERE id IN ($marks)",
            array_combine(range(1, count($snapshotIds)), $snapshotIds))->queryAll() as $row) {
            $payload = (string)$row['payload_json'];
            unset($row['payload_json']);
            $row['template'] = $payloads[$payload] ??= new OtizAdmissionTemplate($payload);
            $snapshots[$row['id']] = $row;
        }
        foreach ($links as $link) {
            $snapshot = $snapshots[$link['template_snapshot_id']] ?? null;
            if ($snapshot !== null) $this->templates[$link['subject_id']][] = $link + $snapshot;
        }
        foreach ($db->createCommand("SELECT * FROM `{$prefix}fm2_assignment_order_applications`
            WHERE installation_case_id IN ($ids) ORDER BY installation_case_id,application_sequence")->queryAll() as $row) {
            $this->applications[$row['installation_case_id']][$row['object_id']][] = $row;
        }
        foreach ($db->createCommand("SELECT a.application_id,r.composition_identity,r.composition_sha256,v.revision_number
            FROM `{$prefix}fm2_assignment_order_applications` a JOIN `{$prefix}fm2_assignment_order_original_roots` r
            ON r.installation_case_id=a.installation_case_id AND r.assignment_order_id=a.assignment_order_id
            JOIN `{$prefix}fm2_assignment_order_original_revisions` v ON v.root_original_id=r.root_original_id AND v.revision_id=a.original_revision_id
            WHERE a.installation_case_id IN ($ids)")->queryAll() as $row) {
            $this->originals[$row['application_id']] = $row;
        }
    }

    /** The command caller adds FOR UPDATE; the display caller owns a consistent read. */
    public static function operationQuery(string $prefix, array $caseIds): string
    {
        $where = self::operationFilter($caseIds);
        return "SELECT o.installation_case_id,o.accepted_revision,o.client_operation_id,
            o.item_id,o.operation_type,o.payload_json,o.server_received_at,o.template_snapshot_id,
            o.template_snapshot_version,o.template_content_sha256 FROM `{$prefix}fm2_checklist_operations` o WHERE $where
            ORDER BY o.installation_case_id,o.accepted_revision,o.id";
    }

    /** Both the evaluator and the live digest must include exactly the same operations. */
    public static function operationFilter(array $caseIds): string
    {
        $ids = implode(',', array_map('intval', $caseIds));
        return "o.installation_case_id IN ($ids) AND NOT (o.actor_user_id=0 AND o.device_installation_id=:device)
            AND o.operation_type IN ('item_completed','item_installers_changed','completion_retracted')";
    }

    /** Read only cases which passed the lightweight checks, on the same connection. */
    public function loadHistory(array $caseIds): void
    {
        if (!$caseIds) return;
        $db = $this->db;
        $prefix = $this->prefix;
        $where = self::operationFilter($caseIds);
        $params = [':device'=>MariaDbLegacyChecklistSync::DEVICE_ID];
        foreach ($db->createCommand(self::operationQuery($prefix, $caseIds), $params)->queryAll() as $row) {
            $this->operations[$row['installation_case_id']][] = $row;
        }
        $historical = [];
        foreach ($db->createCommand("SELECT o.installation_case_id AS evidence_case,
            i.client_operation_id,i.installer_tab_id,i.assignment_source FROM `{$prefix}fm2_checklist_operations` o
            JOIN `{$prefix}fm2_checklist_operation_installers` i ON i.client_operation_id=o.client_operation_id
            WHERE $where", $params)->queryAll() as $row) {
            // Grouping uses operation IDs. Tabs and historical proof rows are sorted
            // by the evaluator; a second SQL sort would materialize all installer rows.
            $case = $row['evidence_case'];
            if ($row['assignment_source'] === 'payroll_historical_reconstruction') {
                $historical[$row['client_operation_id']] = $case;
            } else {
                unset($row['evidence_case']);
                $this->installers[$case][$row['client_operation_id']][] = $row;
            }
        }
        // Only historical work hashes the original installer row (including column
        // order). Fetch those bytes in the same consistent read, never per operation.
        foreach (array_chunk($historical, 500, true) as $operations) {
            $marks = implode(',',array_fill(0,count($operations),'?'));
            $rows = $db->createCommand("SELECT * FROM `{$prefix}fm2_checklist_operation_installers`
                WHERE client_operation_id IN ($marks) AND assignment_source='payroll_historical_reconstruction'",
                array_combine(range(1,count($operations)),array_keys($operations)))->queryAll();
            foreach ($rows as $row) {
                $case = $operations[$row['client_operation_id']];
                $this->historicalCases[$case] = true;
                $this->installers[$case][$row['client_operation_id']][] = $row;
            }
        }
    }
}
