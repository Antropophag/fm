<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

use FMonitor2\EquipmentReclamation\OsTicketRecord;

/** Read model. A change to the lift binding never moves an accepted delay to another case. */
final class MariaDbOsTicketCaseProjection
{
    public static function using(\mysqli $db,string $prefix,string $legacy):self
    {
        return new self($db,$prefix,$legacy);
    }

    public function __construct(private \mysqli $db,private string $p,private string $legacy)
    {
        foreach ([$p,$legacy] as $prefix) if (!preg_match('/^[A-Za-z0-9_]{0,25}$/D',$prefix)) throw new \InvalidArgumentException('INVALID_TABLE_PREFIX');
    }

    private function rows(string $sql,array $args=[]):array
    {
        $s=$this->db->prepare($sql);$s->execute($args);return $s->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    private function binding(int $case,bool $lock):array
    {
        $p=$this->p;$l=$this->legacy;
        $effective=MariaDbEffectiveObjectDetails::sqlValue('zavnumber','m.zavnumber');
        $from="`{$l}fm_maintable` m LEFT JOIN `{$p}fm2_object_detail_edits` e ON e.object_id=m.id";
        $r=$this->rows("SELECT TRIM($effective) AS n FROM $from JOIN `{$p}fm2_installation_cases` c ON c.legacy_installation_object_id=m.id WHERE c.id=?".($lock?' FOR UPDATE':''),[$case]);
        $n=$r[0]['n']??'';
        if (!preg_match('/^[0-9]{5}\.[0-9]{2}$/D',$n)) return [null,'missing'];
        $hits=$this->rows("SELECT m.id FROM $from WHERE TRIM($effective)=? LIMIT 2",[$n]);
        return count($hits)===1?[$n,'matched']:[null,'ambiguous'];
    }

    public function forCase(int $case,bool $lock=false):array
    {
        $p=$this->p;
        [$number,$binding]=$this->binding($case,$lock);
        $sync=$this->rows("SELECT last_success,failure,through_at FROM `{$p}fm2_osticket_sync` WHERE id=1")[0]??null;
        $list=[];
        if ($number!==null) {
            $records=$this->rows("SELECT v.* FROM `{$p}fm2_osticket_numbers` n JOIN `{$p}fm2_osticket_versions` v ON v.id=n.version_id
                WHERE n.factory_number=? AND NOT EXISTS(SELECT 1 FROM `{$p}fm2_osticket_versions` newer WHERE newer.number=v.number AND newer.id>v.id)
                ORDER BY v.closed_at IS NULL DESC,v.created_at DESC,v.id DESC",[$number]);
            foreach ($records as $r) {
                if (!OsTicketRecord::included($r['category'])) continue;
                $key=hash('sha256',mb_strtolower($r['number'],'UTF-8'));
                if (isset($list[$key])) throw new \DomainException('EVIDENCE_INVALID');
                $list[$key]=self::ticket($r,true);
            }
        }
        $history=$this->rows("SELECT v.*,d.revision,d.delay_days,d.note,d.actor_user_id,d.recorded_at,d.normalized_number_sha256 FROM `{$p}fm2_osticket_decisions` d JOIN `{$p}fm2_osticket_versions` v ON v.id=d.version_id WHERE d.installation_case_id=? ORDER BY d.id",[$case]);
        foreach ($history as $decision) {
            $key=$decision['normalized_number_sha256'];
            $list[$key]??=self::ticket($decision,false);
            $list[$key]['revision']=(int)$decision['revision'];
            $list[$key]['days']=(int)$decision['delay_days'];
            $list[$key]['note']=$decision['note'];
            $list[$key]['history'][]=array_intersect_key($decision,array_flip(['revision','delay_days','note','actor_user_id','recorded_at']));
        }
        $manual=$this->rows("SELECT number,normalized_number_sha256,delay_days FROM `{$p}fm2_equipment_reclamations` WHERE installation_case_id=? ORDER BY id",[$case]);
        foreach ($manual as $r) {
            $key=$r['normalized_number_sha256'];
            $list[$key]??=['number'=>$r['number'],'revision'=>0,'history'=>[],'version'=>null,'matched'=>false];
            if (!$list[$key]['revision']) $list[$key]['days']=(int)$r['delay_days'];
            $list[$key]['manual']=true;
        }
        return ['binding'=>$binding,'sync'=>$sync,'tickets'=>array_values($list)];
    }

    private static function ticket(array $r,bool $matched):array
    {
        return ['number'=>$r['number'],'ticketId'=>$r['ticket_id'],'reason'=>$r['reason'],'status'=>$r['status'],
            'created'=>$r['created_at'],'closed'=>$r['closed_at'],'version'=>(int)$r['id'],'matched'=>$matched,
            'days'=>null,'revision'=>0,'history'=>[],'note'=>''];
    }
}
