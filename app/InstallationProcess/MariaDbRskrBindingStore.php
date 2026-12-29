<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** @internal Запись только через RskrBindingApplication. */
final class MariaDbRskrBindingStore
{
    public function __construct(private \mysqli $db, private string $p, private int $actor)
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($p);
    }

    private function rows(string $sql, array $params): array
    {
        $q = $this->db->prepare($sql);
        $q->execute($params);
        return $q->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    private function head(string $scope, int $id): ?array
    {
        return $this->rows("SELECT * FROM `{$this->p}fm2_rskr_binding_events`
            WHERE scope_hash=? AND object_id=? ORDER BY revision DESC LIMIT 1", [$scope,$id])[0] ?? null;
    }

    private function candidates(array $proof): array
    {
        $reg = MariaDbEffectiveObjectDetails::sqlValue('regnumber','m.regnumber');
        $rows = $this->rows("SELECT m.id FROM `{$this->p}fm2_address_import_objects` a
            JOIN `{$this->p}fm_maintable` m ON m.id=a.object_id
            LEFT JOIN `{$this->p}fm2_object_detail_edits` e ON e.object_id=m.id
            WHERE a.registration_number=? AND BINARY a.registration_number=BINARY ?
            AND BINARY a.unom=BINARY ? AND BINARY TRIM($reg)=BINARY ?",
            [$proof['reg'],$proof['reg'],$proof['unom'],$proof['reg']]);
        return array_map('intval',array_column($rows,'id'));
    }

    private function occupied(string $scope, string $key, int $id): bool
    {
        $table = "`{$this->p}fm2_rskr_binding_events`";
        return (bool)$this->rows("SELECT 1 FROM $table e WHERE e.scope_hash=? AND e.object_hash=?
            AND e.object_id<>? AND e.decision IN ('auto','manual') AND NOT EXISTS
            (SELECT 1 FROM $table n WHERE n.scope_hash=e.scope_hash AND n.object_id=e.object_id
             AND n.revision>e.revision) LIMIT 1", [$scope,$key,$id]);
    }

    public function resolve(string $scope, int $id): ?array
    {
        $event = $this->head($scope,$id);
        if (!$event || !in_array($event['decision'], ['auto','manual'], true)) return null;
        $proof = json_decode($event['evidence'],true,8,JSON_THROW_ON_ERROR);
        $key = RskrKey::object($scope,$proof['reg'],$proof['unom']);
        if ($key !== $event['object_hash'] || $this->occupied($scope,$key,$id)) return null;
        $ids = $this->candidates($proof);
        if (!in_array($id,$ids,true) || ($event['decision'] === 'auto' && count($ids) !== 1)) return null;
        return ['reg'=>$proof['reg'],'unom'=>$proof['unom'],'revision'=>(int)$event['revision']];
    }

    public function decide(string $scope, int $id, string $key, int $expected, string $action, array $proof, bool $approved): array
    {
        if ((int)$this->db->query('SELECT @@in_transaction')->fetch_column() !== 0) return ['status'=>'busy'];
        // Сериализуем и разные объекты, претендующие на один внешний ключ.
        $lock = 'rskr:'.substr($scope,0,56);
        if ((int)$this->rows('SELECT GET_LOCK(?,5) acquired',[$lock])[0]['acquired'] !== 1) return ['status'=>'busy'];
        try {
            $this->db->begin_transaction();
            $result = $this->apply($scope,$id,$key,$expected,$action,$proof,$approved);
            $this->db->commit();
            return $result;
        } catch (\Throwable $error) {
            $this->db->rollback();
            throw $error;
        } finally {
            $this->rows('SELECT RELEASE_LOCK(?)',[$lock]);
        }
    }

    private function apply(string $scope, int $id, string $key, int $expected, string $action, array $proof, bool $approved): array
    {
        if ($this->actor <= 0 || !$this->rows("SELECT 1 FROM `{$this->p}fm2_pilot_users`
            WHERE user_id=? AND status=1 AND activation_state='active' LOCK IN SHARE MODE",[$this->actor])) {
            return ['status'=>'forbidden'];
        }
        $head = $this->head($scope,$id);
        $revision = (int)($head['revision'] ?? 0);
        $old = $head ? json_decode($head['evidence'],true,8,JSON_THROW_ON_ERROR) : null;
        if ($head && $old['document'] === $proof['document']) {
            if ($head['decision'] === 'pending') {
                return ['status'=>'pending','revision'=>$revision,'reason'=>$old['reason']];
            }
            return ['status'=>'replayed','revision'=>$revision];
        }
        if ($revision !== $expected) return ['status'=>'stale','revision'=>$revision];
        if ($action === 'revoke') {
            if (!$head || $head['object_hash'] !== $key || $head['decision'] === 'revoked') return ['status'=>'conflict'];
            $decision = 'revoked';
            $batch = $head['batch_id'];
        } else {
            if ($action === 'match' && $head && $head['decision'] !== 'pending') {
                return ['status'=>'protected','revision'=>$revision];
            }
            $ids = $this->candidates($proof);
            if (!in_array($id,$ids,true)) return ['status'=>'key_mismatch'];
            if ($this->occupied($scope,$key,$id)) return ['status'=>'already_bound'];
            $source = $this->rows("SELECT b.id,b.snapshot_at,b.received_at,b.source_hash,b.metadata,
                    o.status,o.work_kind,o.plan_line,o.evidence,
                    COUNT(*) OVER (PARTITION BY o.batch_id,o.work_kind) matches_count
                FROM `{$this->p}fm2_rskr_observations` o
                JOIN `{$this->p}fm2_rskr_batches` b ON b.id=o.batch_id
                WHERE b.scope_hash=? AND o.object_hash=?
                  AND BINARY JSON_VALUE(b.metadata,'$.format') IN ('rskr-plan-08-05-tmc/v2','rskr-plan-08-05-tmc/v3')
                ORDER BY b.snapshot_at DESC,b.id DESC, (o.status='exact') DESC LIMIT 1",[$scope,$key]);
            if (!$source) return ['status'=>'not_found'];
            $batch = $source[0]['id'];
            $exact = $source[0]['status'] === 'exact' && (int)$source[0]['matches_count'] === 1
                && RskrHistoryInput::confirmed($source[0], $scope, $proof['reg'], $proof['unom']) !== null;
            if ($action === 'confirm' && !$exact) return ['status'=>'source_conflict'];
            $decision = $action === 'confirm' ? 'manual' : ($approved && count($ids) === 1 && $exact ? 'auto' : 'pending');
            if ($decision === 'pending') {
                $proof['reason'] = !$exact ? 'source_conflict' : (count($ids) !== 1 ? 'ambiguous' : 'scope_unverified');
            }
        }
        $q = $this->db->prepare("INSERT INTO `{$this->p}fm2_rskr_binding_events`
            (scope_hash,object_id,object_hash,revision,decision,actor_id,batch_id,occurred_at,evidence)
            VALUES(?,?,?,?,?,?,?,?,?)");
        $q->execute([$scope,$id,$key,$revision+1,$decision,$this->actor,$batch,gmdate('Y-m-d\TH:i:s\Z'),
            json_encode($proof,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        $result = ['status'=>$decision,'revision'=>$revision+1];
        if ($decision === 'pending') $result['reason'] = $proof['reason'];
        return $result;
    }
}
