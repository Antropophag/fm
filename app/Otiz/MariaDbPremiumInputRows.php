<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;

use FMonitor2\InstallationProcess\EquipmentReclamationSchemaMigration;
use FMonitor2\InstallationProcess\MariaDbEquipmentReclamations;
use FMonitor2\InstallationProcess\MariaDbEffectiveObjectDetails;
use FMonitor2\DeadlineTransferCertificate\MariaDbDeadlineTransferCertificates;

/** Per-capture domain rows; all IN lists are bounded and rows retain their SQL order. */
final class MariaDbPremiumInputRows
{
    public array $base = [];
    public array $norms = [];
    public bool $normsAvailable = true;
    public array $applications = [];
    public array $assignmentStarts = [];
    public array $completion = [];
    public array $corrections = [];
    public array $templates = [];
    public array $operations = [];
    public array $attributions = [];
    public array $details = [];
    public array $edits = [];
    private array $certificateRoots = [];
    private array $certificateRevisions = [];
    private array $certificateBytes = [];
    private array $reclamations = [];
    private array $decisions = [];
    private bool $reclamationsReady = false;

    public function __construct(private \mysqli|\yii\db\Connection $db, private string $prefix) {}

    public function query(string $sql, array $params = []): array
    {
        if ($this->db instanceof \mysqli) {
            $q = $this->db->prepare($sql);
            try { $q->execute($params); return $q->get_result()->fetch_all(MYSQLI_ASSOC); }
            finally { $q->close(); }
        }
        $parameters = [];
        foreach ($params as $i => $value) $parameters[$i + 1] = $value;
        // Yii also uses the read connection to quote parameters for SQL logging.
        return $this->db->useMaster(static function(\yii\db\Connection $db) use ($sql, $parameters): array {
            $command = $db->createCommand($sql, $parameters)->noCache();
            // Raw/borrowed PDO transactions are not necessarily registered with Yii.
            $command->prepare(false);
            return $command->queryAll();
        });
    }

    public function batches(string $sql, array $ids, array $tail = []): array
    {
        $rows = [];
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
            $query = str_replace('{ids}', implode(',', array_fill(0, count($chunk), '?')), $sql);
            array_push($rows, ...$this->query($query, array_merge($chunk, $tail)));
        }
        return $rows;
    }

    public static function group(array $rows, string $key, ?string $remove = null): array
    {
        $out = [];
        foreach ($rows as $row) {
            $id = $row[$key];
            if ($remove !== null) unset($row[$remove]);
            $out[$id][] = $row;
        }
        return $out;
    }

    public function load(string $legacyPrefix, string $date, string $at, ?array $objectIds): void
    {
        $p = $this->prefix; $l = $legacyPrefix;
        $regnumber = MariaDbEffectiveObjectDetails::sqlValue('regnumber', 'l.regnumber');
        $address = MariaDbEffectiveObjectDetails::sqlValue('address', 'l.ordadr_address');
        $sql = "SELECT c.id case_id,c.legacy_installation_object_id object_id,c.actual_start_date,
                       {$regnumber} regnumber,{$address} address,l.workdatestart,l.plan_finish_date
                FROM `{$p}fm2_installation_cases` c
                LEFT JOIN `{$p}fm2_migration_classification_provenance` m ON m.output_kind='operational_case' AND m.output_id=c.id AND m.legacy_object_id=c.legacy_installation_object_id
                JOIN `{$l}fm_maintable` l ON l.id=c.legacy_installation_object_id
                LEFT JOIN `{$p}fm2_object_detail_edits` e ON e.object_id=l.id WHERE ";
        $where = "c.process_state IN('working','completed') AND c.actual_start_date<=? AND (m.category='native_candidate' OR m.category IS NULL) ORDER BY c.legacy_installation_object_id";
        $this->base = $objectIds === null ? $this->query($sql.$where, [$date]) : $this->batches($sql.'c.legacy_installation_object_id IN({ids}) AND '.$where, $objectIds, [$date]);
        usort($this->base, static fn(array $a,array $b):int => (int)$a['object_id'] <=> (int)$b['object_id']);
        if (!$this->base) return;
        $cases = array_column($this->base, 'case_id'); $objects = array_column($this->base, 'object_id');
        try {
        $this->norms = self::group($this->batches("SELECT e.id,e.actor_user_id,e.occurred_at,e.payload_json,c.legacy_installation_object_id FROM `{$p}fm2_process_events` e JOIN `{$p}fm2_installation_cases` c ON c.id=e.installation_case_id WHERE c.legacy_installation_object_id IN({ids}) AND BINARY e.event_type='contract_norm_recorded' ORDER BY e.id", $objects), 'legacy_installation_object_id');
        } catch (\Throwable) { $this->normsAvailable = false; }
        $restored = \FMonitor2\AssignmentOrderOriginal\MariaDbRestoredOrderNumber::expression($p, 'v');
        $this->applications = self::group($this->batches("SELECT a.*,{$restored} restored_number
            FROM `{$p}fm2_assignment_order_applications` a
            LEFT JOIN `{$p}fm2_assignment_order_original_revisions` v ON v.revision_id=a.original_revision_id
            WHERE a.installation_case_id IN({ids}) ORDER BY a.application_sequence DESC", $cases), 'installation_case_id');
        $this->assignmentStarts = self::group($this->batches("SELECT v.revision_id,v.pdf_sha256 AS original_pdf_sha256,v.byte_size AS original_byte_size,v.document_date AS original_document_date,s.* FROM `{$p}fm2_assignment_order_original_starts` s JOIN `{$p}fm2_assignment_order_original_revisions` v ON v.request_id=s.request_id WHERE s.installation_case_id IN({ids}) ORDER BY v.revision_id", $cases), 'revision_id');
        $this->completion = self::group($this->batches("SELECT * FROM `{$p}fm2_pilot_completion_facts` WHERE installation_case_id IN({ids}) ORDER BY id", $cases), 'installation_case_id');
        $this->corrections = self::group($this->batches("SELECT c.*,f.installation_case_id capture_case_id FROM `{$p}fm2_pilot_completion_fact_corrections`c JOIN `{$p}fm2_pilot_completion_facts`f ON f.id=c.root_fact_id WHERE f.installation_case_id IN({ids}) ORDER BY c.root_fact_id,c.version_no,c.id", $cases), 'capture_case_id', 'capture_case_id');
        $this->templates = self::group($this->batches("SELECT t.*,a.subject_id capture_case_id FROM `{$p}fm2_checklist_template_associations`a JOIN `{$p}fm2_checklist_template_snapshots`t ON t.id=a.template_snapshot_id WHERE a.subject_kind='operational_case' AND a.subject_id IN({ids}) AND a.template_snapshot_version=t.snapshot_version AND a.template_content_sha256=t.content_sha256", array_map('strval',$cases)), 'capture_case_id', 'capture_case_id');
        $ops = $this->batches("SELECT * FROM `{$p}fm2_checklist_operations` WHERE installation_case_id IN({ids}) AND NOT (actor_user_id=0 AND device_installation_id=?) AND operation_type IN('item_completed','item_installers_changed','completion_retracted') AND LEFT(device_time,10)<=? AND LEFT(server_received_at,10)<=? ORDER BY accepted_revision,id", $cases, [\FMonitor2\InspectionEvidence\MariaDbLegacyChecklistSync::DEVICE_ID,$date,substr($at,0,10)]);
        $this->operations = self::group($ops, 'installation_case_id');
        $attrs = $this->batches("SELECT * FROM `{$p}fm2_checklist_operation_installers` WHERE client_operation_id IN({ids}) ORDER BY BINARY client_operation_id,installer_tab_id", array_column($ops,'client_operation_id'));
        // Across operation-ID chunks the complete per-case order must remain identical.
        usort($attrs, static fn(array $a,array $b):int => strcmp($a['client_operation_id'],$b['client_operation_id']));
        $caseByOperation = array_column($ops,'installation_case_id','client_operation_id');
        foreach ($attrs as $row) $this->attributions[$caseByOperation[$row['client_operation_id']]][] = $row;
        $this->details = self::group($this->batches("SELECT * FROM `{$p}fm2_pilot_object_details` WHERE object_id IN({ids})", $objects), 'object_id');
        $this->edits = self::group($this->batches("SELECT revision,values_json,updated_at_utc,object_id FROM `{$p}fm2_object_detail_edits` WHERE object_id IN({ids}) ORDER BY revision DESC", $objects), 'object_id');
        $this->loadDeadlines($cases);
    }

    /** Read current transfer certificates and reclamations without loading financial facts. */
    public function loadDeadlines(array $cases): void
    {
        $p = $this->prefix;
        $this->certificateBytes = $this->reclamations = [];
        $this->certificateRoots = self::group($this->batches("SELECT * FROM `{$p}fm2_deadline_certificate_roots` WHERE installation_case_id IN({ids})", $cases), 'installation_case_id');
        $revisions = $this->batches("SELECT * FROM `{$p}fm2_deadline_certificate_revisions` WHERE installation_case_id IN({ids}) ORDER BY revision_number", array_keys($this->certificateRoots));
        $this->certificateRevisions = self::group($revisions, 'installation_case_id');
        // Validate bytes without retaining every PDF in the in-memory capture.
        foreach ($revisions as $revision) {
            // One document at a time bounds blob buffering by the existing PDF size limit.
            $chunks = $this->query("SELECT chunk_no,bytes FROM `{$p}fm2_deadline_certificate_pdf_chunks` WHERE revision_id=? ORDER BY chunk_no", [$revision['id']]);
            $hash=hash_init('sha256');$size=0;$next=0;$valid=true;
            foreach ($chunks as $chunk) {
                $valid=$valid && (int)$chunk['chunk_no']===$next++;
                $size+=strlen($chunk['bytes']);hash_update($hash,$chunk['bytes']);
            }
            $this->certificateBytes[$revision['id']]=['size'=>$size,'hash'=>hash_final($hash),'valid'=>$valid];
            unset($chunks);
        }
        $this->reclamationsReady = EquipmentReclamationSchemaMigration::compatibleUsing($this->query(...), $p)
            && \FMonitor2\InstallationProcess\OsTicketSchemaMigration::compatibleUsing($this->query(...), $p);
        $this->decisions = $this->reclamationsReady ? self::group($this->batches(MariaDbEquipmentReclamations::decisionQuery($p,'{ids}'), $cases), 'installation_case_id') : [];
        if ($this->reclamationsReady) $this->reclamations = self::group($this->batches("SELECT * FROM `{$p}fm2_equipment_reclamations` WHERE installation_case_id IN({ids}) ORDER BY id", $cases), 'installation_case_id');
    }

    public function certificate(int $case): ?array
    {
        return MariaDbDeadlineTransferCertificates::evidenceFromRows($this->certificateRoots[$case][0]??null, $this->certificateRevisions[$case]??[], function(array $r):bool {
            $bytes = $this->certificateBytes[$r['id']]??['size'=>0,'hash'=>hash('sha256',''),'valid'=>true];
            return $bytes['valid'] && $bytes['size'] === $r['byteSize'] && hash_equals($r['pdfSha256'],$bytes['hash']);
        });
    }

    public function reclamations(int $case): array
    {
        if (!$this->reclamationsReady) throw new \DomainException('STORAGE_UNAVAILABLE');
        return MariaDbEquipmentReclamations::evidenceFromRows($case,$this->reclamations[$case]??[],$this->decisions[$case]??[]);
    }
}
