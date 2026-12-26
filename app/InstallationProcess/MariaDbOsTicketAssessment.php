<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Operations of the existing equipment reclamation owner, not a second write path. */
trait MariaDbOsTicketAssessment
{
    private function authorizeDelay(int $actor):void
    {
        foreach (['objects.read','deadline_certificate.read','deadline_certificate.write','access.administer'] as $permission) {
            $this->authorize($actor,$permission);
        }
    }

    public function readRegister(int $actor,int $case):array
    {
        $this->authorize($actor,'objects.read');
        $this->authorize($actor,'deadline_certificate.read');
        $this->case($case);
        return $this->projection()->forCase($case);
    }

    private function projection():MariaDbOsTicketCaseProjection
    {
        return MariaDbOsTicketCaseProjection::using($this->db,$this->prefix,$this->legacyPrefix??$this->prefix);
    }

    public function assess(array $command):array
    {
        $required=['requestId','installationCaseId','actorId','versionId','expectedRevision','delayDays','note'];
        if (array_keys($command)!==$required) throw new \InvalidArgumentException('INVALID_COMMAND');
        [$request,$case,$actor,$version,$expected,$days,$note]=array_values($command);
        foreach ([$case,$actor,$version] as $value) if (!is_int($value)||$value<1) throw new \InvalidArgumentException('INVALID_COMMAND');
        if (!is_int($expected)||$expected<0||!is_int($days)||$days<0||$days>65535||!is_string($note)||!mb_check_encoding($note,'UTF-8')||mb_strlen($note)>500
            ||!is_string($request)||!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',$request)) throw new \InvalidArgumentException('INVALID_COMMAND');
        $this->authorizeDelay($actor);
        $this->ready();
        $fingerprint=hash('sha256',json_encode($command,JSON_THROW_ON_ERROR));
        if ((int)$this->db->query('SELECT @@in_transaction')->fetch_column()) throw new \LogicException('Caller transaction not supported');
        $p=$this->prefix;
        $this->db->begin_transaction();
        try {
            $s=$this->db->prepare("SELECT id FROM `{$p}fm2_installation_cases` WHERE id=? FOR UPDATE");
            $s->execute([$case]);
            if (!$s->get_result()->fetch_column()) throw new \DomainException('CASE_NOT_FOUND');
            $s=$this->db->prepare("SELECT request_fingerprint FROM `{$p}fm2_osticket_decisions` WHERE actor_user_id=? AND request_id=? FOR UPDATE");
            $s->execute([$actor,$request]);
            $prior=$s->get_result()->fetch_column();
            if ($prior!==false) {
                if (!hash_equals((string)$prior,$fingerprint)) throw new \DomainException('OPERATION_CONFLICT');
                $this->db->rollback();return ['status'=>'replayed'];
            }
            // Serialize binding checks with publication. Never accept a number or case from the browser.
            $this->db->query("SELECT id FROM `{$p}fm2_osticket_sync` WHERE id=1 FOR UPDATE");
            $ticket=null;
            foreach ($this->projection()->forCase($case,true)['tickets'] as $item) {
                if ($item['version']===$version && $item['matched']) $ticket=$item;
            }
            if (!$ticket || $ticket['revision']!==$expected) throw new \DomainException('OPERATION_CONFLICT');
            $key=hash('sha256',mb_strtolower($ticket['number'],'UTF-8'));
            $s=$this->db->prepare("INSERT INTO `{$p}fm2_osticket_decisions` (installation_case_id,version_id,normalized_number_sha256,revision,delay_days,note,actor_user_id,request_id,request_fingerprint,recorded_at) VALUES (?,?,?,?,?,?,?,?,?,?)");
            $s->execute([$case,$version,$key,$expected+1,$days,trim($note),$actor,$request,$fingerprint,$this->instant(($this->clock)())]);
            $this->db->commit();return ['status'=>'assessed'];
        } catch (\Throwable $e) {
            $this->db->rollback();
            if ($e instanceof \DomainException) throw $e;
            throw new \DomainException('STORAGE_UNAVAILABLE',0,$e);
        }
    }

    /** Latest decision replaces (rather than adds to) the manual entry for the same case/number. */
    public static function decisionQuery(string $p,string $ids):string
    {
        if (!preg_match('/^[a-zA-Z0-9_]{0,25}$/D',$p)||!in_array($ids,['?','{ids}'],true)) throw new \InvalidArgumentException();
        return "SELECT d.*,v.number FROM `{$p}fm2_osticket_decisions` d LEFT JOIN `{$p}fm2_osticket_versions` v ON d.version_id=v.id
            WHERE d.installation_case_id IN ($ids) AND NOT EXISTS (SELECT 1 FROM `{$p}fm2_osticket_decisions` next_d
              WHERE next_d.installation_case_id=d.installation_case_id AND next_d.normalized_number_sha256=d.normalized_number_sha256 AND next_d.revision>d.revision) ORDER BY d.id";
    }
}
