<?php declare(strict_types=1);
namespace FMonitor2\Otiz;
use yii\db\Connection;
final class MariaDbOtizCalculationRegister
{
 public function __construct(private Connection$db,private string$p){}
 public function read(string$filter,string$year,int$page,int$size=25):array
 {
  $access = new MariaDbOtizSettlementV2Access($this->db, $this->p);
  return $access->displaySnapshot(fn(Connection $db, \Closure $admissions): array =>
      $this->captured($db, $admissions, $filter, $year, $page, $size));
 }

 private function captured(Connection $db, \Closure $admissions, string $filter, string $year, int $page, int $size): array
 {
  $obligations="(SELECT COALESCE(SUM(o.amount_cents),0) FROM `{$this->p}fm2_otiz_recipient_obligations` o WHERE o.calculation_id=c.id)";
  $activePaid="(SELECT COALESCE(SUM(a.amount_cents),0) FROM `{$this->p}fm2_otiz_payment_allocations` a JOIN `{$this->p}fm2_otiz_payment_facts` p ON p.id=a.payment_id WHERE p.calculation_id=c.id AND NOT EXISTS(SELECT 1 FROM `{$this->p}fm2_otiz_payment_reversals` r WHERE r.payment_id=p.id))";
  $where=["c.status<>'deleted'"];$params=[];
  if($filter==='drafts')$where[]="c.status='draft'";
  elseif($filter==='waiting')$where[]="c.status='accepted' AND {$obligations}>0 AND {$activePaid}<{$obligations}";
  elseif($filter==='history')$where[]="c.status='cancelled' OR (c.status='accepted' AND ({$obligations}=0 OR {$activePaid}>={$obligations}))";
  if(preg_match('/^\d{4}$/D',$year)){$where[]='YEAR(c.report_date)=:year';$params[':year']=(int)$year;}
  $predicate='('.implode(') AND (',$where).')';$total=(int)$db->createCommand("SELECT COUNT(*) FROM `{$this->p}fm2_otiz_calculation_revisions` c WHERE {$predicate}",$params)->queryScalar();$pages=max(1,(int)ceil($total/$size));if($page<1||$page>$pages)throw new \DomainException('REGISTER_PAGE_NOT_FOUND');$offset=($page-1)*$size;
  $rows=$db->createCommand("SELECT c.id,c.revision,c.status,c.report_date,c.actor_user_id,u.full_name author_name,c.register_json,{$activePaid} paid_cents,{$obligations} obligation_cents FROM (SELECT c.id FROM `{$this->p}fm2_otiz_calculation_revisions` c WHERE {$predicate} ORDER BY c.id DESC LIMIT {$size} OFFSET {$offset}) page_ids JOIN `{$this->p}fm2_otiz_calculation_revisions` c ON c.id=page_ids.id LEFT JOIN `{$this->p}fm2_pilot_users` u ON u.user_id=c.actor_user_id ORDER BY c.id DESC",$params)->queryAll();
  // Keep the list payload small; a single calculation can contain megabytes of evidence.
  $ids = [];
  foreach ($rows as &$row) {
      $row['actor_user_id'] = (int)$row['actor_user_id'];
      $projection = json_decode((string)$row['register_json'], true);
      unset($row['register_json']);
      $objects = $projection['ids'] ?? null;
      $compact = [];
      // A wildcard skips missing members. Never allow a partial object list.
      if (is_array($objects) && array_is_list($objects) && count($objects) === ($projection['n'] ?? null)) {
          foreach ($objects as $id) {
              $compact[] = ['objectId'=>$id];
              if (!is_int($id) || $id < 1) break;
              $ids[$id] = $id;
          }
      }
      $row['projection'] = ['objects'=>$compact, 'totalCents'=>$projection['totalCents'] ?? 0,
          'blockingReason'=>$projection['blockingReason'] ?? null];
      unset($objects, $projection);
  }
  unset($row);
  $decisions = $admissions($ids);
  $rows = OtizRegisterAdmission::decorate($rows, static fn(int $id): array => $decisions[$id]);
  return compact('rows','page','pages','total')+['pageSize'=>$size];
 }
}
