<?php
declare(strict_types=1);

namespace FMonitor2\InspectionEvidence;

/** Applies legacy item states to existing working cases through the checklist journal. */
final readonly class MariaDbLegacyChecklistSync
{
    private string $mirrorPrefix;
    public const DEVICE_ID = '179a5587-9321-434f-af05-62784591da33';

    private const EFFECTIVE_REGISTRATION = <<<'SQL'
        CASE
            WHEN JSON_TYPE(JSON_EXTRACT(e.values_json, '$.regnumber')) = 'NULL' THEN NULL
            WHEN JSON_CONTAINS_PATH(e.values_json, 'one', '$.regnumber')
                THEN JSON_UNQUOTE(JSON_EXTRACT(e.values_json, '$.regnumber'))
            ELSE m.regnumber
        END
        SQL;

    public function __construct(
        private \mysqli $native,
        private \mysqli $legacy,
        private string $processPrefix,
        private string $legacyPrefix = 'fm_',
        ?string $mirrorPrefix = null,
    ) {
        $this->mirrorPrefix = $mirrorPrefix ?? $processPrefix;
        foreach ([$processPrefix, $legacyPrefix, $this->mirrorPrefix] as $prefix) {
            if (preg_match('/^[A-Za-z0-9_]{0,25}$/D', $prefix) !== 1) {
                throw new \InvalidArgumentException('Invalid checklist prefix.');
            }
        }
    }

    public static function lockName(string $database, string $processPrefix): string
    {
        return 'legacy-checklist-'.substr(hash('sha256', $database."\0".$processPrefix), 0, 40);
    }

    public function sync(string $observedAtUtc): array
    {
        $utc = new \DateTimeZone('UTC');
        $format = 'Y-m-d\TH:i:s.u\Z';
        $observed = \DateTimeImmutable::createFromFormat('!'.$format, $observedAtUtc, $utc);
        if ($observed === false || $observed->format($format) !== $observedAtUtc) {
            throw new \InvalidArgumentException('Invalid checklist observation instant.');
        }

        $database = $this->native->query('SELECT DATABASE()')->fetch_column();
        $lockName = self::lockName($database, $this->processPrefix);
        $locked = $this->query('SELECT GET_LOCK(?,0)', [$lockName])->fetch_column();
        if ((string)$locked === '0') {
            return ['outcome'=>'busy'];
        }
        if ((string)$locked !== '1') {
            throw new \RuntimeException('Legacy checklist lock unavailable.');
        }

        try {
            $result = ['outcome'=>'applied', 'completed'=>0, 'retracted'=>0];
            $moscow = new \DateTimeZone('Europe/Moscow');
            $cutoff = $observed->setTimezone($moscow)->format('Y-m-d H:i:s');
            [$cases, $events] = $this->readSourceSnapshot($cutoff);
            foreach ($cases as $case) {
                $sourceObject = $case['sourceObjectId'];
                if (isset($events[$sourceObject])) {
                    $this->applyCase($case, $events[$sourceObject], $observedAtUtc, $moscow, $utc, $format, $result);
                }
            }

            return $result;
        } finally {
            $this->query('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    private function readSourceSnapshot(string $cutoff): array
    {
        if ((int)$this->legacy->query('SELECT @@in_transaction')->fetch_column() !== 0) {
            throw new \LogicException('Legacy checklist source connection must be idle.');
        }
        $this->legacy->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->legacy->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT);
        try {
            $cases = $this->mappedCases();
            $events = [];
            foreach (array_chunk(array_column($cases, 'sourceObjectId'), 250) as $objects) {
                $events += $this->sourceEvents($objects, $cutoff);
            }
            return [$cases, $events];
        } finally {
            $this->legacy->rollback();
        }
    }

    private function mappedCases(): array
    {
        $registry = $this->targetRegistry();
        $effective = self::EFFECTIVE_REGISTRATION;
        $cases = $this->query(
            "SELECT c.id,c.actual_start_date,c.legacy_installation_object_id,{$effective} regnumber
             FROM {$this->table('installation_cases')} c
             JOIN ({$registry}) ON m.id=c.legacy_installation_object_id WHERE c.process_state='working'",
            [],
        )->fetch_all(MYSQLI_ASSOC);
        if ($cases === []) {
            return [];
        }

        $target = $this->registrationIndex($this->native, "SELECT m.id,{$effective} regnumber FROM {$registry}");
        $source = $this->registrationIndex($this->legacy, "SELECT id,regnumber FROM `{$this->legacyPrefix}maintable`");
        $mapped = [];
        foreach ($cases as $case) {
            $registration = self::registration($case['regnumber']);
            $sourceId = $source[$registration] ?? null;
            if ($registration === '' || $sourceId === null
                || ($target[$registration] ?? null) !== (int)$case['legacy_installation_object_id']
                || !self::validStart($case['actual_start_date'])) {
                continue;
            }
            $mapped[] = $case + ['sourceObjectId'=>$sourceId, 'registration'=>$registration];
        }

        return $mapped;
    }

    private function registrationIndex(\mysqli $db, string $sql): array
    {
        $rows = $db->query($sql, MYSQLI_USE_RESULT);
        $index = [];
        foreach ($rows as $row) {
            $registration = self::registration($row['regnumber']);
            if ($registration !== '') {
                $index[$registration] = array_key_exists($registration, $index) ? null : (int)$row['id'];
            }
        }
        $rows->free();

        return $index;
    }

    private static function registration(?string $value): string
    {
        return mb_strtolower(trim((string)$value), 'UTF-8');
    }

    private function targetRegistrationStillUnique(int $object, string $registration): bool
    {
        // The native mirror has no index for the normalized identity. Use a
        // consistent read here to avoid locking unrelated lift records.
        $effective = self::EFFECTIVE_REGISTRATION;
        $rows = $this->query(
            "SELECT {$effective} regnumber FROM {$this->targetRegistry()} WHERE m.id<>?",
            [$object],
        );
        foreach ($rows as $row) {
            if (self::registration($row['regnumber']) === $registration) {
                return false;
            }
        }

        return true;
    }

    private static function validStart(?string $date): bool
    {
        if ($date === null) {
            return false;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('Europe/Moscow'));
        return $parsed !== false && $parsed->format('Y-m-d') === $date && substr($date, 0, 4) !== '0000';
    }

    private function targetRegistry(): string
    {
        return "`{$this->mirrorPrefix}fm_maintable` m LEFT JOIN {$this->table('object_detail_edits')} e ON e.object_id=m.id";
    }

    private function sourceEvents(array $objects, string $cutoff): array
    {
        $source = "`{$this->legacyPrefix}install_checklists_values_log`";
        $ids = implode(',', $objects);
        // A prepared statement with bound output streams the journal in source
        // order. Keep the latest value even when it fails validation later.
        $statement = $this->legacy->prepare(
            "SELECT id,value_id,checklist_id,`value`,ctime FROM {$source}
             WHERE value_id IN ({$ids}) AND checklist_id BETWEEN 1 AND 41 AND ctime<=?
             ORDER BY value_id,checklist_id,ctime,id"
        );
        $statement->execute([$cutoff]);
        $statement->bind_result($id, $object, $item, $value, $occurredAt);
        $events = [];
        while ($statement->fetch() === true) {
            $events[(int)$object][(int)$item] = ['id'=>$id, 'value'=>$value, 'ctime'=>$occurredAt];
        }
        $statement->close();

        return $events;
    }

    private function applyCase(
        array $mapping,
        array $events,
        string $now,
        \DateTimeZone $moscow,
        \DateTimeZone $utc,
        string $format,
        array &$result,
    ): void {
        $caseId = (int)$mapping['id'];
        $object = (int)$mapping['legacy_installation_object_id'];
        $this->native->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $this->native->begin_transaction();
        try {
            $case = $this->query(
                "SELECT process_state,legacy_installation_object_id,actual_start_date
                 FROM {$this->table('installation_cases')} WHERE id=? FOR UPDATE",
                [$caseId],
            )->fetch_assoc();
            if ($case === null || $case['process_state'] !== 'working' || (int)$case['legacy_installation_object_id'] !== $object
                || $case['actual_start_date'] !== $mapping['actual_start_date']) {
                $this->native->rollback();
                return;
            }
            $effective = self::EFFECTIVE_REGISTRATION;
            $target = $this->query(
                "SELECT {$effective} regnumber FROM {$this->targetRegistry()} WHERE m.id=? FOR UPDATE",
                [$object],
            )->fetch_assoc();
            if ($target === null || self::registration($target['regnumber']) !== $mapping['registration']) {
                $this->native->rollback();
                return;
            }

            // Native completion commands always lock the revision. Read history
            // only after acquiring that lock, including when a native write waited.
            $revisions = $this->table('checklist_revisions');
            $revision = (int)($this->query("SELECT revision_no FROM {$revisions} WHERE installation_case_id=? FOR UPDATE", [$caseId])->fetch_column() ?? 0);
            $start = $revision;
            $template = $this->template($caseId);
            if ($template === null) {
                $this->native->rollback();
                return;
            }
            $operations = $this->table('checklist_operations');
            $history = $this->query(
                "SELECT client_operation_id,device_installation_id,operation_type,item_id,actor_user_id,payload_json
                 FROM {$operations} WHERE installation_case_id=?
                 AND operation_type IN ('item_completed','completion_retracted','item_installers_changed')
                 ORDER BY accepted_revision,id",
                [$caseId],
            );
            $protected = $imported = [];
            foreach ($history as $row) {
                $item = (int)$row['item_id'];
                if ((int)$row['actor_user_id'] === 0 && $row['device_installation_id'] === self::DEVICE_ID) {
                    $imported[$item] = $row;
                } else {
                    $protected[$item] = true;
                }
            }

            $atomic = MariaDbInspectionAppend::enabled();
            ksort($events, SORT_NUMERIC);
            foreach ($events as $item => $event) {
                $section = $template['sections'][$item] ?? null;
                if ($section === null || isset($protected[$item]) || !in_array((string)$event['value'], ['0','1'], true)) {
                    continue;
                }
                $sourceTime = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $event['ctime'], $moscow);
                if (!$sourceTime || $sourceTime->format('Y-m-d H:i:s') !== $event['ctime'] || (int)$event['id'] <= 0
                    || $sourceTime->format('Y-m-d') < $case['actual_start_date']) {
                    continue;
                }
                $occurredAt = $sourceTime->setTimezone($utc)->format($format);
                $previous = $imported[$item] ?? null;
                $completed = (string)$event['value'] === '1';
                if ($completed === (($previous['operation_type'] ?? null) === 'item_completed')) {
                    continue;
                }
                if ($previous !== null) {
                    $stored = json_decode($previous['payload_json'], true, flags: JSON_THROW_ON_ERROR);
                    if ([$occurredAt, (int)$event['id']] <= [$stored['sourceOccurredAt'], $stored['sourceEventId']]) {
                        continue;
                    }
                }
                $audit = [
                    'source'=>'legacy_fmonitor',
                    'sourceEventId'=>(int)$event['id'],
                    'sourceObjectId'=>$mapping['sourceObjectId'],
                    'sourceOccurredAt'=>$occurredAt,
                ];
                if (!$completed) {
                    $audit['originalClientOperationId'] = $previous['client_operation_id'];
                    $audit['reason'] = 'Legacy checklist item cleared.';
                }
                // Recheck the global identity at the first append decision,
                // after waiting for any concurrent native checklist operation.
                if ($revision === $start && !$this->targetRegistrationStillUnique($object, $mapping['registration'])) {
                    $this->native->rollback();
                    return;
                }
                $this->query(
                    $atomic ? "CALL `{$this->processPrefix}fm2_import_inspection`(?,?,?,?,?,?,0,?,?,?,?,?,?,?,?,'[]')" :
                    "INSERT INTO {$operations}
                     (installation_case_id,client_operation_id,device_installation_id,operation_type,section_id,item_id,
                      actor_user_id,device_time,server_received_at,base_revision,accepted_revision,payload_json,
                      template_snapshot_id,template_snapshot_version,template_content_sha256)
                     VALUES (?,?,?,?,?,?,0,?,?,?,?,?,?,?,?)",
                    [
                        $caseId, self::operationId(), self::DEVICE_ID, $completed ? 'item_completed' : 'completion_retracted',
                        $section, $item, $occurredAt, $now, $revision, $revision+1, json_encode($audit, JSON_THROW_ON_ERROR),
                        $template['id'], $template['version'], $template['sha256'],
                    ],
                );
                ++$revision;
                ++$result[$completed ? 'completed' : 'retracted'];
            }
            if (!$atomic && $revision !== $start) {
                $this->query(
                    "INSERT INTO {$revisions}(installation_case_id,revision_no,updated_at) VALUES (?,?,?)
                     ON DUPLICATE KEY UPDATE revision_no=VALUES(revision_no),updated_at=VALUES(updated_at)",
                    [$caseId, $revision, $now],
                );
            }
            $this->native->commit();
        } catch (\Throwable $error) {
            $this->native->rollback();
            throw $error;
        }
    }

    private function template(int $caseId): ?array
    {
        $association = $this->query(
            "SELECT t.id FROM {$this->table('checklist_template_associations')} a
             JOIN {$this->table('checklist_template_snapshots')} t ON t.id=a.template_snapshot_id
             WHERE a.subject_kind='operational_case' AND a.subject_id=?
             AND a.template_snapshot_version=t.snapshot_version AND a.template_content_sha256=t.content_sha256
             AND SHA2(t.payload_json,256)=t.content_sha256",
            [(string)$caseId],
        )->fetch_column();
        if ($association === false || $association === null) {
            return null;
        }
        $id = (int)$association;
        $template = (new MariaDbInspectionTemplateDirectory($this->native, $this->processPrefix))->template($id);
        if ($template === null) {
            return null;
        }

        $sections = [];
        foreach ($template['items'] as $section => $items) {
            foreach ($items as $item) {
                $sections[$item] = array_key_exists($item, $sections) ? null : $section;
            }
        }

        return ['id'=>$id, 'version'=>$template['version'], 'sha256'=>$template['sha256'], 'sections'=>$sections];
    }

    private static function operationId(): string
    {
        $hex = bin2hex(random_bytes(16));
        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-4'.substr($hex, 13, 3)
            .'-'.dechex((hexdec($hex[16]) & 3) | 8).substr($hex, 17, 3).'-'.substr($hex, 20);
    }

    private function query(string $sql, array $parameters): \mysqli_result|bool
    {
        $statement = $this->native->prepare($sql);
        $statement->execute($parameters);
        return $statement->get_result();
    }

    private function table(string $suffix): string
    {
        return "`{$this->processPrefix}fm2_{$suffix}`";
    }
}
