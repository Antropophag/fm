<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;

use FMonitor2\InspectionEvidence\MariaDbLegacyChecklistSync;
use yii\db\Connection;

/** A digest of live evidence, not a revision counter. Only for a consistent display snapshot. */
final class MariaDbOtizHistoryFingerprint
{
    // Bump when the admission algorithm, evidence format or interpretation changes.
    private const VERSION = 'native-display-1';

    public function __construct(private Connection $db, private string $prefix) {}

    /** @param array<int,int> $cases object => case, after validating links, templates and originals */
    public function keys(array $cases, array $proofs): array
    {
        if (!$cases) return [];
        $fields = [
            'o.id', 'o.accepted_revision', 'o.client_operation_id', 'o.item_id', 'o.operation_type',
            'o.server_received_at', 'o.template_snapshot_id', 'o.template_snapshot_version',
            'o.template_content_sha256', 'i.client_operation_id', 'i.installer_tab_id',
            'i.assignment_source', 'o.payload_json',
        ];
        // Binary length framing distinguishes NULL, empty strings, delimiters and arbitrary JSON bytes.
        // All text columns are utf8mb4. Keep their original octets and convert the
        // combined tuple to binary once, not every scalar twice per joined row.
        $parts = array_map(static fn(string $f): string =>
            "COALESCE(CONCAT(OCTET_LENGTH($f), ':', $f), '-')", $fields);
        $tuple = "CONCAT(BINARY '',".implode(',', $parts).')';
        $where = MariaDbOtizDisplayEvidence::operationFilter($cases);
        // Fixed-width row hashes make group_concat_max_len truncation (or a NULL hash) a miss.
        // A missing attribution is a row too; any reconstruction requires the live payment proof.
        $rows = $this->db->createCommand("SELECT o.installation_case_id case_id, COUNT(*) n,
                GROUP_CONCAT(UNHEX(SHA2($tuple,256)) ORDER BY o.id,i.installer_tab_id SEPARATOR '') packed
            FROM `{$this->prefix}fm2_checklist_operations` o
            LEFT JOIN `{$this->prefix}fm2_checklist_operation_installers` i ON i.client_operation_id=o.client_operation_id
            WHERE $where GROUP BY o.installation_case_id
            HAVING SUM(IF(i.assignment_source='payroll_historical_reconstruction',1,0))=0
            AND OCTET_LENGTH(packed)=32*n", [':device'=>MariaDbLegacyChecklistSync::DEVICE_ID])->queryAll();
        $history = [];
        foreach ($rows as $row) {
            if (strlen($row['packed']) === 32 * (int)$row['n']) {
                $history[$row['case_id']] = hash('sha256', $row['packed']);
            }
        }
        $keys = [];
        foreach ($cases as $object => $case) {
            $digest = $history[$case] ?? null;
            if (!is_string($digest) || strlen($digest) !== 64) continue;
            $proof = $proofs[$object];
            // prepare() has checked actual template bytes against content_sha256 and each
            // original against its application. Never serialize the mutable parser or raw documents.
            unset($proof['template']['template'], $proof['defined']);
            $keys[$object] = hash('sha256', serialize([
                self::VERSION, PHP_VERSION_ID, date_default_timezone_get(), $this->db->dsn, $this->prefix,
                $object, $proof, $digest,
            ]));
        }
        return $keys;
    }
}
