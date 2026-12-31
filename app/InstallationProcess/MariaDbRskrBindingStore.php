<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** @internal Запись только через RskrBindingApplication. */
final class MariaDbRskrBindingStore
{
    private string $legacyPrefix;

    public function __construct(private \mysqli $db, private string $p, private int $actor, ?string $legacyPrefix = null)
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($p);
        $this->legacyPrefix = $legacyPrefix ?? $p;
        if (!preg_match('/^[A-Za-z0-9_]{0,28}$/D', $this->legacyPrefix)) throw new \InvalidArgumentException('Invalid legacy prefix.');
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

    // Общая проверка для записи и выдачи. До чтения снимков ограничиваем решение текущим номером.
    public static function candidatesSql(string $p, string $legacyPrefix): string
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($p);
        if (!preg_match('/^[A-Za-z0-9_]{0,28}$/D', $legacyPrefix)) throw new \InvalidArgumentException('Invalid legacy prefix.');
        $reg = MariaDbEffectiveObjectDetails::sqlValue('regnumber','m.regnumber');
        $unom = "IF(a.object_id IS NULL,JSON_VALUE(d.payload_json,'$.fields.unom.raw'),a.unom)";
        // Старые карточки содержат один УНОМ и договор из правки. Отсутствие поля не равно конфликту.
        $checks = [];
        foreach ([
            '$.contract.number'=>['STRING','program.contract_number'],
            '$.fields.year.raw'=>['INTEGER','program.program_year'],
            '$.fields.regnumber.raw'=>['STRING',"TRIM($reg)"],
            '$.fields.unom.raw'=>['STRING',$unom],
            '$.addressIdentity.unom'=>['STRING',$unom],
        ] as $path=>[$type,$expected]) {
            $optional = match ($path) {
                '$.contract.number' => "(a.object_id IS NOT NULL OR (JSON_CONTAINS_PATH(d.payload_json,'one','$.contract')=0
                    AND JSON_VALUE(e.values_json,'$.contractNumber') IS NOT NULL))",
                '$.addressIdentity.unom' => "(a.object_id IS NOT NULL OR JSON_CONTAINS_PATH(d.payload_json,'one','$.addressIdentity')=0)",
                default => 'a.object_id IS NOT NULL',
            };
            $checks[] = "(($optional AND JSON_CONTAINS_PATH(d.payload_json,'one','$path')=0)
                OR (JSON_TYPE(JSON_EXTRACT(d.payload_json,'$path'))='$type'
                    AND BINARY JSON_VALUE(d.payload_json,'$path')=BINARY $expected))";
        }
        $consistent = implode("\n                AND ", $checks);
        return "SELECT m.id object_id,TRIM($reg) registration_number,$unom unom,
                (JSON_VALUE(d.payload_json,'$.fields.year.raw') IS NOT NULL AND
                 COALESCE(JSON_VALUE(e.values_json,'$.contractNumber'),JSON_VALUE(d.payload_json,'$.contract.number')) IS NOT NULL) scoped,
                COUNT(*) OVER identity_key candidate_count,MAX(a.object_id IS NULL) OVER identity_key has_pilot_only
            FROM `{$legacyPrefix}fm_maintable` m
            LEFT JOIN `{$p}fm2_object_detail_edits` e ON e.object_id=m.id
            JOIN program ON program.registration_number IS NULL OR program.registration_number=BINARY TRIM($reg)
            LEFT JOIN `{$p}fm2_address_import_objects` a ON a.object_id=m.id
            LEFT JOIN `{$p}fm2_pilot_object_details` d ON d.object_id=m.id
            WHERE (a.object_id IS NULL OR BINARY a.registration_number=BINARY TRIM($reg))
              AND (e.object_id IS NULL OR (JSON_VALID(e.values_json)
                AND (JSON_CONTAINS_PATH(e.values_json,'one','$.contractNumber')=0 OR
                    (JSON_TYPE(JSON_EXTRACT(e.values_json,'$.contractNumber'))='STRING'
                     AND BINARY JSON_VALUE(e.values_json,'$.contractNumber')=BINARY program.contract_number))))
              AND ((d.object_id IS NULL AND a.object_id IS NOT NULL) OR (
                BINARY d.schema_version='technical-object-detail-v1' AND BINARY d.content_sha256=SHA2(d.payload_json,256)
                AND JSON_VALID(d.payload_json) AND BINARY JSON_VALUE(d.payload_json,'$.schemaVersion')=BINARY d.schema_version
                AND JSON_TYPE(JSON_EXTRACT(d.payload_json,'$.objectId'))='INTEGER'
                AND BINARY JSON_VALUE(d.payload_json,'$.objectId')=BINARY m.id
                AND $consistent))
            WINDOW identity_key AS (PARTITION BY BINARY TRIM($reg),BINARY $unom)";
    }

    private function candidate(string $contract, string $year, int $id, array $proof): ?array
    {
        $sql = self::candidatesSql($this->p, $this->legacyPrefix);
        return $this->rows("WITH program AS (SELECT ? contract_number, ? program_year, BINARY ? registration_number), candidates AS ($sql)
            SELECT candidate_count,has_pilot_only,scoped FROM candidates WHERE object_id=? AND BINARY unom=BINARY ?",
            [$contract,$year,$proof['reg'],$id,$proof['unom']])[0] ?? null;
    }

    /** Только карточки с подтверждённой областью. Состояние решения не принимаем из внешнего списка. */
    public function scopedCards(string $contract, string $year): ?array
    {
        if (!$this->rows("SELECT 1 FROM `{$this->p}fm2_pilot_users`
            WHERE user_id=? AND status=1 AND activation_state='active'",[$this->actor])) return null;
        $sql = self::candidatesSql($this->p,$this->legacyPrefix);
        $events = "`{$this->p}fm2_rskr_binding_events`";
        return $this->rows("WITH program AS (SELECT ? contract_number, ? program_year, NULL registration_number),
            candidates AS ($sql)
            SELECT c.object_id,c.registration_number,c.unom,c.candidate_count,h.decision,h.revision,h.object_hash
            FROM candidates c LEFT JOIN $events h ON h.scope_hash=? AND h.object_id=c.object_id
              AND NOT EXISTS (SELECT 1 FROM $events n WHERE n.scope_hash=h.scope_hash AND n.object_id=h.object_id
                  AND n.revision>h.revision)
            WHERE c.scoped=1 ORDER BY c.object_id",[$contract,$year,RskrKey::scope($contract,$year)]);
    }

    private function occupied(string $scope, string $key, int $id): bool
    {
        $table = "`{$this->p}fm2_rskr_binding_events`";
        return (bool)$this->rows("SELECT 1 FROM $table e WHERE e.scope_hash=? AND e.object_hash=?
            AND e.object_id<>? AND e.decision IN ('auto','manual') AND NOT EXISTS
            (SELECT 1 FROM $table n WHERE n.scope_hash=e.scope_hash AND n.object_id=e.object_id
             AND n.revision>e.revision) LIMIT 1", [$scope,$key,$id]);
    }

    public function resolve(string $contract, string $year, int $id): ?array
    {
        $scope = RskrKey::scope($contract,$year);
        $event = $this->head($scope,$id);
        if (!$event || !in_array($event['decision'], ['auto','manual'], true)) return null;
        $proof = json_decode($event['evidence'],true,8,JSON_THROW_ON_ERROR);
        $key = RskrKey::object($scope,$proof['reg'],$proof['unom']);
        if ($key !== $event['object_hash'] || $this->occupied($scope,$key,$id)) return null;
        $candidate = $this->candidate($contract,$year,$id,$proof);
        if (!$candidate || (isset($proof['syncBatch']) && !$candidate['scoped'])
            || ($candidate['candidate_count'] > 1 && ($event['decision'] === 'auto' || $candidate['has_pilot_only']))) return null;
        return ['reg'=>$proof['reg'],'unom'=>$proof['unom'],'revision'=>(int)$event['revision']];
    }

    private function verifiedPair(array $proof, string $scope, string $key): bool
    {
        $rows = $this->rows("SELECT b.snapshot_at,b.received_at,b.source_hash,b.metadata,
                o.status,o.work_kind,o.plan_line,o.evidence
            FROM `{$this->p}fm2_rskr_observations` o JOIN `{$this->p}fm2_rskr_batches` b ON b.id=o.batch_id
            WHERE b.scope_hash=? AND o.batch_id=? AND o.object_hash=?",[$scope,$proof['syncBatch'],$key]);
        if (count($rows)!==2 || $rows[0]['plan_line']!==$rows[1]['plan_line']) return false;
        $kinds = [];
        foreach ($rows as $record) {
            $row = RskrHistoryInput::confirmed($record,$scope,$proof['reg'],$proof['unom']);
            if (!$row || $record['status']!=='exact' || ($row['facts']['result']??null)==='conflict') return false;
            $kinds[$record['work_kind']] = $row['workId'];
        }
        return isset($kinds['design'],$kinds['replacement']) && $kinds['design']!==$kinds['replacement'];
    }

    public function decide(string $contract, string $year, int $id, string $key, int $expected, string $action, array $proof, bool $approved): array
    {
        if ((int)$this->db->query('SELECT @@in_transaction')->fetch_column() !== 0) return ['status'=>'busy'];
        $scope = RskrKey::scope($contract,$year);
        // Сериализуем и разные объекты, претендующие на один внешний ключ.
        $lock = 'rskr:'.substr($scope,0,56);
        if ((int)$this->rows('SELECT GET_LOCK(?,5) acquired',[$lock])[0]['acquired'] !== 1) return ['status'=>'busy'];
        try {
            $this->db->begin_transaction();
            $result = $this->apply($contract,$year,$scope,$id,$key,$expected,$action,$proof,$approved);
            $this->db->commit();
            return $result;
        } catch (\Throwable $error) {
            $this->db->rollback();
            throw $error;
        } finally {
            $this->rows('SELECT RELEASE_LOCK(?)',[$lock]);
        }
    }

    private function apply(string $contract, string $year, string $scope, int $id, string $key, int $expected, string $action, array $proof, bool $approved): array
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
            $candidate = $this->candidate($contract,$year,$id,$proof);
            if (!$candidate || (isset($proof['syncBatch']) && !$candidate['scoped'])) return ['status'=>'key_mismatch'];
            $unique = (int)$candidate['candidate_count'] === 1;
            if ($action === 'confirm' && !$unique && $candidate['has_pilot_only']) return ['status'=>'ambiguous'];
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
            if (isset($proof['syncBatch'])) {
                if ((int)$batch !== $proof['syncBatch']) return ['status'=>'stale'];
                $exact = $exact && $this->verifiedPair($proof,$scope,$key);
            }
            if ($action === 'confirm' && !$exact) return ['status'=>'source_conflict'];
            $decision = $action === 'confirm' ? 'manual' : ($approved && $unique && $exact ? 'auto' : 'pending');
            if ($decision === 'pending') {
                $proof['reason'] = !$exact ? 'source_conflict' : (!$unique ? 'ambiguous' : 'scope_unverified');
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
