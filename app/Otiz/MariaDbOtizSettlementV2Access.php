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
    $ids = array_values(array_unique(array_map('intval', $objectIds)));
    if (!$ids) return [];
    $projection = OtizDisplayProjection::configured();
    $metrics = $projection ? new OtizDisplayMetrics() : null;
    $index = $projection?->read($ids, $metrics) ?? [];
    $decisions = MariaDbOtizReadCapture::run($this->db, function (Connection $db) use ($ids, $index, $metrics): array {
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
                    $result[$v['object_id']] ??= ['decision'=>(string)$v['decision'],'sourceRevision'=>(string)$v['source_revision'],
                        'incidentId'=>$v['incident_id'],'observedAt'=>(string)$v['observed_at'],'generation'=>(int)$v['generation'],'reasonCode'=>$v['reason_code']];
                }
            }
            $pending = array_diff($chunk, array_keys($result));
            if (!$pending) continue;
            $result += $native->display($pending, $index, $metrics);
        }
        return $result;
    });
    $metrics?->log(count($ids));
    return $decisions;
 }

 public function admission(int$object):array
 {
  $tx=$this->db->getTransaction()===null?$this->db->beginTransaction():null;
  try{
   $this->db->createCommand("SELECT object_id FROM `{$this->p}fm2_otiz_settlement_locks` WHERE object_id=:o FOR UPDATE",[':o'=>$object])->queryScalar();
   $v=$this->db->createCommand("SELECT generation,decision,source_revision,incident_id,observed_at,reason_code FROM `{$this->p}fm2_otiz_admission_events` WHERE object_id=:o ORDER BY generation DESC LIMIT 1 FOR UPDATE",[':o'=>$object])->queryOne();
   if($v!==false)$result=['decision'=>(string)$v['decision'],'sourceRevision'=>(string)$v['source_revision'],'incidentId'=>$v['incident_id'],'observedAt'=>(string)$v['observed_at'],'generation'=>(int)$v['generation'],'reasonCode'=>$v['reason_code']];
   else{$v=$this->db->createCommand("SELECT decision,source_revision,incident_id,observed_at,reason_code FROM `{$this->p}fm2_otiz_admission_inputs` WHERE object_id=:o ORDER BY observed_at DESC,source_revision DESC LIMIT 1 FOR UPDATE",[':o'=>$object])->queryOne();$result=$v===false?(new MariaDbNativeOtizAdmission($this->db,$this->p))->read($object):['decision'=>(string)$v['decision'],'sourceRevision'=>(string)$v['source_revision'],'incidentId'=>$v['incident_id'],'observedAt'=>(string)$v['observed_at'],'generation'=>0,'reasonCode'=>$v['reason_code']];}
   if($tx!==null)$tx->commit();return$result;
  }catch(\Throwable$e){if($tx!==null&&$tx->isActive)$tx->rollBack();throw$e;}
 }
}
