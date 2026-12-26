<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

use FMonitor2\EquipmentReclamation\{OsTicketClient,OsTicketRegister};

abstract class MariaDbOsTicketSync
{
    public function __construct(
        private \mysqli $db, private string $prefix,
        #[\SensitiveParameter] private string $username, #[\SensitiveParameter] private string $password,
        private ?\Closure $clientFactory=null,
    ) {
        if (!preg_match('/^[a-zA-Z0-9_]{0,25}$/D',$prefix)) throw new \InvalidArgumentException('INVALID_TABLE_PREFIX');
    }

    public function canEnable():bool
    {
        $state=$this->db->query("SELECT through_at,failure FROM `{$this->prefix}fm2_osticket_sync` WHERE id=1")->fetch_assoc();
        return !empty($state['through_at']) && $state['failure']!=='OSTICKET_AUTH_FAILED';
    }

    public function run():array
    {
        return $this->exclusive(function():array {
            $p=$this->prefix;
            $state=$this->db->query("SELECT * FROM `{$p}fm2_osticket_sync` WHERE id=1")->fetch_assoc();
            if (($state['failure']??null)==='OSTICKET_AUTH_FAILED') return ['status'=>'paused','count'=>0];
            if (empty($state['through_at'])) throw new \DomainException('OSTICKET_BOOTSTRAP_REQUIRED');
            $utc=new \DateTimeZone('UTC');
            $start=new \DateTimeImmutable($state['through_at'],$utc);
            $now=new \DateTimeImmutable('now',$utc);
            $until=min($now,$start->modify('+1 day'));
            $client=null;
            try {
                $client=$this->clientFactory?($this->clientFactory)():new OsTicketClient($this->username,$this->password);
                $changes=$client->changes($start->modify('-4 hours'),$until);
                // Bound the extra reads. Rotation also catches tickets moved out of the selected categories.
                $s=$this->db->prepare("SELECT DISTINCT ticket_id FROM `{$p}fm2_osticket_versions` WHERE ticket_id>? ORDER BY ticket_id LIMIT 10");
                $s->execute([(int)$state['recheck_cursor']]);
                $cursor=0;
                $seen=array_column($changes,'ticketId');
                foreach ($s->get_result() as $row) {
                    $cursor=(int)$row['ticket_id'];
                    if (!in_array($cursor,$seen,true)) {
                        $record=$client->byId($cursor);
                        if (($record['ticketId']??null)!==$cursor) throw new \DomainException('OSTICKET_ID_CONFLICT');
                        $changes[]=$record;
                    }
                }
                $client->close();$client=null;
                return (new OsTicketRegister($this->db,$p))->ingest($changes,'http',$until,$cursor);
            } catch (\Throwable $e) {
                $failure=$e->getMessage()==='OSTICKET_AUTH_FAILED'?'OSTICKET_AUTH_FAILED':'OSTICKET_SYNC_FAILED';
                $this->db->prepare("UPDATE `{$p}fm2_osticket_sync` SET failure=? WHERE id=1")->execute([$failure]);
                throw new \DomainException($failure);
            } finally {
                if ($client!==null) try {$client->close();} catch (\Throwable) {}
            }
        });
    }

    public function importHistory(array $records,\DateTimeImmutable $since):array
    {
        $since=$since->setTimezone(new \DateTimeZone('UTC'));
        if ($since>new \DateTimeImmutable('now')) throw new \InvalidArgumentException('INVALID_WINDOW');
        return $this->exclusive(function() use ($records,$since):array {
            return (new OsTicketRegister($this->db,$this->prefix))->ingest($records,'csv',$since);
        });
    }

    public function resume():array
    {
        return $this->exclusive(function():array {
            $this->db->query("UPDATE `{$this->prefix}fm2_osticket_sync` SET failure='OSTICKET_RESUMING' WHERE id=1 AND failure='OSTICKET_AUTH_FAILED'");
            return ['status'=>'ok','count'=>$this->db->affected_rows];
        });
    }

    private function exclusive(\Closure $operation):array
    {
        $name=hash('sha256','osticket:'.$this->db->query('SELECT DATABASE()')->fetch_column().':'.$this->prefix);
        if ((int)$this->db->query("SELECT GET_LOCK('$name',0)")->fetch_column()!==1) return ['status'=>'busy','count'=>0];
        try { return $operation(); }
        finally { $this->db->query("SELECT RELEASE_LOCK('$name')"); }
    }
}
