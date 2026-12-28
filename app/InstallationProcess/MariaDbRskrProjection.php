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
    public function read(array $allowedIds, bool $diagnostics): array
    {
        $empty = ['design'=>null, 'replacement'=>null, 'reason'=>$diagnostics ? 'unbound' : null];
        $result = [];
        foreach ($allowedIds as $id) {
            if (is_int($id) && $id > 0) $result[$id] = $empty;
        }
        if (!$result || trim($this->contract) === '' || !preg_match('/^20[0-9]{2}$/D', $this->year)) return $result;

        $scope = RskrKey::scope($this->contract, $this->year);
        $sql = $this->sql(implode(',', array_keys($result)));
        $reader = $this->db->createCommand($sql, [':scope'=>$scope])->query();
        try {
            foreach ($reader as $row) {
                $id = (int)$row['object_id'];
                $reason = self::bindingFailure($row, $scope);
                if ($reason === null) {
                    $fact = $this->observation($row);
                    if ($fact !== null) $result[$id][$row['work_kind']] = $fact;
                    if ($result[$id]['design'] === null && $result[$id]['replacement'] === null) $reason = 'no_facts';
                }
                $result[$id]['reason'] = $diagnostics ? $reason : null;
            }
        } finally {
            $reader->close();
        }
        return $result;
    }

    // Один срез БД: при проверке конкурирующих владельцев и кандидатов список допуска не применяется.
    private function sql(string $ids): string
    {
        $p = $this->prefix;
        $reg = MariaDbEffectiveObjectDetails::sqlValue('regnumber', 'm.regnumber');
        $otherReg = MariaDbEffectiveObjectDetails::sqlValue('regnumber', 'm2.regnumber', 'e2');
        return "WITH heads AS (
            SELECT h.* FROM `{$p}fm2_rskr_binding_events` h
            WHERE h.scope_hash=:scope AND NOT EXISTS (
                SELECT 1 FROM `{$p}fm2_rskr_binding_events` n
                WHERE n.scope_hash=h.scope_hash AND n.object_id=h.object_id AND n.revision>h.revision
            )
        ), ranked AS (
            SELECT h.object_id, o.work_kind, o.batch_id, MIN(o.plan_line) plan_line, COUNT(*) matches_count,
                ROW_NUMBER() OVER (PARTITION BY h.object_id,o.work_kind ORDER BY b.snapshot_at DESC,o.batch_id DESC) pos
            FROM heads h
            JOIN `{$p}fm2_rskr_observations` o ON o.object_hash=h.object_hash
            JOIN `{$p}fm2_rskr_batches` b ON b.id=o.batch_id AND b.scope_hash=h.scope_hash
            WHERE h.object_id IN ($ids) AND h.decision IN ('auto','manual')
                AND BINARY o.status='exact' AND BINARY o.work_kind IN ('design','replacement')
                AND BINARY JSON_UNQUOTE(JSON_EXTRACT(b.metadata,'$.format'))='rskr-plan-08-05-tmc/v2'
            GROUP BY h.object_id,o.work_kind,b.snapshot_at,o.batch_id
        )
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
            r.work_kind,r.plan_line,b.snapshot_at,b.received_at,b.metadata,o.evidence
        FROM heads h
        LEFT JOIN `{$p}fm2_address_import_objects` a ON a.object_id=h.object_id
        LEFT JOIN `{$this->legacyPrefix}fm_maintable` m ON m.id=h.object_id
        LEFT JOIN `{$p}fm2_object_detail_edits` e ON e.object_id=m.id
        LEFT JOIN ranked r ON r.object_id=h.object_id AND r.pos=1 AND r.matches_count=1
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

    private function observation(array $row): ?array
    {
        if ($row['work_kind'] === null) return null;
        $meta = json_decode($row['metadata'], true, 16);
        $observation = json_decode($row['evidence'], true, 16);
        if (($meta['contract'] ?? null) !== $this->contract || ($meta['year'] ?? null) !== $this->year
            || ($meta['snapshot'] ?? null) !== $row['snapshot_at'] || $row['snapshot_at'] > $row['received_at']
            || !self::utc($row['snapshot_at']) || !self::utc($row['received_at'])
            || ($observation['reg'] ?? null) !== $row['registration_number'] || ($observation['unom'] ?? null) !== $row['unom']
            || ($observation['kind'] ?? null) !== $row['work_kind'] || ($observation['status'] ?? null) !== 'exact'
            || ($observation['line'] ?? null) !== (int)$row['plan_line']) return null;

        $facts = $observation['facts'] ?? null;
        try {
            RskrDesignFacts::validate($row['work_kind'], $facts);
        } catch (\InvalidArgumentException|\ValueError) {
            return null;
        }
        unset($facts['lines']);
        return ['facts'=>$facts, 'snapshot'=>$row['snapshot_at'], 'received'=>$row['received_at']];
    }

    private static function utc(string $stamp): bool
    {
        return preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D', $stamp) === 1
            && gmdate('Y-m-d\TH:i:s\Z', (int)strtotime($stamp)) === $stamp;
    }
}
