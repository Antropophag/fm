<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;

use FMonitor2\InspectionEvidence\MariaDbLegacyChecklistSync;
use yii\db\Connection;

/** A digest of live evidence, not a revision counter. Only for a consistent display snapshot. */
final class MariaDbOtizHistoryFingerprint
{
    // Bump when the admission algorithm, evidence format or interpretation changes.
    private const VERSION = 'native-display-2';

    public function __construct(private Connection $db, private string $prefix) {}

    /** @param array<int,int> $cases object => case, after validating links, templates and originals */
    public function keys(array $cases, array $proofs): array
    {
        if (!$cases) return [];
        // Unsigned integers end in ':'. Text starts with its octet length and ':'.
        // '-' stands for NULL (including a missing LEFT JOIN row). The final JSON
        // consumes the rest of the row hash input, so it needs no copying into a frame.
        $tuple = "CONCAT(BINARY '',o.id,':',o.accepted_revision,':',
            OCTET_LENGTH(o.client_operation_id),':',o.client_operation_id,
            IFNULL(o.item_id,'-'),':',OCTET_LENGTH(o.operation_type),':',o.operation_type,
            OCTET_LENGTH(o.server_received_at),':',o.server_received_at,
            IFNULL(o.template_snapshot_id,'-'),':',
            IFNULL(CONCAT(OCTET_LENGTH(o.template_snapshot_version),':',o.template_snapshot_version),'-'),
            IFNULL(CONCAT(OCTET_LENGTH(o.template_content_sha256),':',o.template_content_sha256),'-'),
            IFNULL(CONCAT(OCTET_LENGTH(i.client_operation_id),':',i.client_operation_id,
                i.installer_tab_id,':',OCTET_LENGTH(i.assignment_source),':',i.assignment_source),'-'),
            o.payload_json)";
        $where = MariaDbOtizDisplayEvidence::operationFilter($cases);
        // Fixed-width row hashes make group_concat_max_len truncation (or a NULL hash) a miss.
        // A missing attribution is a row too; any reconstruction requires the live payment proof.
        $rows = $this->db->createCommand("SELECT case_id,SHA2(packed,256) digest FROM (
            SELECT o.installation_case_id case_id, COUNT(*) n,
                GROUP_CONCAT(UNHEX(SHA2($tuple,256)) ORDER BY o.id,i.installer_tab_id SEPARATOR '') packed
            FROM `{$this->prefix}fm2_checklist_operations` o
            LEFT JOIN `{$this->prefix}fm2_checklist_operation_installers` i ON i.client_operation_id=o.client_operation_id
            WHERE $where GROUP BY o.installation_case_id
            HAVING SUM(IF(i.assignment_source='payroll_historical_reconstruction',1,0))=0
            AND OCTET_LENGTH(packed)=32*n
        ) verified_history", [':device'=>MariaDbLegacyChecklistSync::DEVICE_ID])->queryAll();
        $history = array_column($rows, 'digest', 'case_id');
        return $this->bind($cases, $proofs, $history);
    }

    public function assertSource(OtizHistoryEpoch $epoch): void
    {
        if (!$this->db->pdo->inTransaction()) throw new \RuntimeException('OTIZ_HISTORY_CAPTURE_REQUIRED');
        $marker = $this->db->createCommand("SELECT singleton,LOWER(HEX(generation)) AS epoch
            FROM `{$this->prefix}fm2_checklist_generation` LIMIT 2")->queryAll();
        if (count($marker)!==1 || (int)$marker[0]['singleton']!==1 || $marker[0]['epoch']!==$epoch->generation) {
            throw new \RuntimeException('OTIZ_HISTORY_SOURCE_MISMATCH');
        }
    }

    public function versioned(array $cases, array $proofs, OtizHistoryEpoch $epoch): array
    {
        $this->assertSource($epoch);
        $ids = implode(',',array_map('intval',$cases));
        $rows = $this->db->createCommand("SELECT installation_case_id,history_version
            FROM `{$this->prefix}fm2_checklist_revisions` WHERE installation_case_id IN ($ids)
            AND history_version IS NOT NULL")->queryAll();
        $history = [];
        foreach ($rows as $row) {
            $history[$row['installation_case_id']] = hash('sha256',$epoch->domain().$row['history_version']);
        }
        return $this->bind($cases, $proofs, $history);
    }

    private function bind(array $cases, array $proofs, array $history): array
    {
        $keys = [];
        foreach ($cases as $object => $case) {
            $digest = $history[$case] ?? null;
            if (!is_string($digest) || strlen($digest) !== 64) continue;
            $proof = $proofs[$object];
            // prepare() has checked actual template bytes against content_sha256 and each
            // original against its application. Never serialize the mutable parser or raw documents.
            unset($proof['template']['template'], $proof['defined']);
            $bytes = serialize([
                self::VERSION, PHP_VERSION_ID, date_default_timezone_get(), $this->db->dsn, $this->prefix,
                $object, $proof, $digest,
            ]);
            $key = function_exists('openssl_digest') ? openssl_digest($bytes, 'sha256') : hash('sha256', $bytes);
            if (is_string($key) && strlen($key) === 64) $keys[$object] = $key;
        }
        return $keys;
    }
}
