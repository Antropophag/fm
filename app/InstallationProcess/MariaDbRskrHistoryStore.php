<?php
declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

/** @internal Только для RskrHistoryApplication. */
final class MariaDbRskrHistoryStore
{
    public function __construct(
        private \mysqli $db,
        private string $prefix,
        private int $actorId,
        private string $contract,
        private string $year,
    ) {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($prefix);
    }

    public function append(array $batch, string $received): array
    {
        if ($batch['contract'] !== $this->contract || $batch['year'] !== $this->year) {
            return ['status'=>'forbidden'];
        }
        if (((new \mysqli_driver())->report_mode & MYSQLI_REPORT_STRICT) === 0) {
            return ['status'=>'strict_mode_required'];
        }
        if ((int)$this->db->query('SELECT @@in_transaction')->fetch_column() !== 0) {
            return ['status'=>'ambient_transaction'];
        }
        $scope = $this->scope();
        $source = hash('sha256', self::json($batch['sources']));
        $metadata = self::json(array_diff_key($batch, ['rows'=>true]));
        $commitStarted = false;
        $this->db->begin_transaction();
        try {
            if (!$this->allowed(true)) {
                $this->db->rollback();
                return ['status'=>'forbidden'];
            }
            $insert = $this->db->prepare("INSERT INTO `{$this->prefix}fm2_rskr_batches`
                (scope_hash,source_hash,snapshot_at,received_at,actor_id,metadata) VALUES(?,?,?,?,?,?)");
            try {
                $insert->execute([$scope,$source,$batch['snapshot'],$received,$this->actorId,$metadata]);
            } catch (\mysqli_sql_exception $error) {
                if ($error->getCode() !== 1062) throw $error;
                $find = $this->db->prepare("SELECT id FROM `{$this->prefix}fm2_rskr_batches`
                    WHERE scope_hash=? AND source_hash=? FOR UPDATE");
                $find->execute([$scope,$source]);
                $id = $find->get_result()->fetch_column();
                if (!$id) throw $error;
                $this->db->rollback();
                return ['status'=>'replayed','batchId'=>(int)$id];
            }
            $id = (int)$insert->insert_id;
            $write = $this->db->prepare("INSERT INTO `{$this->prefix}fm2_rskr_observations`
                (batch_id,plan_line,work_kind,object_hash,status,evidence) VALUES(?,?,?,?,?,?)");
            foreach ($batch['rows'] as $row) {
                $key = $this->objectKey($row['reg'], $row['unom']);
                $write->execute([$id,$row['line'],$row['kind'],$key,$row['status'],self::json($row)]);
            }
            $commitStarted = true;
            $this->db->commit();
            return ['status'=>'applied','batchId'=>$id,'counts'=>array_count_values(array_column($batch['rows'],'status'))];
        } catch (\Throwable $error) {
            try {
                $this->db->rollback();
            } catch (\Throwable) {
                return ['status'=>'unknown'];
            }
            return ['status'=>$commitStarted ? 'unknown' : 'failed'];
        }
    }

    /** Чтение только в разрешённой области; не является HTTP-методом. */
    public function latestConfirmed(string $reg, string $unom, string $kind): ?array
    {
        if (!$this->allowed()) throw new \RuntimeException('forbidden');
        $q = $this->db->prepare("SELECT b.id,b.snapshot_at,b.received_at,b.metadata,o.evidence
            FROM `{$this->prefix}fm2_rskr_observations` o
            JOIN `{$this->prefix}fm2_rskr_batches` b ON b.id=o.batch_id
            WHERE o.object_hash=? AND o.work_kind=? AND o.status='exact' AND b.scope_hash=?
            ORDER BY b.snapshot_at DESC,b.id DESC LIMIT 1");
        $q->execute([$this->objectKey($reg,$unom),$kind,$this->scope()]);
        $row = $q->get_result()->fetch_assoc();
        if (!$row) return null;
        foreach (['metadata','evidence'] as $field) {
            $row[$field] = json_decode($row[$field], true, 16, JSON_THROW_ON_ERROR);
        }
        return $row;
    }

    private function allowed(bool $lock = false): bool
    {
        if ($this->actorId <= 0 || trim($this->contract) === '' || !preg_match('/^20[0-9]{2}$/D',$this->year)) return false;
        $q = $this->db->prepare("SELECT 1 FROM `{$this->prefix}fm2_pilot_users`
            WHERE user_id=? AND status=1 AND activation_state='active'" . ($lock ? ' LOCK IN SHARE MODE' : ''));
        $q->execute([$this->actorId]);
        return (bool)$q->get_result()->fetch_column();
    }

    private function scope(): string
    {
        return hash('sha256', self::json([$this->contract,$this->year]));
    }

    private function objectKey(string $reg, string $unom): string
    {
        return hash('sha256', self::json([$this->scope(),$reg,$unom]));
    }

    private static function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
