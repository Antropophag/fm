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
    public function display(array $objectIds): array
    {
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
        $batch->loadHistory($pending);
        $historical = [];
        foreach ($pending as $id => $caseId) {
            if (isset($batch->historicalCases[$caseId])) $historical[] = $id;
        }
        $paid = $historical ? $this->paidWork($historical) : [];
        foreach ($pending as $id => $caseId) {
            try {
                $results[$id] = $this->evaluate($id, $results[$id], $batch, $paid[$id] ?? []);
            } catch (\Throwable) {
                $results[$id] = $this->unknown('NATIVE_EVIDENCE_UNPROVEN');
            }
        }
        return $results;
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
            $validated[] = ['at'=>$this->instant((string)$application['applied_at_utc']), 'row'=>$application, 'roster'=>$roster];
        }

        return compact('caseId', 'revision', 'template', 'defined', 'validated');
    }

    private function evaluate(int $objectId, array $proof, ?MariaDbOtizDisplayEvidence $batch = null, array $paid = []): array
    {
        ['caseId'=>$caseId, 'revision'=>$revision, 'template'=>$template, 'defined'=>$defined, 'validated'=>$validated] = $proof;
        $operations = $batch ? ($batch->operations[$caseId] ?? []) : $this->db->createCommand("SELECT * FROM `{$this->prefix}fm2_checklist_operations` WHERE installation_case_id=:c AND NOT (actor_user_id=0 AND device_installation_id=:importDevice) AND operation_type IN('item_completed','item_installers_changed','completion_retracted') ORDER BY accepted_revision,id FOR UPDATE", [':c'=>$caseId, ':importDevice'=>\FMonitor2\InspectionEvidence\MariaDbLegacyChecklistSync::DEVICE_ID])->queryAll();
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
        $active=[];$anomalies=[];$observed=$validated[array_key_last($validated)]['at'];
        $previousRevision=0;
        $receipts=[];
        foreach ($operations as $operation) {
            $opId=(string)$operation['client_operation_id'];
            $timestamp=(string)$operation['server_received_at'];
            $receipt=$receipts[$timestamp]??=$this->instant($timestamp);
            $observed=max($observed,$receipt);
            $acceptedRevision=(int)$operation['accepted_revision'];$sequenceProblem=$acceptedRevision<1||$acceptedRevision<=$previousRevision||$acceptedRevision>(int)$revision['revision_no']?'OPERATION_REVISION_UNPROVEN':null;$previousRevision=$acceptedRevision;
            $completion = $operation['operation_type'] === 'item_completed' ? $opId : ($active[$operation['item_id']]['completion'] ?? null);
            $problem=$sequenceProblem??$this->operationProblem($operation,$installers[$opId]??[],$validated,$template,$defined,$paid,$completion,$objectId,$receipt);
            if($problem!==null)$anomalies[]=['id'=>$opId,'revision'=>(int)$operation['accepted_revision'],'problem'=>$problem];
            $type=(string)$operation['operation_type'];$item=(int)$operation['item_id'];
            if($type==='item_completed')$active[$item]=['completion'=>$opId,'attribution'=>$opId,'structural'=>$this->structural($problem),'problem'=>$problem];
            elseif($type==='item_installers_changed'&&isset($active[$item])){$active[$item]['attribution']=$opId;$active[$item]['problem']=$active[$item]['structural']??$problem;}
            elseif($type==='completion_retracted'){$payload=$this->payload($operation);$original=(string)($payload['originalClientOperationId']??'');if(isset($active[$item])&&$active[$item]['completion']===$original)unset($active[$item]);}
        }
        $decision='allow';$reason=null;
        foreach($active as$state){if($state['problem']===null)continue;if(str_starts_with($state['problem'],'OUTSIDE_ROSTER')){$decision='blocked';$reason='COMPOSITION_MISMATCH';break;}$decision='unknown';$reason='NATIVE_ATTRIBUTION_UNPROVEN';}
        $latest=$validated[array_key_last($validated)]['row'];
        $authority=['applicationId'=>(int)$latest['application_id'],'applicationSequence'=>(int)$latest['application_sequence'],'originalRevisionId'=>(string)$latest['original_revision_id'],'compositionIdentity'=>(string)$latest['composition_identity'],'compositionSha256'=>(string)$latest['composition_sha256'],'templateId'=>(int)$template['template_snapshot_id'],'templateVersion'=>(string)$template['template_snapshot_version'],'templateSha256'=>(string)$template['template_content_sha256'],'anomalies'=>$anomalies];
        return ['decision'=>$decision,'sourceRevision'=>hash('sha256',json_encode($authority,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),'incidentId'=>null,'observedAt'=>$observed,'generation'=>0,'reasonCode'=>$reason];
    }

    private function originalValid(array $application, ?MariaDbOtizDisplayEvidence $batch): bool
    {
        $row=$batch ? ($batch->originals[$application['application_id']] ?? false) : $this->db->createCommand("SELECT r.root_original_id,r.composition_identity,r.composition_sha256,v.revision_number FROM `{$this->prefix}fm2_assignment_order_original_roots` r JOIN `{$this->prefix}fm2_assignment_order_original_revisions` v ON v.root_original_id=r.root_original_id AND v.revision_id=:revision WHERE r.installation_case_id=:c AND r.assignment_order_id=:o FOR UPDATE",[':revision'=>$application['original_revision_id'],':c'=>$application['installation_case_id'],':o'=>$application['assignment_order_id']])->queryOne();
        return $row!==false&&(string)$row['composition_identity']===(string)$application['composition_identity']&&hash_equals((string)$row['composition_sha256'],(string)$application['composition_sha256'])&&(int)$row['revision_number']===(int)$application['original_revision_number'];
    }

    /** Only closed rights with a matching frontier and actual, unreversed payments. */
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

    private function operationProblem(array $operation,array $rows,array $applications,array $template,array $defined,array $paid,?string $completion,int $objectId,string $receipt): ?string
    {
        if((int)$operation['template_snapshot_id']!==(int)$template['template_snapshot_id']||(string)$operation['template_snapshot_version']!==(string)$template['template_snapshot_version']||!hash_equals((string)$operation['template_content_sha256'],(string)$template['template_content_sha256']))return'TEMPLATE_MISMATCH';
        $type=(string)$operation['operation_type'];if(!in_array($type,['item_completed','item_installers_changed'],true))return null;
        if(!isset($defined[(int)$operation['item_id']]))return'CHECKLIST_ITEM_UNPROVEN';
        $historical = ($rows[0]['assignment_source'] ?? '') === 'payroll_historical_reconstruction';
        $expectedSource = $historical ? 'payroll_historical_reconstruction' : ($type === 'item_completed' ? 'completion' : 'correction');
        if (!$rows) return 'ATTRIBUTION_MISSING';
        $tabs=[];
        foreach ($rows as $row) {
            if ($row['assignment_source'] !== $expectedSource) return 'ATTRIBUTION_SOURCE_UNPROVEN';
            $tabs[] = (string)(int)$row['installer_tab_id'];
        }
        if (count($tabs) > 1) {
            sort($tabs, SORT_STRING);
            if (count($tabs) !== count(array_unique($tabs))) return 'ATTRIBUTION_MISSING';
        }
        $payload=$this->payload($operation);$declared=$payload['installerTabIds']??null;
        if (!is_array($declared)) return 'ATTRIBUTION_PAYLOAD_UNPROVEN';
        $declaredTabs = [];
        foreach ($declared as $tab) $declaredTabs[] = (string)(int)$tab;
        if (count($declaredTabs) > 1) sort($declaredTabs, SORT_STRING);
        if ($declaredTabs !== $tabs) return 'ATTRIBUTION_PAYLOAD_MISMATCH';
        if ($historical) {
            $case = (int)$operation['installation_case_id'];
            $item = (int)$operation['item_id'];
            $source = "case-$case-item-$item";
            $proof = $payload['payrollAttributionCorrection'] ?? [];
            if ($completion === null || $defined[$item] <= 0 ||
                ($proof['classification'] ?? null) !== 'OWNER_AUTHORIZED_PAYROLL_ATTRIBUTION_RECONSTRUCTION' ||
                ($proof['rightKey'] ?? null) !== "$objectId|checklist|$source|progress") return 'ATTRIBUTION_SOURCE_UNPROVEN';
            usort($rows, static fn($a,$b) => strcmp((string)$a['installer_tab_id'], (string)$b['installer_tab_id']));
            $hash = ChecklistWorkRevision::hash($case, $item, $defined[$item], $completion, $operation['client_operation_id'], $rows);
            if (($proof['sourceRevisionAfter'] ?? null) !== $hash) return 'ATTRIBUTION_SOURCE_UNPROVEN';
            foreach ($tabs as $tab) if (!isset($paid[$source][$hash][$tab])) return 'ATTRIBUTION_SOURCE_UNPROVEN';
            return null;
        }
        // Last eligible application by sequence, not by timestamp.
        for ($i = count($applications) - 1; $i >= 0; --$i) {
            if ($applications[$i]['at'] > $receipt) continue;
            foreach ($tabs as $tab) {
                if (!in_array($tab, $applications[$i]['roster'], true)) return 'OUTSIDE_ROSTER:'.$tab;
            }
            return null;
        }
        return 'APPLICATION_AT_RECEIPT_UNPROVEN';
    }

    private function payload(array $operation): array { try{$v=json_decode((string)$operation['payload_json'],true,512,JSON_THROW_ON_ERROR);return is_array($v)?$v:[];}catch(\Throwable){return[];} }
    private function structural(?string $problem): ?string { return $problem!==null&&(str_starts_with($problem,'TEMPLATE_')||str_starts_with($problem,'CHECKLIST_ITEM_')||str_starts_with($problem,'OPERATION_'))?$problem:null; }
    private function instant(string $value): string { return (new \DateTimeImmutable($value,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'); }
    private function unknown(string $reason): array { return ['decision'=>'unknown','sourceRevision'=>'missing','incidentId'=>null,'observedAt'=>null,'generation'=>0,'reasonCode'=>$reason]; }
}
