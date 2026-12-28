<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final readonly class MariaDbControlEngineerAssignmentReader
{
    public function __construct(private \mysqli $db, private string $p)
    {
        if (preg_match('/^[A-Za-z0-9_]{0,25}$/D', $p) !== 1) throw new \InvalidArgumentException();
    }

    public function read(int $objectId): array
    {
        if ($objectId < 1) throw new \InvalidArgumentException();
        try {
            return $this->readMany([$objectId])[$objectId];
        } catch (\Throwable) {
            return ['status'=>'unavailable', 'revision'=>null, 'engineer'=>null, 'provenance'=>null];
        }
    }

    /** Keyed by object ID. Invalid history fails the entire page, never a partial assignment list. */
    public function readMany(array $objectIds): array
    {
        $result = [];
        foreach ($objectIds as $id) {
            if (!is_int($id) || $id < 1) throw new \InvalidArgumentException();
            $result[$id] = ['status'=>'not_found', 'revision'=>0, 'engineer'=>null, 'provenance'=>null];
        }
        if (!$result) return [];
        if (!ControlEngineerAssignmentDefinitionSchemaMigration::isCompleteCompatible($this->db, $this->p)) {
            throw new \RuntimeException();
        }

        $signed = MariaDbControlEngineerOrderProjection::applicationId($this->p, 'c.id');
        $cases = $this->rowsForIds("SELECT c.id, c.legacy_installation_object_id, $signed signed_id,
            (SELECT a.application_id FROM `{$this->p}fm2_assignment_order_applications` a
             WHERE a.installation_case_id=c.id ORDER BY a.application_sequence DESC LIMIT 1) latest_id
            FROM `{$this->p}fm2_installation_cases` c WHERE c.legacy_installation_object_id", array_keys($result));
        $historyCases = $seen = [];
        foreach ($cases as $case) {
            $id = (int)$case['legacy_installation_object_id'];
            if (isset($seen[$id])) throw new \RuntimeException();
            $seen[$id] = true;
            if ($case['signed_id'] === null) $historyCases[] = (int)$case['id'];
        }

        // Signed orders supersede standalone history. Otherwise validate the whole chain, not only its head.
        $history = [];
        foreach ($this->rowsForIds("SELECT assignment_id, installation_case_id, object_id, assignment_sequence,
            previous_assignment_id, previous_engineer_user_id, bootstrap_application_id, assignment_source,
            engineer_user_id, engineer_fio_snapshot, engineer_position_snapshot
            FROM `{$this->p}fm2_control_engineer_assignments` WHERE installation_case_id",
            $historyCases, ' ORDER BY installation_case_id, assignment_sequence') as $row) {
            $history[(int)$row['installation_case_id']][] = $row;
        }
        $applicationIds = $legacyUsers = [];
        foreach ($cases as $case) {
            $rows = $history[(int)$case['id']] ?? [];
            if ($rows) {
                $application = $rows[0]['bootstrap_application_id'];
                $last = end($rows);
                if ($last['assignment_source'] === 'legacy_fmonitor') $legacyUsers[] = (int)$last['engineer_user_id'];
            } else {
                $application = $case['signed_id'] ?? $case['latest_id'];
            }
            if ($application !== null) $applicationIds[] = (int)$application;
        }
        $applications = $this->uniqueById("SELECT application_id, application_sequence, installation_case_id, object_id,
            assignment_order_id, order_version, original_revision_id, control_engineer_user_id,
            selected_snapshot_json, composition_identity, composition_sha256
            FROM `{$this->p}fm2_assignment_order_applications` WHERE ", 'application_id', $applicationIds);
        $users = $this->uniqueById("SELECT user_id, activation_state FROM `{$this->p}fm2_pilot_users` WHERE ", 'user_id', $legacyUsers);

        foreach ($cases as $case) {
            $caseId = (int)$case['id'];
            $id = (int)$case['legacy_installation_object_id'];
            if (isset($history[$caseId])) {
                $result[$id] = $this->historicalAssignment($caseId, $id, $history[$caseId], $applications, $users);
                continue;
            }
            $application = $case['signed_id'] ?? $case['latest_id'];
            if ($application === null) {
                $result[$id] = ['status'=>'missing', 'caseId'=>$caseId, 'objectId'=>$id, 'revision'=>0,
                    'engineer'=>null, 'provenance'=>null, 'bootstrapApplicationId'=>null];
                continue;
            }
            $row = $applications[(int)$application] ?? throw new \RuntimeException();
            $engineer = $this->applicationEngineer($row, $caseId, $id);
            $document = $case['signed_id'] !== null;
            $result[$id] = $this->found($caseId, $id, $document ? (int)$row['application_sequence'] : 0,
                (int)$engineer['userId'], $engineer['fullName'], $engineer['position'],
                $document ? 'signed_order' : 'native_application_bootstrap', $document ? null : (int)$application, $row);
            if ($document) {
                $result[$id] += ['applicationId'=>(int)$application, 'orderId'=>(int)$row['assignment_order_id'],
                    'originalRevisionId'=>$row['original_revision_id']];
            }
        }
        return $result;
    }

    private function rowsForIds(string $sql, array $ids, string $order = ''): array
    {
        if (!$ids) return [];
        $params = array_values(array_unique($ids));
        $marks = implode(',', array_fill(0, count($params), '?'));
        $statement = $this->db->prepare("$sql IN ($marks)$order");
        $statement->execute($params);
        return $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    private function uniqueById(string $sql, string $column, array $ids): array
    {
        $result = [];
        foreach ($this->rowsForIds($sql.$column, $ids) as $row) {
            $id = (int)$row[$column];
            if (isset($result[$id])) throw new \RuntimeException();
            $result[$id] = $row;
        }
        return $result;
    }

    private function applicationEngineer(array $row, int $case, int $object): array
    {
        $selected = json_decode($row['selected_snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
        YiiObjectCardApplicationIntegrity::validateComposition($row, $selected);
        $engineer = $selected['selectedEngineer'];
        if ((int)$row['installation_case_id'] !== $case || (int)$row['object_id'] !== $object
            || (int)$engineer['userId'] !== (int)$row['control_engineer_user_id']) throw new \RuntimeException();
        return $engineer;
    }

    private function historicalAssignment(int $case, int $object, array $rows, array $applications, array $users): array
    {
        $previous = $previousEngineer = null;
        foreach ($rows as $index => $row) {
            $rowPrevious = $row['previous_engineer_user_id'] === null ? null : (int)$row['previous_engineer_user_id'];
            $bootstrap = $row['bootstrap_application_id'] === null ? null : (int)$row['bootstrap_application_id'];
            if ((int)$row['object_id'] !== $object || (int)$row['assignment_sequence'] !== $index + 1
                || ($row['previous_assignment_id'] === null ? null : (int)$row['previous_assignment_id']) !== $previous
                || ($index > 0 && ($rowPrevious !== $previousEngineer || $bootstrap !== null))
                || ($index === 0 && $bootstrap === null && $rowPrevious !== null)
                || ($index === 0 && $bootstrap !== null && ($rowPrevious === null || $rowPrevious < 1))
                || trim($row['engineer_fio_snapshot']) === '' || trim($row['engineer_position_snapshot']) === '') {
                throw new \RuntimeException();
            }
            if ($bootstrap !== null) {
                $application = $applications[$bootstrap] ?? throw new \RuntimeException();
                $engineer = $this->applicationEngineer($application, $case, $object);
                if ((int)$engineer['userId'] !== $rowPrevious) throw new \RuntimeException();
            }
            $previous = (int)$row['assignment_id'];
            $previousEngineer = (int)$row['engineer_user_id'];
        }
        $source = 'standalone';
        if ($row['assignment_source'] === 'legacy_fmonitor') {
            $user = $users[$previousEngineer] ?? throw new \RuntimeException();
            $source = 'legacy_fmonitor · '.match ($user['activation_state']) {
                'pending_invitation'=>'Ожидает приглашения', 'invited'=>'Приглашён', 'active'=>'Активен', default=>'Недоступен',
            };
        }
        return $this->found($case, $object, count($rows), $previousEngineer, $row['engineer_fio_snapshot'],
            $row['engineer_position_snapshot'], $source, $bootstrap, $row);
    }

    private function found(int $case, int $object, int $revision, int $user, string $name, string $position,
        string $source, ?int $bootstrap, array $row): array
    {
        return ['status'=>'found', 'caseId'=>$case, 'objectId'=>$object, 'revision'=>$revision,
            'engineer'=>['userId'=>$user, 'fullName'=>$name, 'position'=>$position], 'provenance'=>$source,
            'bootstrapApplicationId'=>$bootstrap, 'assignmentId'=>isset($row['assignment_id']) ? (int)$row['assignment_id'] : null];
    }
}
