<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

use yii\db\Connection;

final readonly class MariaDbRskrProjection
{
    private string $legacyPrefix;

    public function __construct(
        private Connection $db,
        private string $prefix,
        private string $contract,
        private string $year,
        ?string $legacyPrefix = null,
    ) {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($prefix);
        $this->legacyPrefix = $legacyPrefix ?? $prefix;
        if (!preg_match('/^[A-Za-z0-9_]{0,28}$/D', $this->legacyPrefix)) throw new \InvalidArgumentException('Invalid legacy prefix.');
    }

    /**
     * @param list<int> $allowedIds Только объекты, уже разрешённые для просмотра в этой программе.
     * @return array<int,array{design:?array,replacement:?array,reason:?string}>
     */
    public function read(array $allowedIds, bool $diagnostics, bool $includeOperations = true): array
    {
        $empty = ['design'=>null, 'replacement'=>null, 'reason'=>$diagnostics ? 'unbound' : null];
        $result = [];
        foreach ($allowedIds as $id) {
            if (is_int($id) && $id > 0) $result[$id] = $empty;
        }
        if (!$result || trim($this->contract) === '' || !preg_match('/^20[0-9]{2}$/D', $this->year)) return $result;

        $scope = RskrKey::scope($this->contract, $this->year);
        $sql = $this->sql(implode(',', array_keys($result)), $includeOperations);
        $operations = [];
        $reader = $this->db->createCommand($sql, [':scope'=>$scope])->query();
        try {
            foreach ($reader as $row) {
                $id = (int)$row['object_id'];
                $reason = self::bindingFailure($row, $scope);
                if ($reason !== null) {
                    $result[$id]['reason'] = $diagnostics ? $reason : null;
                    continue;
                }
                $observation = $row['work_kind'] === null ? null : RskrHistoryInput::confirmed(
                    $row, $scope, $row['registration_number'], $row['unom']
                );
                if ($observation !== null && (int)$row['pos'] === 1) {
                    $facts = $observation['facts'];
                    unset($facts['lines'], $facts['operations']);
                    $result[$id][$row['work_kind']] = ['facts'=>$facts, 'snapshot'=>$row['snapshot_at'],
                        'received'=>$row['received_at']];
                }
                if ($includeOperations && isset($observation['facts']['operations'])) {
                    $values = $observation['facts']['operations'];
                    foreach (['operations','events','documents'] as $field) {
                        if ((int)$row[$field.'_rank'] !== 1) continue;
                        $value = $field === 'operations' ? $values : $values[$field];
                        if ($value !== null) $operations[$id][$field] = [$value, $row['snapshot_at']];
                    }
                }
                if ($result[$id]['design'] === null && $result[$id]['replacement'] === null) $reason = 'no_facts';
                $result[$id]['reason'] = $diagnostics ? $reason : null;
            }
        } finally {
            $reader->close();
        }
        foreach ($operations as $id=>$selected) {
            $replacement = $result[$id]['replacement'];
            if ($replacement === null || !isset($selected['operations'])) continue;
            [$values, $snapshot] = $selected['operations'];
            foreach (['events','documents'] as $field) {
                [$values[$field], $values[$field.'Snapshot']] = $selected[$field] ?? [null, null];
            }
            if ($snapshot !== $replacement['snapshot']) $values['snapshot'] = $snapshot;
            $result[$id]['replacement']['facts']['operations'] = $values;
        }
        return $result;
    }

    // Один срез БД: при проверке конкурирующих владельцев и кандидатов список допуска не применяется.
    private function sql(string $ids, bool $includeOperations): string
    {
        $p = $this->prefix;
        $reg = MariaDbEffectiveObjectDetails::sqlValue('regnumber', 'm.regnumber');
        $otherReg = MariaDbEffectiveObjectDetails::sqlValue('regnumber', 'm2.regnumber', 'e2');
        // Дополняем только ту же работу. Непустой список важнее пустого; отсутствие книги не датирует старые сведения.
        $history = $includeOperations ? ",
                JSON_VALUE(o.evidence,'$.workId') work_id,
                FIRST_VALUE(JSON_VALUE(o.evidence,'$.workId')) OVER chronology current_work,
                JSON_VALUE(b.metadata,'$.format')='rskr-plan-08-05-tmc/v3' v3,
                IF(JSON_VALUE(b.metadata,'$.sources.\"01\"') IS NOT NULL, JSON_LENGTH(o.evidence,'$.facts.operations.events'), NULL) events_count,
                IF(JSON_VALUE(b.metadata,'$.sources.\"КР\"') IS NOT NULL, JSON_LENGTH(o.evidence,'$.facts.operations.documents'), NULL) documents_count" : '';
        $selected = $includeOperations ? "SELECT ranked.*,
                ROW_NUMBER() OVER (PARTITION BY object_id,work_kind ORDER BY v3 DESC,pos) operations_rank,
                ROW_NUMBER() OVER (PARTITION BY object_id,work_kind ORDER BY events_count>0 DESC,pos) events_rank,
                ROW_NUMBER() OVER (PARTITION BY object_id,work_kind ORDER BY documents_count>0 DESC,pos) documents_rank
            FROM ranked WHERE pos=1 OR (work_kind='replacement' AND v3 AND BINARY work_id=BINARY current_work)"
            : 'SELECT * FROM ranked WHERE pos=1';
        $picks = $includeOperations ? 'AND (r.pos=1 OR r.operations_rank=1 OR r.events_rank=1 OR r.documents_rank=1)' : '';
        $ranks = $includeOperations ? ',r.operations_rank,r.events_rank,r.documents_rank' : '';
        return "WITH heads AS (
            SELECT h.* FROM `{$p}fm2_rskr_binding_events` h
            WHERE h.scope_hash=:scope AND NOT EXISTS (
                SELECT 1 FROM `{$p}fm2_rskr_binding_events` n
                WHERE n.scope_hash=h.scope_hash AND n.object_id=h.object_id AND n.revision>h.revision
            )
        ), ranked AS (
            SELECT h.object_id,o.work_kind,o.batch_id,o.plan_line,
                COUNT(*) OVER (PARTITION BY h.object_id,o.work_kind,o.batch_id) matches_count,
                ROW_NUMBER() OVER chronology pos $history
            FROM heads h
            JOIN `{$p}fm2_rskr_observations` o ON o.object_hash=h.object_hash
            JOIN `{$p}fm2_rskr_batches` b ON b.id=o.batch_id AND b.scope_hash=h.scope_hash
            WHERE h.object_id IN ($ids) AND h.decision IN ('auto','manual')
                AND BINARY o.status='exact' AND BINARY o.work_kind IN ('design','replacement')
                AND BINARY JSON_VALUE(b.metadata,'$.format') IN ('rskr-plan-08-05-tmc/v2','rskr-plan-08-05-tmc/v3')
            WINDOW chronology AS (PARTITION BY h.object_id,o.work_kind ORDER BY b.snapshot_at DESC,o.batch_id DESC)
        ), selected AS ($selected)
        SELECT h.object_id,h.object_hash,h.decision,h.evidence proof,
            a.registration_number,a.unom,TRIM($reg) effective_reg,
            h.decision IN ('auto','manual') AND EXISTS (SELECT 1 FROM heads owner WHERE owner.object_hash=h.object_hash
                AND owner.object_id<>h.object_id AND owner.decision IN ('auto','manual')) occupied,
            h.decision='auto' AND EXISTS (SELECT 1 FROM `{$p}fm2_address_import_objects` a2
                JOIN `{$this->legacyPrefix}fm_maintable` m2 ON m2.id=a2.object_id
                LEFT JOIN `{$p}fm2_object_detail_edits` e2 ON e2.object_id=m2.id
                WHERE a2.registration_number=a.registration_number AND a2.object_id<>h.object_id
                  AND BINARY a2.registration_number=BINARY a.registration_number AND BINARY a2.unom=BINARY a.unom
                  AND BINARY TRIM($otherReg)=BINARY a.registration_number) another_candidate,
            r.work_kind,r.plan_line,r.pos $ranks,b.snapshot_at,b.received_at,b.source_hash,b.metadata,o.evidence
        FROM heads h
        LEFT JOIN `{$p}fm2_address_import_objects` a ON a.object_id=h.object_id
        LEFT JOIN `{$this->legacyPrefix}fm_maintable` m ON m.id=h.object_id
        LEFT JOIN `{$p}fm2_object_detail_edits` e ON e.object_id=m.id
        LEFT JOIN selected r ON r.object_id=h.object_id AND r.matches_count=1 $picks
        LEFT JOIN `{$p}fm2_rskr_batches` b ON b.id=r.batch_id
        LEFT JOIN `{$p}fm2_rskr_observations` o ON o.batch_id=r.batch_id AND o.plan_line=r.plan_line AND o.work_kind=r.work_kind
        WHERE h.object_id IN ($ids)";
    }

    private static function bindingFailure(array $row, string $scope): ?string
    {
        if (in_array($row['decision'], ['pending','revoked'], true)) return $row['decision'];
        $proof = json_decode($row['proof'], true, 8);
        $reg = $proof['reg'] ?? null;
        $unom = $proof['unom'] ?? null;
        if (!in_array($row['decision'], ['auto','manual'], true) || !is_string($reg) || trim($reg) === ''
            || !is_string($unom) || !preg_match('/^[1-9][0-9]{0,63}$/D', $unom)
            || $reg !== $row['registration_number'] || $reg !== $row['effective_reg'] || $unom !== $row['unom']
            || RskrKey::object($scope, $reg, $unom) !== $row['object_hash']) return 'stale';
        if ($row['occupied'] || ($row['decision'] === 'auto' && $row['another_candidate'])) return 'ambiguous';
        return null;
    }
}
