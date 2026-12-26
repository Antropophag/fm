<?php
declare(strict_types=1);
namespace FMonitor2\AssignmentOrderOriginal;

/** Attach reviewed external references to imported originals, never replay the upload/opening. */
final readonly class MariaDbRestoreHistoricalOrderNumbers
{
    public function __construct(private \mysqli $db, private string $prefix = '')
    {
        if (!preg_match('/^[A-Za-z0-9_]{0,25}$/D', $prefix)) throw new \InvalidArgumentException('Invalid table prefix');
    }

    /** Each reviewed row binds one application, its immutable PDF, and the signed page used for transcription. */
    public function restore(int $actor, array $rows, bool $dryRun = true): array
    {
        if ($actor < 1 || !$rows || !array_is_list($rows) || count($rows) > 500) throw new \InvalidArgumentException('Invalid batch');
        if ((int)$this->db->query('SELECT @@in_transaction')->fetch_column() !== 0) throw new \LogicException('Ambient transaction');
        $p = $this->prefix;
        $batch = hash('sha256', json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $seen = [];
        $documents = [];
        foreach ($rows as $row) {
            self::validate($row);
            $case = $row['installationCaseId'];
            $digest = $row['pdfSha256'];
            $reference = [$row['externalDocumentNumber'], $row['documentDate'], $row['sourceSha256'], $row['signedPage']];
            if (isset($seen[$case]) || ($documents[$digest] ?? $reference) !== $reference) throw new \DomainException('Ambiguous evidence');
            $seen[$case] = $row;
            $documents[$digest] = $reference;
        }
        ksort($seen, SORT_NUMERIC);
        if (!$this->db->begin_transaction()) throw new \RuntimeException('Transaction not started');
        try {
            $this->authorize($actor);
            $existing = 0;
            $pending = [];
            foreach ($seen as $case => $row) {
                $this->verifyBinding($row);
                $query = $this->db->prepare("SELECT payload_json FROM `{$p}fm2_process_events` WHERE installation_case_id=? AND BINARY event_type='order_external_number_restored' AND JSON_UNQUOTE(JSON_EXTRACT(payload_json,'$.originalRevisionId'))=? FOR UPDATE");
                $query->execute([$case, $row['originalRevisionId']]);
                $matches = $query->get_result()->fetch_all(MYSQLI_ASSOC);
                if (!$matches) {
                    $pending[$case] = $row;
                    continue;
                }
                $prior = json_decode($matches[0]['payload_json'], true, 32, JSON_THROW_ON_ERROR);
                if (count($matches) !== 1) throw new \DomainException('Duplicate restoration');
                foreach ($row as $key => $value) {
                    if (($prior[$key] ?? null) !== $value) throw new \DomainException('Conflicting restoration');
                }
                ++$existing;
            }
            if (!$dryRun) {
                $at = gmdate('Y-m-d\TH:i:s\Z');
                $insert = $this->db->prepare("INSERT INTO `{$p}fm2_process_events` (installation_case_id,event_type,occurred_at,actor_user_id,payload_json) VALUES (?,'order_external_number_restored',?,?,?)");
                foreach ($pending as $case => $row) {
                    $payload = json_encode($row + ['batchSha256'=>$batch], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    if (!$insert->execute([$case,$at,$actor,$payload]) || $insert->affected_rows !== 1) throw new \RuntimeException('Event not saved');
                }
            }
            if (!$this->db->commit()) throw new \RuntimeException('Check transaction outcome before retrying');
            return ['batchSha256'=>$batch, 'existing'=>$existing, 'missing'=>count($pending), 'inserted'=>$dryRun ? 0 : count($pending)];
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    private static function validate(array $row): void
    {
        $ids = ['installationCaseId','applicationId','assignmentOrderId','objectId','signedPage'];
        foreach ($ids as $key) {
            if (!is_int($row[$key] ?? null) || $row[$key] < 1) throw new \InvalidArgumentException('Invalid identifier or page');
        }
        if (count($row) !== 10 || !is_string($row['originalRevisionId'] ?? null) || $row['originalRevisionId'] === ''
            || !is_string($row['documentDate'] ?? null) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$row['documentDate'])
            || !is_string($row['externalDocumentNumber'] ?? null) || !preg_match('/^[0-9]{1,12}-Р$/uD',$row['externalDocumentNumber'])) {
            throw new \InvalidArgumentException('Invalid signed order');
        }
        foreach (['pdfSha256','sourceSha256'] as $key) {
            if (!is_string($row[$key] ?? null) || !preg_match('/^[a-f0-9]{64}$/D',$row[$key])) throw new \InvalidArgumentException('Invalid PDF digest');
        }
    }

    private function authorize(int $actor): void
    {
        $p = $this->prefix;
        $q = $this->db->prepare("SELECT u.user_id FROM `{$p}fm2_pilot_users` u
            JOIN `{$p}fm2_pilot_user_roles` ur ON ur.user_id=u.user_id
            JOIN `{$p}fm2_pilot_roles` r ON r.role_id=ur.role_id
            JOIN `{$p}fm2_pilot_role_permissions` rp ON rp.role_id=r.role_id
            WHERE u.user_id=? AND u.status=1 AND BINARY u.activation_state='active' AND r.status=1
              AND BINARY r.code IN ('manager','fkr_operator') AND BINARY rp.permission='assignment_order.original.correct' FOR UPDATE");
        $q->execute([$actor]);
        if (!$q->get_result()->num_rows) throw new \DomainException('Forbidden');
    }

    private function verifyBinding(array $row): void
    {
        $p = $this->prefix;
        $q = $this->db->prepare("SELECT v.request_id FROM `{$p}fm2_installation_cases` c
            JOIN `{$p}fm2_assignment_order_applications` a ON a.installation_case_id=c.id AND a.object_id=c.legacy_installation_object_id
            JOIN `{$p}fm2_assignment_order_original_roots` r ON r.installation_case_id=c.id AND r.assignment_order_id=a.assignment_order_id
              AND r.current_revision_id=a.original_revision_id AND r.composition_sha256=a.composition_sha256 AND r.composition_identity=a.composition_identity
            JOIN `{$p}fm2_assignment_order_original_revisions` v ON v.root_original_id=r.root_original_id AND v.revision_id=r.current_revision_id
              AND v.document_date=a.document_date AND v.revision_number=a.original_revision_number
            WHERE c.id=? AND a.application_id=? AND a.assignment_order_id=? AND a.object_id=? AND BINARY v.revision_id=?
              AND BINARY v.pdf_sha256=? AND a.document_date=? FOR UPDATE");
        $q->execute([$row['installationCaseId'],$row['applicationId'],$row['assignmentOrderId'],$row['objectId'],
            $row['originalRevisionId'],$row['pdfSha256'],$row['documentDate']]);
        $bindings = $q->get_result()->fetch_all(MYSQLI_ASSOC);
        if (count($bindings) !== 1) throw new \DomainException('Original binding mismatch');
        $q = $this->db->prepare("SELECT request_id FROM `{$p}fm2_assignment_order_original_starts` WHERE request_id=? FOR UPDATE");
        $q->execute([$bindings[0]['request_id']]);
        if ($q->get_result()->num_rows) throw new \DomainException('Native upload cannot be reconstructed');
    }
}
