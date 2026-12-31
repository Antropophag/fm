<?php
declare(strict_types=1);

namespace FMonitor2\Otiz;

use FMonitor2\InstallationProcess\YiiObjectCardApplicationIntegrity;
use yii\db\Connection;

/** Read-only admission derived from the append-only native order/checklist evidence. */
final class MariaDbNativeOtizAdmission
{
    public function __construct(private Connection $db, private string $prefix) {}

    public function read(int $objectId): array
    {
        $owned = $this->db->getTransaction() === null;
        $tx = $owned ? $this->db->beginTransaction() : null;
        try {
            $proof = $this->prepare($objectId);
            $result = isset($proof['decision']) ? $proof : $this->evaluate($objectId, $proof);
            if ($tx !== null) $tx->commit();
            return $result;
        } catch (\Throwable) {
            if ($tx !== null && $tx->isActive) $tx->rollBack();
            return $this->unknown('NATIVE_EVIDENCE_UNPROVEN');
        }
    }

    /** @internal Called only in the display snapshot, never to authorize a command. */
    public function display(array $objectIds, array $index = [], ?OtizDisplayMetrics $metrics = null, ?OtizHistoryEpoch $epoch = null): array
    {
        return $this->resolve($objectIds, $index, false, $metrics, $epoch);
    }

    /** @internal Recompute from scratch; never publish an earlier projection as new evidence. */
    public function projectionRows(array $objectIds, ?OtizHistoryEpoch $epoch = null): array
    {
        return $this->resolve($objectIds, [], true, null, $epoch);
    }

    private function resolve(array $objectIds, array $index, bool $building, ?OtizDisplayMetrics $metrics, ?OtizHistoryEpoch $epoch): array
    {
        $start = hrtime(true);
        $batch = new MariaDbOtizDisplayEvidence($this->db, $this->prefix, $objectIds);
        $results = $pending = [];
        foreach ($objectIds as $id) {
            try {
                $proof = $this->prepare($id, $batch);
                $results[$id] = $proof;
                if (!isset($proof['decision'])) $pending[$id] = $proof['caseId'];
            } catch (\Throwable) {
                $results[$id] = $this->unknown('NATIVE_EVIDENCE_UNPROVEN');
            }
        }
        $eligible = count($pending);
        $candidates = $building ? $pending : array_intersect_key($pending, $index);
        $keys = [];
        if ($candidates) {
            try {
                $fingerprint = new MariaDbOtizHistoryFingerprint($this->db, $this->prefix);
                $keys = $epoch ? $fingerprint->versioned($candidates, $results, $epoch)
                    : $fingerprint->keys($candidates, $results);
            } catch (\Throwable $error) {
                if ($building) throw $error;
                // An unavailable digest must not make the registry unavailable.
            }
        }
        $verifiedPaid = [];
        if ($building) {
            $pending = array_intersect_key($pending, $keys);
        } else {
            // Recheck claims, allocations and reversals in the same snapshot as the
            // version. Never use a checklist version alone for reconstructed work.
            $historical = [];
            foreach ($keys as $id => $key) {
                if (isset($index[$id]['paid'])) $historical[] = $id;
            }
            foreach (array_chunk($historical, 100) as $ids) {
                try {
                    $live = $this->paidWork($ids);
                    foreach ($ids as $id) {
                        $facts = $live[$id] ?? [];
                        $keys[$id] = self::paidKey($keys[$id], $facts);
                        if (!hash_equals($keys[$id], $index[$id]['key'])) $verifiedPaid[$id] = $facts;
                    }
                } catch (\Throwable) {
                    // No hit without positive proof. Retry through the full evaluator.
                    foreach ($ids as $id) unset($keys[$id], $verifiedPaid[$id]);
                }
            }
            foreach ($keys as $id => $key) {
                if (!hash_equals($key, $index[$id]['key'])) continue;
                $results[$id] = $index[$id]['result'];
                unset($pending[$id]);
            }
        }
        $verified = hrtime(true);
        if ($metrics !== null) {
            $metrics->native += count($objectIds);
            $metrics->verifyNs += $verified - $start;
            $hits = $eligible - count($pending);
            $metrics->missing += $eligible - count($candidates);
            $metrics->unverified += count($candidates) - count($keys);
            $metrics->changed += count($keys) - $hits;
            $metrics->hits += $hits;
        }
        foreach (array_chunk($pending, 100, true) as $chunk) {
            $batch->loadHistory($chunk);
            $historical = [];
            foreach ($chunk as $id => $caseId) {
                if (isset($batch->historicalCases[$caseId]) && !isset($verifiedPaid[$id])) $historical[] = $id;
            }
            try {
                $paid = $historical ? $this->paidWork($historical) : [];
            } catch (\Throwable $error) {
                if ($building) throw $error;
                $paid = null;
            }
            foreach ($chunk as $id => $caseId) {
                try {
                    if ($paid === null && isset($batch->historicalCases[$caseId]) && !isset($verifiedPaid[$id])) {
                        $results[$id] = $this->unknown('NATIVE_EVIDENCE_UNPROVEN');
                        continue;
                    }
                    $facts = $verifiedPaid[$id] ?? $paid[$id] ?? [];
                    $results[$id] = $this->evaluate($id, $results[$id], $batch, $facts);
                    if ($building && $epoch && isset($batch->historicalCases[$caseId])) {
                        $keys[$id] = self::paidKey($keys[$id], $facts);
                    }
                } catch (\Throwable) {
                    $results[$id] = $this->unknown('NATIVE_EVIDENCE_UNPROVEN');
                }
            }
            // A stale index may miss the entire page. Release the heavy rows before the next batch.
            $batch->operations = $batch->installers = [];
            unset($paid);
        }
        if ($metrics !== null && $pending) $metrics->recomputeNs += hrtime(true) - $verified;
        if (!$building) return $results;
        $entries = [];
        foreach ($pending as $id => $caseId) {
            $reconstructed = isset($batch->historicalCases[$caseId]);
            if (($reconstructed && !$epoch) || $results[$id]['decision'] === 'unknown') continue;
            $entries[$id] = ['key'=>$keys[$id], 'result'=>$results[$id]];
            if ($reconstructed) $entries[$id]['paid'] = true;
        }
        return $entries;
    }

    /** Returns either a final unknown decision or the validated inputs for the history pass. */
    private function prepare(int $objectId, ?MariaDbOtizDisplayEvidence $batch = null): array
    {
        $cases = $batch ? ($batch->cases[$objectId] ?? []) : $this->db->createCommand("SELECT id,process_state FROM `{$this->prefix}fm2_installation_cases` WHERE legacy_installation_object_id=:o AND process_state IN('working','completed') FOR UPDATE", [':o'=>$objectId])->queryAll();
        if (count($cases) !== 1) return $this->unknown('NATIVE_CASE_UNPROVEN');
        $caseId = (int)$cases[0]['id'];
        $revision = $batch ? ($batch->revisions[$caseId] ?? false) : $this->db->createCommand("SELECT revision_no,updated_at FROM `{$this->prefix}fm2_checklist_revisions` WHERE installation_case_id=:c FOR UPDATE", [':c'=>$caseId])->queryOne();
        if ($revision === false) return $this->unknown('NATIVE_CHECKLIST_UNPROVEN');

        $templateRows = $batch ? ($batch->templates[$caseId] ?? []) : $this->db->createCommand("SELECT a.template_snapshot_id,a.template_snapshot_version,a.template_content_sha256,a.effective_at,t.snapshot_version,t.content_sha256,t.payload_json FROM `{$this->prefix}fm2_checklist_template_associations` a JOIN `{$this->prefix}fm2_checklist_template_snapshots` t ON t.id=a.template_snapshot_id WHERE a.subject_kind='operational_case' AND a.subject_id=:c FOR UPDATE", [':c'=>(string)$caseId])->queryAll();
        if (count($templateRows) !== 1) return $this->unknown('NATIVE_TEMPLATE_UNPROVEN');
        $template = $templateRows[0];
        if ((string)$template['template_snapshot_version'] !== (string)$template['snapshot_version'] ||
            !hash_equals((string)$template['template_content_sha256'], (string)$template['content_sha256'])) {
            return $this->unknown('NATIVE_TEMPLATE_UNPROVEN');
        }
        $payload = $batch ? $template['template'] : new OtizAdmissionTemplate((string)$template['payload_json']);
        $defined = $payload->definitions((string)$template['content_sha256']);
        if ($defined === []) return $this->unknown('NATIVE_TEMPLATE_UNPROVEN');

        $applications = $batch ? ($batch->applications[$caseId][$objectId] ?? []) : $this->db->createCommand("SELECT * FROM `{$this->prefix}fm2_assignment_order_applications` WHERE installation_case_id=:c AND object_id=:o ORDER BY application_sequence FOR UPDATE", [':c'=>$caseId,':o'=>$objectId])->queryAll();
        if ($applications === []) return $this->unknown('NATIVE_COMPOSITION_UNPROVEN');
        $validated = [];
        foreach ($applications as $application) {
            $selected = json_decode((string)$application['selected_snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($selected) || array_keys($selected) !== ['selectedInstallers','selectedEngineer']) return $this->unknown('NATIVE_COMPOSITION_UNPROVEN');
            YiiObjectCardApplicationIntegrity::validateComposition($application, $selected);
            if (!$this->originalValid($application, $batch)) return $this->unknown('NATIVE_ORIGINAL_UNPROVEN');
            $roster = array_map(static fn(array $i): string => (string)(int)$i['tabId'], $selected['selectedInstallers']);
            sort($roster, SORT_STRING);
            $validated[] = ['at'=>OtizAdmissionKernel::instant((string)$application['applied_at_utc']), 'row'=>$application, 'roster'=>$roster];
        }

        $state = $cases[0]['process_state'];
        return compact('caseId', 'state', 'revision', 'template', 'defined', 'validated');
    }

    private function evaluate(int $objectId, array $proof, ?MariaDbOtizDisplayEvidence $batch = null, array $paid = []): array
    {
        $caseId = $proof['caseId'];
        $operations = $batch ? ($batch->operations[$caseId] ?? []) : $this->db->createCommand(
            MariaDbOtizDisplayEvidence::operationQuery($this->prefix, [$caseId]) . ' FOR UPDATE',
            [':device'=>\FMonitor2\InspectionEvidence\MariaDbLegacyChecklistSync::DEVICE_ID],
        )->queryAll();
        if ($operations === []) return $this->unknown('NATIVE_WORK_UNPROVEN');
        if ($batch) {
            $installers = $batch->installers[$caseId] ?? [];
        } else {
            $ids = array_column($operations, 'client_operation_id');
            $params=[];$marks=[];foreach($ids as$i=>$id){$key=':i'.$i;$marks[]=$key;$params[$key]=$id;}
            $installerRows = $this->db->createCommand("SELECT * FROM `{$this->prefix}fm2_checklist_operation_installers` WHERE client_operation_id IN(".implode(',',$marks).") ORDER BY BINARY client_operation_id,installer_tab_id FOR UPDATE", $params)->queryAll();
            $installers = [];
            foreach ($installerRows as $row) $installers[$row['client_operation_id']][] = $row;
            if (in_array('payroll_historical_reconstruction', array_column($installerRows, 'assignment_source'), true)) {
                $paid = $this->paidWork([$objectId])[$objectId] ?? [];
            }
        }
        return OtizAdmissionKernel::evaluate($objectId, $proof, $operations, $installers, $paid);
    }

    private function originalValid(array $application, ?MariaDbOtizDisplayEvidence $batch): bool
    {
        $row=$batch ? ($batch->originals[$application['application_id']] ?? false) : $this->db->createCommand("SELECT r.root_original_id,r.composition_identity,r.composition_sha256,v.revision_number FROM `{$this->prefix}fm2_assignment_order_original_roots` r JOIN `{$this->prefix}fm2_assignment_order_original_revisions` v ON v.root_original_id=r.root_original_id AND v.revision_id=:revision WHERE r.installation_case_id=:c AND r.assignment_order_id=:o FOR UPDATE",[':revision'=>$application['original_revision_id'],':c'=>$application['installation_case_id'],':o'=>$application['assignment_order_id']])->queryOne();
        return $row!==false&&(string)$row['composition_identity']===(string)$application['composition_identity']&&hash_equals((string)$row['composition_sha256'],(string)$application['composition_sha256'])&&(int)$row['revision_number']===(int)$application['original_revision_number'];
    }

    /** Only closed rights with a matching frontier and actual, unreversed payments. */
    private static function paidKey(string $historyKey, array $paid): string
    {
        // Canonicalize exactly the membership set used by OtizAdmissionKernel,
        // independent of SQL row order. The original signed key remains a component.
        $tuples = [];
        foreach ($paid as $source => $revisions) {
            foreach ($revisions as $revision => $tabs) {
                foreach ($tabs as $tab => $_) {
                    $tuples[] = json_encode([$source, $revision, $tab], JSON_THROW_ON_ERROR);
                }
            }
        }
        sort($tuples, SORT_STRING);
        return hash('sha256', "OtizPaidWork/v1\0" . $historyKey . "\0" . implode("\0", $tuples));
    }

    private function paidWork(array $objectIds): array
    {
        $p = $this->prefix;
        $in = implode(',', array_map('intval', $objectIds));
        $rows = $this->db->createCommand("SELECT c.object_id,c.source_id,c.source_revision,b.tab_number
            FROM `{$p}fm2_otiz_entitlement_claims` c
            JOIN `{$p}fm2_otiz_calculation_revisions` r ON r.id=c.calculation_id AND r.status='accepted'
            JOIN `{$p}fm2_otiz_entitlement_frontiers` f ON f.right_key=CONCAT(c.object_id,'|checklist|',c.source_id,'|progress') AND f.claimed_cents=c.gross_cents
            JOIN `{$p}fm2_otiz_recipient_obligations` b ON b.calculation_id=c.calculation_id AND b.object_id=c.object_id
            JOIN `{$p}fm2_otiz_payment_allocations` a ON a.obligation_id=b.id
            JOIN `{$p}fm2_otiz_payment_facts` pay ON pay.id=a.payment_id AND pay.calculation_id=c.calculation_id
            LEFT JOIN `{$p}fm2_otiz_payment_reversals` reversal ON reversal.payment_id=pay.id
            WHERE c.object_id IN ($in) AND c.active=1 AND c.source_kind='checklist' AND c.entitlement_kind='progress'
              AND c.gross_cents>0 AND b.amount_cents>0 AND reversal.id IS NULL
            GROUP BY c.object_id,c.id,c.source_id,c.source_revision,b.id,b.tab_number,b.amount_cents
            HAVING SUM(a.amount_cents)=b.amount_cents")->queryAll();
        $paid = [];
        foreach ($rows as $row) $paid[$row['object_id']][$row['source_id']][$row['source_revision']][$row['tab_number']] = true;
        return $paid;
    }

    private function unknown(string $reason): array { return ['decision'=>'unknown','sourceRevision'=>'missing','incidentId'=>null,'observedAt'=>null,'generation'=>0,'reasonCode'=>$reason]; }
}
