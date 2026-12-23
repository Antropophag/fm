<?php

declare(strict_types=1);
namespace FMonitor2\Otiz;

trait MariaDbNativePremiumInputsProgress
{
    private function progress(int $case, string $date, array &$issues): array
    {
        $ts = $this->rows->templates[$case]??[];
        $t = count($ts) === 1 ? $ts[0] : null;
        $defs = [];
        $ok =
            $t &&
            preg_match('/^[a-f0-9]{64}$/D', $t["content_sha256"]) &&
            hash_equals($t["content_sha256"], hash("sha256", $t["payload_json"]));
        if ($ok) {
            try {
                $payload = json_decode($t["payload_json"], true, 512, JSON_THROW_ON_ERROR);
                if (isset($payload["definitions"])) {
                    foreach ($payload["definitions"] as $d) {
                        $defs[(int) $d["id"]] = (int) $d["share"];
                    }
                } else {
                    foreach ($payload["sections"] ?? [] as $s) {
                        foreach ($s["items"] ?? [] as $i) {
                            $defs[(int) $i["id"]] = (int) $i["weight"];
                        }
                    }
                }
                $ok = $defs !== [];
            } catch (\Throwable) {
                $ok = false;
            }
        }
        if (!$ok) {
            $this->issue($issues, "DEFINITION_VERSION_UNPROVEN");
        }
        $ops = $this->rows->operations[$case]??[];
        $attrs = $this->rows->attributions[$case]??[];
        $by = [];
        $attributionIndex = [];
        foreach ($attrs as $a) {
            $by[$a["client_operation_id"]][] = (string) $a["installer_tab_id"];
            $attributionIndex[$a["client_operation_id"]][(string)$a["installer_tab_id"]] = $a;
        }
        $active = [];
        $attrib = [];
        $attribOperation = [];
        $declaredByOperation = [];
        foreach ($ops as $o) {
            if (
                !$t ||
                (int) $o["template_snapshot_id"] !== (int) $t["id"] ||
                !hash_equals((string) $t["content_sha256"], (string) $o["template_content_sha256"])
            ) {
                $this->issue($issues, "DEFINITION_VERSION_UNPROVEN");
                continue;
            }
            $payload = json_decode($o["payload_json"], true) ?: [];
            $original = (string) ($payload["originalClientOperationId"] ?? "");
            $declared = $payload['installerTabIds'] ?? null;
            if (is_array($declared) && array_is_list($declared)
                && count(array_filter($declared, static fn($tab): bool => is_int($tab) || is_string($tab))) === count($declared)) {
                $declaredByOperation[$o['client_operation_id']] = array_map('strval', $declared);
                usort($declaredByOperation[$o['client_operation_id']], 'strcmp');
            }
            if ($o["operation_type"] === "item_completed") {
                $item = (int) $o["item_id"];
                if (!isset($defs[$item])) {
                    $this->issue($issues, "CHECKLIST_ITEM_UNPROVEN");
                    continue;
                }
                $active[$item] = $o;
                $attrib[$o["client_operation_id"]] = $by[$o["client_operation_id"]] ?? [];
                $attribOperation[$o["client_operation_id"]] = $o["client_operation_id"];
            } elseif ($o["operation_type"] === "item_installers_changed" && isset($active[(int) $o["item_id"]])) {
                $attrib[$active[(int) $o["item_id"]]["client_operation_id"]] = $by[$o["client_operation_id"]] ?? [];
                $attribOperation[$active[(int) $o["item_id"]]["client_operation_id"]] = $o["client_operation_id"];
            } elseif ($o["operation_type"] === "completion_retracted") {
                foreach ($active as $i => $event) {
                    if ($event["client_operation_id"] === $original) {
                        unset($active[$i]);
                    }
                }
            }
        }
        ksort($active, SORT_NUMERIC);
        $bp = 0;
        $con = [];
        $works = [];
        foreach ($active as $event) {
            $tabs = $attrib[$event["client_operation_id"]] ?? [];
            usort($tabs, "strcmp");
            if (!$tabs) {
                $this->issue($issues, "CHECKLIST_ATTRIBUTION_ABSENT");
                continue;
            }
            $attributionOperationId = (string) ($attribOperation[$event['client_operation_id']] ?? $event['client_operation_id']);
            if (($declaredByOperation[$attributionOperationId] ?? null) !== $tabs) {
                $issues[] = [
                    'code'=>'CHECKLIST_ATTRIBUTION_MISMATCH',
                    'message'=>"Дело {$case}, пункт {$event['item_id']}: состав операции не совпадает с сохранённой атрибуцией",
                    'owner'=>'Администратор',
                ];
                continue;
            }
            $share = $defs[(int) $event["item_id"]] * 100;
            $bp += $share;
            $each = intdiv($share, count($tabs));
            $rem = $share % count($tabs);
            foreach ($tabs as $i => $tab) {
                $con[$tab] = ($con[$tab] ?? 0) + $each + ($i < $rem ? 1 : 0);
            }
            $attributionRows = [];
            foreach ($tabs as $tab) {
                if (isset($attributionIndex[$attributionOperationId][$tab])) $attributionRows[$tab] = $attributionIndex[$attributionOperationId][$tab];
            }
            $basis = [
                "caseId" => $case,
                "itemId" => (int) $event["item_id"],
                "shareBp" => $share,
                "activeOperationId" => (string) $event["client_operation_id"],
                "attributionOperationId" => $attributionOperationId,
                "attribution" => array_values(array_map(fn(string $tab): array => $this->dbScalars($attributionRows[$tab] ?? ["installer_tab_id" => $tab]), $tabs)),
            ];
            $works[] = [
                "sourceId" => "case-{$case}-item-".(int) $event["item_id"],
                "itemId" => (int) $event["item_id"],
                "shareBp" => $share,
                "recognitionDate" => substr((string) $event["device_time"], 0, 10),
                "sourceRevision" => hash("sha256", json_encode($basis, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),
                "installerTabIds" => $tabs,
                "attribution" => $basis["attribution"],
            ];
        }
        uksort($con, "strcmp");
        [$facts, $cs] = $this->allCompletion($case);
        if ($this->documentary($facts, $cs, "pto_act", $date)
            && $this->documentary($facts, $cs, "declaration", $date)) {
            $bp += 1500;
        }
        $canonical = [
            "reportDate" => $date,
            "template" => $t,
            "operations" => $ops,
            "attributions" => $attrs,
        ];
        $proof = [
            "source" => $this->source(
                "Подтверждённый прогресс на отчётную дату",
                "fm2_checklist_operations/case/$case",
                $canonical,
            ),
            "templateId" => $t ? (int) $t["id"] : null,
            "templateHash" => $t["content_sha256"] ?? null,
            "clientOperationIds" => array_values(array_column($active, "client_operation_id")),
            "contributions" => $con,
            "works" => $works,
        ];
        return [min(10000, $bp), $proof, $con];
    }
}
