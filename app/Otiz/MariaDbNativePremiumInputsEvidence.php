<?php

declare(strict_types=1);
namespace FMonitor2\Otiz;

use FMonitor2\InstallationProcess\YiiObjectCardApplicationIntegrity;

trait MariaDbNativePremiumInputsEvidence
{
    private function composition(int $case, int $object, string $reportDate, array &$issues): array
    {
        $applications = $this->rows->applications[$case] ?? [];
        if ($applications === []) {
            $this->issue($issues, "CREW_EVIDENCE_ABSENT");
            return [null, []];
        }
        $current = null;
        $assignments = [];
        // Descending application sequence: retain the latest proven order per installer,
        // including former contributors absent from the current roster.
        foreach ($applications as $r) {
            $start = $this->rows->assignmentStarts[$r['original_revision_id']][0] ?? null;
            if ($start !== null && (
                (int) $start['installation_case_id'] !== $case ||
                (int) $start['object_id'] !== $object ||
                (int) $start['assignment_order_id'] !== (int) $r['assignment_order_id'] ||
                $start['pdf_sha256'] !== $start['original_pdf_sha256'] ||
                (int) $start['byte_size'] !== (int) $start['original_byte_size'] ||
                $start['document_date'] !== $start['original_document_date']
            )) {
                if ($current !== null) break;
                $this->issue($issues, 'COMPOSITION_EVIDENCE_INVALID');
                return [null, []];
            }
            // Signed appendix start is effective time; the technical document date
            // on this upload path can be the later submission date.
            $effectiveDate = $start['appendix_start_date'] ?? $r['document_date'];
            try {
                if (!$this->date($effectiveDate)) throw new \RuntimeException();
                if ($effectiveDate > $reportDate) continue;
                $s = json_decode((string) $r['selected_snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
                if ((int) $r['object_id'] !== $object || !is_array($s) ||
                    array_keys($s) !== ['selectedInstallers', 'selectedEngineer']) {
                    throw new \RuntimeException();
                }
                YiiObjectCardApplicationIntegrity::validateComposition($r, $s);
            } catch (\Throwable) {
                // Older optional display evidence must not change premium admission.
                if ($current !== null) break;
                $this->issue($issues, 'COMPOSITION_EVIDENCE_INVALID');
                return [null, []];
            }
            // Do not change the stored composition proof or its source hash.
            $number = $start['external_document_number'] ?? $r['restored_number'] ?? null;
            unset($r['restored_number']);
            $current ??= [$r, $start, $effectiveDate];
            $assignment = [
                'applicationId' => (int) $r['application_id'],
                'number' => $number,
                'date' => $r['document_date'],
                'form' => count($s['selectedInstallers']) === 1 ? 'individual' : 'brigade',
            ];
            foreach ($s['selectedInstallers'] as $installer) {
                $assignments[(int) $installer['tabId']] ??= $assignment;
            }
        }
        if ($current === null) return [null, []];
        [$r, $start, $effectiveDate] = $current;
        return [
            [
                "applicationId" => (int) $r["application_id"],
                "sequence" => (int) $r["application_sequence"],
                "effectiveDate" => $effectiveDate,
                "effectiveDateSource" => $start === null ? null : $this->source(
                    'Дата начала из подписанного приложения',
                    'fm2_assignment_order_original_starts/'.$start['request_id'],
                    $start,
                ),
                "source" => $this->source(
                    "Применённый состав распоряжения",
                    "fm2_assignment_order_applications/" . $r["application_id"],
                    $r,
                ),
            ],
            $assignments,
        ];
    }
    private function completion(int $case, array &$issues): array
    {
        $roots = array_map(fn($r) => $this->dbScalars($r), array_values(array_filter($this->rows->completion[$case]??[], static fn(array$r):bool=>$r['fact_type']==='pto_act')));
        $root = count($roots) === 1 ? $roots[0] : null;
        $cs = [];
        $ok = count($roots) <= 1;
        if ($root) {
            $cs = array_map(fn($r) => $this->dbScalars($r), array_values(array_filter($this->rows->corrections[$case]??[], static fn(array$r):bool=>(int)$r['root_fact_id']===(int)$root['id'])));
            $ok = $this->date($root["fact_date"]) && $this->instant($root["recorded_at"]);
            $prev = null;
            foreach ($cs as $i => $r) {
                $ok =
                    $ok &&
                    $this->date($r["fact_date"]) &&
                    $this->instant($r["recorded_at"]) &&
                    (int) $r["version_no"] === $i + 1 &&
                    ($r["previous_correction_id"] === null ? null : (int) $r["previous_correction_id"]) ===
                        ($prev === null ? null : (int) $prev["id"]) &&
                    ($r["previous_version_no"] === null ? null : (int) $r["previous_version_no"]) ===
                        ($prev === null ? null : (int) $prev["version_no"]);
                $prev = $r;
            }
        }
        if (!$ok) {
            $this->issue($issues, "COMPLETION_EVIDENCE_INVALID");
        }
        $leaf = $cs ? $cs[array_key_last($cs)] : $root;
        $e = [
            "root" => $root,
            "corrections" => $cs,
            "source" => $this->source("История акта ПТО", "fm2_pilot_completion_facts/case/$case/pto_act", [
                "root" => $root,
                "corrections" => $cs,
            ]),
        ];
        return [
            "evidence" => $e,
            "date" => $ok && $leaf ? $leaf["fact_date"] : null,
            "recorded" => $ok && $leaf ? $leaf["recorded_at"] : null,
        ];
    }
    private function certificate(int $case, array &$issues): ?array
    {
        try {
            return $this->rows->certificate($case);
        } catch (\DomainException $e) {
            if ($e->getMessage() !== "CERTIFICATE_EVIDENCE_INVALID") {
                throw $e;
            }
            $this->issue($issues, "CERTIFICATE_EVIDENCE_INVALID");
            return null;
        }
    }

    private function reclamations(int $case, array &$issues): ?array
    {
        try {
            return $this->rows->reclamations($case);
        } catch (\DomainException $e) {
            $this->issue($issues, 'RECLAMATION_EVIDENCE_INVALID');
            return null;
        }
    }
}
