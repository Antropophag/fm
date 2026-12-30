<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;
use yii\db\Connection;
final class MariaDbOtizSettlementV2Access
{
 public function __construct(private Connection$db,private string$p){}
 public function calculationForPayment(int$id):?int{$v=$this->db->createCommand("SELECT calculation_id FROM `{$this->p}fm2_otiz_payment_facts` WHERE id=:id",[':id'=>$id])->queryScalar();return$v===false?null:(int)$v;}
 /** For rendering only. Commands always recheck admission under the settlement locks. */
 public function displayAdmissions(array $objectIds): array
 {
    if (!$objectIds) return [];
    return $this->displaySnapshot(static fn(Connection $db, \Closure $admissions): array => $admissions($objectIds));
 }

 /**
  * @internal The register and its admissions must share one read view under the same lease.
  * @param \Closure(Connection, \Closure(array): array): array $read
  */
 public function displaySnapshot(\Closure $read): array
 {
    $versioned = OtizHistoryLease::requested();
    $lease = $versioned ? OtizHistoryLease::acquire() : null;
    try {
        $epoch = $lease?->epoch;
        $projection = $versioned && !$lease ? null : OtizDisplayProjection::configured($epoch);
        $metrics = $projection ? new OtizDisplayMetrics() : null;
        $requested = 0;
        $admissions = function (Connection $db, array $objectIds) use ($projection, $epoch, $metrics, &$requested): array {
            $ids = array_values(array_unique(array_map('intval', $objectIds)));
            if (!$ids) return [];
            $requested += count($ids);
            $index = $projection?->read($ids, $metrics) ?? [];
            return $this->captured($db, $ids, $index, $metrics, $epoch);
        };
        $result = MariaDbOtizReadCapture::run($this->db, static fn(Connection $db): array =>
            $read($db, static fn(array $ids): array => $admissions($db, $ids)));
    } finally {
        $lease?->release();
    }
    if ($requested) $metrics?->log($requested);
    return $result;
 }

 /** @internal Shadow checks report agreement only. Never return an unapproved decision. */
 public function compareDisplay(array $objectIds, OtizDisplayProjection $candidate): bool
 {
    if (!$candidate->epoch) throw new \InvalidArgumentException('OTIZ_HISTORY_FORMAT_REQUIRED');
    $ids = array_values(array_unique(array_map('intval', $objectIds)));
    $index = $candidate->read($ids);
    return MariaDbOtizReadCapture::run($this->db, function (Connection $db) use ($ids,$index,$candidate): bool {
        $actual = $this->captured($db,$ids,$index,null,$candidate->epoch);
        $expected = $this->captured($db,$ids,[],null,null);
        ksort($actual); ksort($expected);
        return $actual === $expected;
    });
 }

 private function captured(Connection $db, array $ids, array $index, ?OtizDisplayMetrics $metrics, ?OtizHistoryEpoch $epoch): array
 {
        $native = new MariaDbNativeOtizAdmission($db, $this->p);
        $result = [];
        // A prepared register page usually fits in one compact proof query.
        // Full histories are still loaded in batches of at most 100 cases.
        foreach (array_chunk($ids, $index ? 250 : 100) as $chunk) {
            $in = implode(',', $chunk);
            foreach (['events'=>'generation DESC', 'inputs'=>'observed_at DESC,source_revision DESC'] as $table=>$order) {
                $generation = $table === 'events' ? 'generation' : '0 AS generation';
                $rows = $db->createCommand("SELECT object_id,$generation,decision,source_revision,incident_id,observed_at,reason_code
                    FROM `{$this->p}fm2_otiz_admission_{$table}` WHERE object_id IN ($in) ORDER BY object_id,$order")->queryAll();
                foreach ($rows as $v) {
                    $result[$v['object_id']] ??= self::externalDecision($v);
                }
            }
            $pending = array_diff($chunk, array_keys($result));
            if (!$pending) continue;
            $result += $native->display($pending, $index, $metrics, $epoch);
        }
        return $result;
 }

 private static function externalDecision(array $row): array
 {
    return [
        'decision' => (string)$row['decision'],
        'sourceRevision' => (string)$row['source_revision'],
        'incidentId' => $row['incident_id'],
        'observedAt' => (string)$row['observed_at'],
        'generation' => (int)$row['generation'],
        'reasonCode' => $row['reason_code'],
    ];
 }

 public function admission(int$object):array
 {
  $tx=$this->db->getTransaction()===null?$this->db->beginTransaction():null;
  try{
   $this->db->createCommand("SELECT object_id FROM `{$this->p}fm2_otiz_settlement_locks` WHERE object_id=:o FOR UPDATE",[':o'=>$object])->queryScalar();
   $v=$this->db->createCommand("SELECT generation,decision,source_revision,incident_id,observed_at,reason_code FROM `{$this->p}fm2_otiz_admission_events` WHERE object_id=:o ORDER BY generation DESC LIMIT 1 FOR UPDATE",[':o'=>$object])->queryOne();
   if ($v === false) {
       $v = $this->db->createCommand("SELECT 0 AS generation,decision,source_revision,incident_id,observed_at,reason_code FROM `{$this->p}fm2_otiz_admission_inputs` WHERE object_id=:o ORDER BY observed_at DESC,source_revision DESC LIMIT 1 FOR UPDATE", [':o'=>$object])->queryOne();
   }
   $result = $v === false ? (new MariaDbNativeOtizAdmission($this->db, $this->p))->read($object) : self::externalDecision($v);
   if($tx!==null)$tx->commit();return$result;
  }catch(\Throwable$e){if($tx!==null&&$tx->isActive)$tx->rollBack();throw$e;}
 }
}
