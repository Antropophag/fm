<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

use FMonitor2\EquipmentReclamation\OsTicketRecord;

/** Single publication boundary for both sources. A revision and its lift numbers are immutable. */
abstract class MariaDbOsTicketRegister
{
    public function __construct(private \mysqli $db, private string $prefix)
    {
        if (!preg_match('/^[a-zA-Z0-9_]{0,25}$/D',$prefix)) throw new \InvalidArgumentException('INVALID_TABLE_PREFIX');
    }

    public function ingest(array $records,string $origin,?\DateTimeImmutable $through=null,?int $cursor=null):array
    {
        if (!in_array($origin,['csv','http','lookup'],true) || ($origin!=='http' && $cursor!==null) || ($origin==='lookup' && $through!==null)) throw new \InvalidArgumentException('INVALID_SOURCE');
        if ((int)$this->db->query('SELECT @@in_transaction')->fetch_column()) throw new \LogicException('Caller transaction not supported');
        $batch=[];
        foreach ($records as $record) {
            $r=OsTicketRecord::normalize($record);
            if ($origin==='csv' && $r['updatedAt']===null) throw new \DomainException('OSTICKET_DATE_REQUIRED');
            sort($r['factoryNumbers'],SORT_STRING);
            $key=$r['number'];
            if (isset($batch[$key])) {
                $prior=$batch[$key];
                if ($prior==$r) continue;
                if ($prior['updatedAt']===null || $r['updatedAt']===null || $prior['updatedAt']===$r['updatedAt']) throw new \DomainException('OSTICKET_VERSION_CONFLICT');
                if ($prior['updatedAt']>$r['updatedAt']) continue;
            }
            $batch[$key]=$r;
        }
        $p=$this->prefix;
        $this->db->begin_transaction();
        try {
            $this->db->query("INSERT IGNORE INTO `{$p}fm2_osticket_sync` (id) VALUES (1)");
            $state=$this->db->query("SELECT * FROM `{$p}fm2_osticket_sync` WHERE id=1 FOR UPDATE")->fetch_assoc();
            $latest=$this->db->prepare("SELECT * FROM `{$p}fm2_osticket_versions` WHERE number=? ORDER BY id DESC LIMIT 1");
            $remote=$this->db->prepare("SELECT number FROM `{$p}fm2_osticket_versions` WHERE ticket_id=? LIMIT 1");
            $add=$this->db->prepare("INSERT INTO `{$p}fm2_osticket_versions` (number,ticket_id,category,status,reason,created_at,updated_at,closed_at,observed_at,origin,digest) VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP(6),?,?)");
            $link=$this->db->prepare("INSERT INTO `{$p}fm2_osticket_numbers` (version_id,factory_number) VALUES (?,?)");
            $added=0;
            foreach ($batch as $r) {
                $latest->execute([$r['number']]);
                $old=$latest->get_result()->fetch_assoc();
                if (!$old && !OsTicketRecord::included($r['category'])) continue;
                $ticket=$r['ticketId'] ?? ($old['ticket_id']??null);
                if ($ticket!==null) {
                    $remote->execute([$ticket]);$number=$remote->get_result()->fetch_column();
                    if (($number!==false && $number!==$r['number']) || (isset($old['ticket_id']) && (int)$old['ticket_id']!==(int)$ticket)) throw new \DomainException('OSTICKET_ID_CONFLICT');
                }
                if ($origin==='lookup') {
                    if (!$old || $ticket===null) throw new \DomainException('OSTICKET_ID_CONFLICT');
                    if ($old['ticket_id']!==null) continue;
                    // Enrich identity only. A single lookup is not a complete synchronization window.
                    $add->execute([$old['number'],$ticket,$old['category'],$old['status'],$old['reason'],$old['created_at'],$old['updated_at'],$old['closed_at'],$origin,$old['digest']]);
                    $this->db->prepare("INSERT INTO `{$p}fm2_osticket_numbers` (version_id,factory_number) SELECT ?,factory_number FROM `{$p}fm2_osticket_numbers` WHERE version_id=?")
                        ->execute([$add->insert_id,$old['id']]);
                    $added++;
                    continue;
                }
                $digest=hash('sha256',json_encode([$r['number'],$r['category'],$r['status'],$r['reason'],$r['createdAt'],$r['closedAt'],$r['factoryNumbers']],JSON_THROW_ON_ERROR));
                if ($old) {
                    $previous=$old['updated_at']??$old['observed_at'];
                    if ($r['updatedAt']!==null && $r['updatedAt']<$previous) continue;
                    if ($r['updatedAt']!==null && $old['updated_at']===$r['updatedAt'] && $old['digest']!==$digest) throw new \DomainException('OSTICKET_VERSION_CONFLICT');
                    if ($old['digest']===$digest && (string)$old['ticket_id']===(string)$ticket && ($r['updatedAt']===null || $old['updated_at']===$r['updatedAt'])) continue;
                }
                $add->execute([$r['number'],$ticket,$r['category'],$r['status'],$r['reason'],$r['createdAt'],$r['updatedAt'],$r['closedAt'],$origin,$digest]);
                $id=$add->insert_id;
                foreach (array_unique($r['factoryNumbers']) as $n) $link->execute([$id,$n]);
                $added++;
            }
            if ($origin==='http') {
                $until=$through?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                if ($until===null || $until<($state['through_at']??'')) throw new \DomainException('OSTICKET_WINDOW_INVALID');
                $this->db->prepare("UPDATE `{$p}fm2_osticket_sync` SET through_at=?,last_success=UTC_TIMESTAMP(),failure=NULL,recheck_cursor=? WHERE id=1")->execute([$until,$cursor??0]);
            } elseif ($origin==='csv') {
                $since=$through?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                $this->db->prepare("UPDATE `{$p}fm2_osticket_sync` SET through_at=COALESCE(through_at,?),last_success=COALESCE(last_success,UTC_TIMESTAMP()) WHERE id=1")->execute([$since]);
            }
            $this->db->commit();
            return ['status'=>'ok','count'=>$added];
        } catch (\Throwable $error) {
            $this->db->rollback();throw $error;
        }
    }
}
