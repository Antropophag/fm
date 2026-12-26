<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;
use DateTimeImmutable;
use DateTimeZone;
use mysqli;
use FMonitor2\InstallationProcess\MariaDbContractNormReader;

final class MariaDbNativePremiumInputs
{
    use MariaDbNativePremiumInputsEvidence;
    use MariaDbNativePremiumInputsProgress;
    use MariaDbNativePremiumInputsValues;
    use MariaDbNativePremiumInputsDocumentary;
    private $clock;
    private ?MariaDbPremiumInputRows $rows = null;
    private string $capturedAt = "";
    public function __construct(
        private mysqli|\yii\db\Connection $db,
        private string $prefix,
        private ?string $legacyPrefix = null,
        ?\Closure $clock = null,
    ) {
        if (
            !preg_match('/^[A-Za-z0-9_]{0,25}$/D', $prefix) ||
            ($legacyPrefix !== null && !preg_match('/^[A-Za-z0-9_]{0,25}$/D', $legacyPrefix))
        ) {
            throw new \InvalidArgumentException();
        }
        $this->legacyPrefix ??= $prefix;
        $this->clock =
            $clock ??
            static fn() => new DateTimeImmutable("now", new DateTimeZone("Europe/Moscow"))->format(
                DateTimeImmutable::ATOM,
            );
    }
    public function forDate(string $date, ?array $objectIds = null): array
    {
        if (!$this->date($date)) throw new \DomainException("INVALID_DATE");
        $owned = false;
        try {
            if ($this->db instanceof mysqli) {
                $owned = (int)$this->db->query('SELECT @@in_transaction')->fetch_column() === 0;
                if ($owned) {
                    $this->db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                    $this->db->query('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
                }
            } elseif (!$this->db->getMasterPdo()->inTransaction()) {
                // Direct Yii callers receive the same stable read ownership as mysqli.
                $this->db->createCommand('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ')->execute();
                $this->db->createCommand('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY')->execute();
                $owned = true;
            }
            $this->capturedAt = ($this->clock)();
            $this->rows = new MariaDbPremiumInputRows($this->db,$this->prefix);
            $this->rows->load($this->legacyPrefix,$date,$this->capturedAt,$objectIds);
            return array_map(fn($r) => $this->row($r,$date,$this->capturedAt),$this->rows->base);
        } finally {
            $this->rows = null;
            $this->capturedAt = '';
            if ($owned) {
                if ($this->db instanceof mysqli) $this->db->rollback();
                elseif ($this->db->getMasterPdo()->inTransaction()) $this->db->getMasterPdo()->rollBack();
            }
        }
    }
    private function row(array $b, string $date, string $at): array
    {
        $case = (int) $b["case_id"];
        $object = (int) $b["object_id"];
        $issues = [];
        $contractStart=(string)($b['workdatestart']??'');$contractFinish=(string)($b['plan_finish_date']??'');$actualStart=(string)($b['actual_start_date']??'');$period=null;
        $original = null;
        try{if(!$this->rows->normsAvailable)throw new \RuntimeException('CONTRACT_NORM_UNAVAILABLE');$fact=MariaDbContractNormReader::fromRows($this->rows->norms[$object]??[],$object);if($fact===null)throw new \DomainException('CONTRACT_NORM_MISSING');$norm=$fact['days'];$allowance=ContractualReplacementPeriod::allowanceFinish($actualStart,$norm);$period=['contractStartDate'=>$contractStart,'contractFinishDate'=>$contractFinish,'normDays'=>$norm,'actualStartDate'=>$actualStart,'allowanceFinishDate'=>$allowance,'revision'=>$fact['revision'],'eventId'=>$fact['eventId'],'contractNumber'=>$fact['contractNumber'],'sourceSha256'=>$fact['sourceSha256'],'sourceRow'=>$fact['sourceRow']];
            $c = ['objectId'=>$object]+$period;
            $original = [
                "value" => $allowance,
                "capturedAt" => $at,
                "source" => $this->source("Договорный норматив AP от фактического начала", "fm2_process_events/{$fact['eventId']};fm2_installation_cases/$case/actual_start_date", $c),
            ];
        }catch(\DomainException $e){
            $this->issue($issues, $e->getMessage()==='CONTRACT_NORM_MISSING'?"CONTRACT_NORM_MISSING":"CONTRACT_NORM_INVALID");
        }catch(\Throwable){
            $this->issue($issues, "CONTRACT_NORM_INVALID");
        }
        $certificate = $this->certificate($case, $issues);
        $reclamations = $this->reclamations($case, $issues);
        $deadlineAllowance = null;
        if ($original !== null && $reclamations !== null) {
            try {
                $deadlineAllowance = ReclamationDeadline::resolve($original['value'], $certificate, $reclamations);
            } catch (\InvalidArgumentException|\DomainException) {
                $this->issue($issues, 'DEADLINE_EVIDENCE_INVALID');
            }
        }
        $completion = $this->completion($case, $issues);
        $fact = static fn($v, $d, $s) => ['value'=>$v, 'effectiveDate'=>$d, 'source'=>$s];
        // Capture date validity before composition, progress and financial diagnostics.
        $deadlineOperands = $issues === [] ? [
            'reportDate' => $fact($date, $date, $this->source('Выбранная отчётная дата', 'otiz/report-date/'.$date, ['reportDate'=>$date])),
            'deadlineDate' => $fact($deadlineAllowance['effectiveDeadline'], $certificate['certificateDate'] ?? substr($at, 0, 10), $deadlineAllowance['source']),
            'completionDate' => $fact($completion['date'], $completion['date'] ?? $date, $completion['evidence']['source']),
        ] : null;
        [$composition, $assignments] = $this->composition($case, $object, $date, $issues);
        [$progress, $progressProof, $contrib] = $this->progress($case, $date, $issues);
        $finance = $this->finance($object, $issues);
        $team = $this->team($contrib, $progressProof['works'], $issues);
        $deadline = $deadlineAllowance['effectiveDeadline'] ?? null;
        $pto = $completion["date"];
        $operands = null;
        if ($issues === []) {
            $fs = [
                "label" => $finance["label"],
                "locator" => $finance["locator"],
                "contentSha256" => $finance["sha"],
            ];
            $operands = [
                "reportDate" => $deadlineOperands['reportDate'],
                "premiumCents" => $fact($finance["premium"], $finance["date"], $fs),
                "shaftBp" => $fact($finance["shaft"], $finance["date"], $fs),
                "progressBp" => $fact($progress, $date, $progressProof["source"]),
                "deadlineDate" => $deadlineOperands['deadlineDate'],
                "completionDate" => $deadlineOperands['completionDate'],
            ];
        }
        return [
            "id" => $object,
            "caseId" => $case,
            "reg" => (string) $b["regnumber"],
            "address" => (string) $b["address"],
            "progress" => $progress,
            "deadline" => $deadline,
            "pto" => $pto,
            "premium" => (int) ($finance["premium"] ?? 0),
            "shaft" => (int) ($finance["shaft"] ?? 0),
            "team" => $team,
            "issues" => $issues,
            "operands" => $operands,
            "deadlineOperands" => $deadlineOperands,
            "sourceEvidence" => [
                "capturedAt" => $at,
                "originalDeadline" => $original,
                "contractualPeriod" => $period,
                "certificate" => $certificate,
                "reclamations" => $reclamations,
                "deadlineAllowance" => $deadlineAllowance,
                "completion" => $completion["evidence"],
                "composition" => $composition,
                "assignmentsByTab" => $assignments,
                "progress" => $progressProof,
            ],
        ];
    }
}
