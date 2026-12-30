<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

/** Persists an authorized upload against an existing prepared order. */
final readonly class MariaDbPreparedOriginalRegistration
{
    public function __construct(
        private \mysqli $db,
        private string $prefix,
        private string $artifactRoot,
    ) {
        MariaDbSchemaInspector::validateTablePrefix($prefix);
    }

    /** @return array{status: 'registered'|'rejected', reasonCode: ?string} */
    public function apply(int $objectId, int $version, string $bytes, int $actorId, string $now): array
    {
        $db = $this->db;
        $prefix = $this->prefix;
        $db->begin_transaction();
        try {
            $query = $db->prepare("SELECT c.id case_id,c.lock_version,o.id order_id,o.status
                FROM `{$prefix}fm2_installation_cases` c
                JOIN `{$prefix}fm2_assignment_orders` o ON o.installation_case_id=c.id AND o.version_no=?
                WHERE c.legacy_installation_object_id=? LIMIT 2 FOR UPDATE");
            $query->execute([$version, $objectId]);
            $rows = $query->get_result()->fetch_all(MYSQLI_ASSOC);
            if (count($rows) !== 1 || $rows[0]['status'] !== 'prepared') {
                throw new \LogicException('The requested order is not prepared.');
            }
            $reason = InstallationReadiness::reason($db, $prefix, $objectId);
            if ($reason !== null) {
                $db->rollback();
                return ['status' => 'rejected', 'reasonCode' => $reason];
            }

            $stored = (new ContentAddressedArtifactStore($this->artifactRoot))->store($bytes);
            $orderId = (int) $rows[0]['order_id'];
            $caseId = (int) $rows[0]['case_id'];
            $db->prepare("INSERT INTO `{$prefix}fm2_order_artifacts`
                (assignment_order_id,artifact_type,filename,media_type,byte_size,sha256)
                VALUES (?,'signed_original',?,'application/pdf',?,?)")
                ->execute([$orderId, 'Подписанный оригинал.pdf', $stored['size'], $stored['sha256']]);
            $update = $db->prepare("UPDATE `{$prefix}fm2_assignment_orders`
                SET status='registered',registered_at=?,registration_actor_type='user',registration_actor_id=?,registration_source='signed_original'
                WHERE id=? AND status='prepared'");
            $update->execute([$now, $actorId, $orderId]);
            if ($update->affected_rows !== 1) throw new \LogicException('Prepared order changed.');

            $payload = json_encode([
                'assignmentOrderVersion' => $version,
                'signedOriginalSha256' => $stored['sha256'],
                'signedOriginalSize' => $stored['size'],
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $db->prepare("INSERT INTO `{$prefix}fm2_process_events`
                (installation_case_id,event_type,occurred_at,actor_user_id,payload_json)
                VALUES (?,'assignment_order_signed_original_uploaded',?,?,?)")
                ->execute([$caseId, $now, $actorId, $payload]);
            $case = $db->prepare("UPDATE `{$prefix}fm2_installation_cases`
                SET updated_at=?,lock_version=lock_version+1 WHERE id=? AND lock_version=?");
            $case->execute([$now, $caseId, $rows[0]['lock_version']]);
            if ($case->affected_rows !== 1) throw new \LogicException('Installation case changed.');
            $db->commit();
            return ['status' => 'registered', 'reasonCode' => null];
        } catch (\Throwable $error) {
            $db->rollback();
            throw $error;
        }
    }
}
