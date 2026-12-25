<?php
declare(strict_types=1);

namespace FMonitor2\Otiz;

/** @internal Replays validated admission evidence without reading or writing storage. */
final class OtizAdmissionKernel
{
    /**
     * Operations are non-empty and ordered by accepted revision, then id.
     * Installer rows are grouped by client operation id; paid work is for this object only.
     */
    public static function evaluate(
        int $objectId,
        array $proof,
        array $operations,
        array $installers,
        array $paid
    ): array {
        ['revision' => $revision, 'template' => $template, 'defined' => $defined, 'validated' => $validated] = $proof;
        $active = [];
        $anomalies = [];
        $observed = $validated[array_key_last($validated)]['at'];
        $previousRevision = 0;
        $receipts = [];
        foreach ($operations as $operation) {
            $opId = (string)$operation['client_operation_id'];
            $timestamp = (string)$operation['server_received_at'];
            $receipt = $receipts[$timestamp] ??= self::instant($timestamp);
            $observed = max($observed, $receipt);

            $acceptedRevision = (int)$operation['accepted_revision'];
            $sequenceProblem = $acceptedRevision < 1 || $acceptedRevision <= $previousRevision || $acceptedRevision > (int)$revision['revision_no']
                ? 'OPERATION_REVISION_UNPROVEN' : null;
            $previousRevision = $acceptedRevision;
            $completion = $operation['operation_type'] === 'item_completed'
                ? $opId : ($active[$operation['item_id']]['completion'] ?? null);
            $problem = $sequenceProblem ?? self::operationProblem(
                $operation, $installers[$opId] ?? [], $validated, $template, $defined, $paid, $completion, $objectId, $receipt
            );
            if ($problem !== null) {
                $anomalies[] = ['id' => $opId, 'revision' => (int)$operation['accepted_revision'], 'problem' => $problem];
            }

            $type = (string)$operation['operation_type'];
            $item = (int)$operation['item_id'];
            if ($type === 'item_completed') {
                $active[$item] = [
                    'completion' => $opId,
                    'attribution' => $opId,
                    'structural' => self::structural($problem),
                    'problem' => $problem
                ];
            } elseif ($type === 'item_installers_changed' && isset($active[$item])) {
                $active[$item]['attribution'] = $opId;
                $active[$item]['problem'] = $active[$item]['structural'] ?? $problem;
            } elseif ($type === 'completion_retracted') {
                $payload = self::payload($operation);
                $original = (string)($payload['originalClientOperationId'] ?? '');
                if (isset($active[$item]) && $active[$item]['completion'] === $original) {
                    unset($active[$item]);
                }
            }
        }

        $decision = 'allow';
        $reason = null;
        foreach ($active as $state) {
            if ($state['problem'] === null) continue;
            if (str_starts_with($state['problem'], 'OUTSIDE_ROSTER')) {
                $decision = 'blocked';
                $reason = 'COMPOSITION_MISMATCH';
                break;
            }
            $decision = 'unknown';
            $reason = 'NATIVE_ATTRIBUTION_UNPROVEN';
        }

        // The serialized field order and the full anomaly history are part of sourceRevision.
        $latest = $validated[array_key_last($validated)]['row'];
        $authority = [
            'applicationId' => (int)$latest['application_id'],
            'applicationSequence' => (int)$latest['application_sequence'],
            'originalRevisionId' => (string)$latest['original_revision_id'],
            'compositionIdentity' => (string)$latest['composition_identity'],
            'compositionSha256' => (string)$latest['composition_sha256'],
            'templateId' => (int)$template['template_snapshot_id'],
            'templateVersion' => (string)$template['template_snapshot_version'],
            'templateSha256' => (string)$template['template_content_sha256'],
            'anomalies' => $anomalies
        ];
        return [
            'decision' => $decision,
            'sourceRevision' => hash('sha256', json_encode($authority, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
            'incidentId' => null,
            'observedAt' => $observed,
            'generation' => 0,
            'reasonCode' => $reason
        ];
    }

    private static function operationProblem(
        array $operation,
        array $rows,
        array $applications,
        array $template,
        array $defined,
        array $paid,
        ?string $completion,
        int $objectId,
        string $receipt
    ): ?string {
        if ((int)$operation['template_snapshot_id'] !== (int)$template['template_snapshot_id'] ||
            (string)$operation['template_snapshot_version'] !== (string)$template['template_snapshot_version'] ||
            !hash_equals((string)$operation['template_content_sha256'], (string)$template['template_content_sha256'])) {
            return 'TEMPLATE_MISMATCH';
        }
        $type = (string)$operation['operation_type'];
        if (!in_array($type, ['item_completed', 'item_installers_changed'], true)) return null;
        if (!isset($defined[(int)$operation['item_id']])) return 'CHECKLIST_ITEM_UNPROVEN';

        $historical = ($rows[0]['assignment_source'] ?? '') === 'payroll_historical_reconstruction';
        $expectedSource = $historical ? 'payroll_historical_reconstruction' : ($type === 'item_completed' ? 'completion' : 'correction');
        if (!$rows) return 'ATTRIBUTION_MISSING';
        $tabs = [];
        foreach ($rows as $row) {
            if ($row['assignment_source'] !== $expectedSource) return 'ATTRIBUTION_SOURCE_UNPROVEN';
            $tabs[] = (string)(int)$row['installer_tab_id'];
        }
        if (count($tabs) > 1) {
            sort($tabs, SORT_STRING);
            if (count($tabs) !== count(array_unique($tabs))) return 'ATTRIBUTION_MISSING';
        }

        $payload = self::payload($operation);
        $declared = $payload['installerTabIds'] ?? null;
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
                ($proof['rightKey'] ?? null) !== "$objectId|checklist|$source|progress") {
                return 'ATTRIBUTION_SOURCE_UNPROVEN';
            }
            usort($rows, static fn($a, $b) => strcmp((string)$a['installer_tab_id'], (string)$b['installer_tab_id']));
            $hash = ChecklistWorkRevision::hash($case, $item, $defined[$item], $completion, $operation['client_operation_id'], $rows);
            if (($proof['sourceRevisionAfter'] ?? null) !== $hash) return 'ATTRIBUTION_SOURCE_UNPROVEN';
            foreach ($tabs as $tab) {
                if (!isset($paid[$source][$hash][$tab])) return 'ATTRIBUTION_SOURCE_UNPROVEN';
            }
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

    private static function payload(array $operation): array
    {
        try {
            $v = json_decode((string)$operation['payload_json'], true, 512, JSON_THROW_ON_ERROR);
            return is_array($v) ? $v : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private static function structural(?string $problem): ?string
    {
        return $problem !== null && (
            str_starts_with($problem, 'TEMPLATE_') ||
            str_starts_with($problem, 'CHECKLIST_ITEM_') ||
            str_starts_with($problem, 'OPERATION_')
        ) ? $problem : null;
    }

    public static function instant(string $value): string
    {
        return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s.u\Z');
    }
}
