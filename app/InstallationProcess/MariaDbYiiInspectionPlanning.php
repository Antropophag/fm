<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

use yii\db\Connection;
use yii\db\Transaction;

final readonly class MariaDbYiiInspectionPlanning
{
    public function __construct(private Connection $db, private string $prefix, private string $legacyPrefix = '')
    {
        self::validatePrefix($prefix);
        self::validatePrefix($legacyPrefix);
    }

    private static function validatePrefix(string $prefix): void
    {
        if (preg_match('/^[A-Za-z0-9_]{0,28}$/D', $prefix) !== 1) throw new \InvalidArgumentException();
    }

    public function begin(): Transaction { return $this->db->beginTransaction(); }

    public function assertReady(): void
    {
        if (!MariaDbYiiSchemaFingerprint::planningReady($this->db, $this->prefix)) {
            throw new \RuntimeException('Planning schema unavailable.');
        }
    }

    public function actorCanSchedule(int $actor): bool
    {
        $p = $this->prefix;
        $sql = "SELECT 1 FROM `{$p}fm2_pilot_users` u
            JOIN `{$p}fm2_pilot_user_roles` ur ON ur.user_id=u.user_id
            JOIN `{$p}fm2_pilot_roles` r ON r.role_id=ur.role_id
            JOIN `{$p}fm2_pilot_role_permissions` rp ON rp.role_id=r.role_id
            WHERE u.user_id=:id AND u.status=1 AND u.activation_state='active' AND r.status=1
            AND BINARY rp.permission='inspection.schedule' LIMIT 1 LOCK IN SHARE MODE";
        return (bool)$this->db->createCommand($sql, [':id'=>$actor])->queryScalar();
    }

    public function actorIsEngineer(int $actor): bool
    {
        $scope = self::roleScopeSql($this->prefix, ':actor', engineer:true, lock:true);
        return (bool)$this->db->createCommand("SELECT $scope", [':actor'=>$actor])->queryScalar();
    }

    public function actorHasGlobalScope(int $actor): bool
    {
        $scope = self::roleScopeSql($this->prefix, ':actor', engineer:false, lock:true);
        return (bool)$this->db->createCommand("SELECT $scope", [':actor'=>$actor])->queryScalar();
    }

    public static function actorScopeSql(string $p, string $actor, string $case, string $legacyPrefix = ''): string
    {
        $global = self::actorGlobalScopeSql($p, $actor);
        $engineer = self::actorEngineerScopeSql($p, $actor);
        $assigned = self::actorAssignedScopeSql($p, $actor, $case);
        $visible = self::queueCaseIdsSql($p, $legacyPrefix);
        return "($global OR $assigned OR ($engineer AND $case IN ($visible)))";
    }

    public static function actorGlobalScopeSql(string $p, string $actor): string
    {
        return self::roleScopeSql($p, $actor, engineer:false);
    }

    public static function actorEngineerScopeSql(string $p, string $actor): string
    {
        return self::roleScopeSql($p, $actor, engineer:true);
    }

    private static function roleScopeSql(string $p, string $actor, bool $engineer, bool $lock = false): string
    {
        self::validatePrefix($p);
        $role = $engineer ? "='construction_control_engineer'" : "IN('manager','fkr_operator')";
        $permission = $engineer ? 'construction_control.read' : 'objects.read';
        $suffix = $lock ? ' LOCK IN SHARE MODE' : '';
        return "EXISTS(SELECT 1 FROM `{$p}fm2_pilot_users` scope_user
            JOIN `{$p}fm2_pilot_user_roles` scope_ur ON scope_ur.user_id=scope_user.user_id
            JOIN `{$p}fm2_pilot_roles` scope_role ON scope_role.role_id=scope_ur.role_id AND scope_role.status=1
            JOIN `{$p}fm2_pilot_user_roles` read_ur ON read_ur.user_id=scope_user.user_id
            JOIN `{$p}fm2_pilot_roles` read_role ON read_role.role_id=read_ur.role_id AND read_role.status=1
            JOIN `{$p}fm2_pilot_role_permissions` read_permission ON read_permission.role_id=read_role.role_id
            WHERE scope_user.user_id=$actor AND scope_user.status=1 AND scope_user.activation_state='active'
            AND BINARY scope_role.code $role AND BINARY read_permission.permission='$permission'$suffix)";
    }

    public static function actorAssignedScopeSql(string $p, string $actor, string $case): string
    {
        return '('.MariaDbControlEngineerOrderProjection::engineerId($p, $case)."=$actor)";
    }

    public static function actorAnyScopeSql(string $p, string $actor): string
    {
        $global = self::actorGlobalScopeSql($p, $actor);
        $engineer = self::actorEngineerScopeSql($p, $actor);
        $current = self::actorAssignedScopeSql($p, $actor, 'scope_case.id');
        return "($global OR $engineer OR EXISTS(SELECT 1 FROM `{$p}fm2_installation_cases` scope_case WHERE $current))";
    }

    /** The checklist queue and personal commands must agree on case visibility (alias c). */
    public static function queueScopeSql(string $p, bool $includeCompleted): string
    {
        self::validatePrefix($p);
        $pto = "EXISTS(SELECT 1 FROM `{$p}fm2_pilot_completion_facts` f WHERE f.installation_case_id=c.id AND f.fact_type='pto_act')";
        $declaration = "EXISTS(SELECT 1 FROM `{$p}fm2_pilot_completion_facts` f WHERE f.installation_case_id=c.id AND f.fact_type='declaration')";
        $original = "EXISTS(SELECT 1 FROM `{$p}fm2_assignment_order_original_roots` original_root
            JOIN `{$p}fm2_assignment_order_selections` selected ON selected.installation_case_id=c.id
                AND selected.assignment_order_id=original_root.assignment_order_id
            WHERE original_root.installation_case_id=c.id
            AND selected.selection_revision=(SELECT MAX(latest.selection_revision) FROM `{$p}fm2_assignment_order_selections` latest WHERE latest.installation_case_id=c.id)
            AND BINARY selected.composition_identity=BINARY original_root.composition_identity
            AND BINARY selected.composition_sha256=BINARY original_root.composition_sha256)";
        $completed = $includeCompleted ? " OR (c.process_state IN('working','completed') AND $pto AND $declaration)" : '';
        return "((c.process_state='working' AND NOT $pto)
            OR (c.process_state IN('needs_assignment_order','assignment_order_prepared') AND NOT $pto AND $original)$completed)";
    }

    private static function queueCaseIdsSql(string $p, string $legacyPrefix): string
    {
        self::validatePrefix($legacyPrefix);
        $scope = self::queueScopeSql($p, true);
        return "SELECT c.id FROM `{$p}fm2_installation_cases` c
            JOIN `{$legacyPrefix}fm_maintable` m ON m.id=c.legacy_installation_object_id WHERE $scope";
    }

    public function visibleInQueue(int $case): bool
    {
        $sql = self::queueCaseIdsSql($this->prefix, $this->legacyPrefix).' AND c.id=:case';
        return (bool)$this->db->createCommand($sql, [':case'=>$case])->queryScalar();
    }

    /** Serialize all commands for the case before reading assignment, permissions or event versions. */
    public function lockCase(int $object, bool $personal = false): ?array
    {
        $p = $this->prefix;
        $id = $this->db->createCommand("SELECT id FROM `{$p}fm2_installation_cases`
            WHERE legacy_installation_object_id=:object LIMIT 1 FOR UPDATE", [':object'=>$object])->queryScalar();
        if (!$id || ($personal && !$this->visibleInQueue((int)$id))) return null;
        $engineer = MariaDbControlEngineerOrderProjection::engineerId($p, 'c.id');
        $scope = $personal ? '' : " AND c.process_state IN('working','needs_assignment_change','needs_assignment_order','assignment_order_prepared')";
        $row = $this->db->createCommand("SELECT c.id, $engineer control_engineer_user_id
            FROM `{$p}fm2_installation_cases` c WHERE c.id=:case$scope", [':case'=>$id])->queryOne();
        if (!$row || (!$personal && (int)$row['control_engineer_user_id'] <= 0)) return null;
        return ['caseId'=>(int)$row['id'], 'engineerId'=>(int)$row['control_engineer_user_id']];
    }

    public function receipt(string $request): ?array
    {
        $p = $this->prefix;
        $row = $this->db->createCommand("SELECT * FROM `{$p}fm2_pilot_inspection_schedule_events`
            WHERE request_identity=:request FOR UPDATE", [':request'=>$request])->queryOne();
        return $row ?: null;
    }

    public function personalReceipt(string $request): ?array
    {
        $row = $this->db->createCommand("SELECT request_fingerprint, added FROM `{$this->prefix}fm2_control_list_events`
            WHERE request_identity=:request FOR UPDATE", [':request'=>$request])->queryOne();
        return $row ?: null;
    }

    public function personalState(int $case, int $actor): array
    {
        $row = $this->db->createCommand("SELECT event_version, added FROM `{$this->prefix}fm2_control_list_events`
            WHERE installation_case_id=:case AND user_id=:actor ORDER BY event_version DESC LIMIT 1 FOR UPDATE",
            [':case'=>$case, ':actor'=>$actor])->queryOne();
        return ['version'=>(int)($row['event_version'] ?? 0), 'added'=>(bool)($row['added'] ?? false)];
    }

    public function appendPersonalEvent(int $case, int $actor, int $version, bool $added, string $request, string $fingerprint, string $stamp): void
    {
        $this->db->createCommand()->insert($this->prefix.'fm2_control_list_events', [
            'installation_case_id'=>$case, 'user_id'=>$actor, 'event_version'=>$version, 'added'=>(int)$added,
            'request_identity'=>$request, 'request_fingerprint'=>$fingerprint, 'occurred_at'=>$stamp,
        ])->execute();
    }

    public function currentForCase(int $case, int $owner, string $today): ?array
    {
        $p = $this->prefix;
        $rows = $this->db->createCommand("SELECT s.id,s.legacy_object_id,s.inspection_date root_date,e.event_type,e.event_version,e.payload_json
            FROM `{$p}fm2_pilot_inspection_schedules` s LEFT JOIN `{$p}fm2_pilot_inspection_schedule_events` e ON e.schedule_id=s.id
            WHERE s.installation_case_id=:case AND s.control_engineer_user_id=:owner
            ORDER BY s.id,e.event_version DESC FOR UPDATE", [':case'=>$case, ':owner'=>$owner])->queryAll();
        $seen = [];
        $current = null;
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            if (isset($seen[$id])) continue;
            $seen[$id] = true;
            $row['inspection_date'] = $this->effectiveDate($row);
            if ($row['event_type'] === 'inspection_cancelled' || $row['inspection_date'] < $today) continue;
            if ($current !== null) throw new \RuntimeException('Multiple current inspection plans.');
            $current = $row;
        }
        return $current;
    }

    public static function currentProjectionSql(string $p, string $today, ?string $ownerSql = null): string
    {
        self::validatePrefix($p);
        $date = "COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(latest_event.payload_json,'$.newDate')),'null'),NULLIF(JSON_UNQUOTE(JSON_EXTRACT(latest_event.payload_json,'$.inspectionDate')),'null'),schedule.inspection_date)";
        $owner = $ownerSql === null ? '' : " AND schedule.control_engineer_user_id=$ownerSql";
        return "SELECT schedule.installation_case_id, schedule.control_engineer_user_id, MIN(schedule.id) schedule_id,
            MIN(schedule.legacy_object_id) object_id, MIN($date) inspection_date,
            MIN(latest_event.event_version) inspection_version, COUNT(*) inspection_count
            FROM `{$p}fm2_pilot_inspection_schedules` schedule
            LEFT JOIN `{$p}fm2_pilot_inspection_schedule_events` latest_event ON latest_event.schedule_id=schedule.id
                AND latest_event.event_version=(SELECT MAX(newer.event_version) FROM `{$p}fm2_pilot_inspection_schedule_events` newer WHERE newer.schedule_id=schedule.id)
            WHERE (latest_event.id IS NULL OR latest_event.event_type<>'inspection_cancelled') AND $date>=$today$owner
            GROUP BY schedule.installation_case_id, schedule.control_engineer_user_id";
    }

    public function createRoot(int $case, int $owner, int $object, string $date, int $actor, string $stamp): int
    {
        // The legacy case/date unique key also covers cancelled roots and other owners.
        // The immutable scheduling event always contains the actual requested date.
        $table = $this->prefix.'fm2_pilot_inspection_schedules';
        $storageDate = $date;
        $offset = 0;
        while ($this->db->createCommand("SELECT 1 FROM `$table` WHERE installation_case_id=:case AND inspection_date=:date LIMIT 1",
            [':case'=>$case, ':date'=>$storageDate])->queryScalar()) {
            $storageDate = (new \DateTimeImmutable('1000-01-01'))->modify('+'.$offset++.' days')->format('Y-m-d');
        }
        $this->db->createCommand()->insert($table, [
            'installation_case_id'=>$case, 'legacy_object_id'=>$object, 'control_engineer_user_id'=>$owner,
            'inspection_date'=>$storageDate, 'scheduled_by_user_id'=>$actor, 'scheduled_at'=>$stamp,
        ])->execute();
        return (int)$this->db->getLastInsertID();
    }

    public function appendEvent(int $id, int $case, string $type, int $version, string $request, string $fingerprint, array $payload, int $actor, string $stamp): void
    {
        $this->db->createCommand()->insert($this->prefix.'fm2_pilot_inspection_schedule_events', [
            'schedule_id'=>$id, 'installation_case_id'=>$case, 'event_type'=>$type, 'event_version'=>$version,
            'request_identity'=>$request, 'request_fingerprint'=>$fingerprint, 'payload_json'=>new \yii\db\JsonExpression($payload),
            'actor_user_id'=>$actor, 'occurred_at'=>$stamp,
        ])->execute();
    }

    private function effectiveDate(array $row): string
    {
        if ($row['payload_json'] === null) return (string)$row['root_date'];
        $payload = json_decode((string)$row['payload_json'], true, flags:JSON_THROW_ON_ERROR);
        if (is_string($payload)) $payload = json_decode($payload, true, flags:JSON_THROW_ON_ERROR);
        return (string)($payload['newDate'] ?? $payload['inspectionDate'] ?? $row['root_date']);
    }
}
