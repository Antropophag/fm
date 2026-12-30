<?php
declare(strict_types=1);
namespace FMonitor2\IdentityAccess;

/** Business roles share the assignment transaction and its serialization lock. */
final class MariaDbRoleDefinitions
{
    private const EVENTS = 'fm2_pilot_role_definition_events';
    private const ROLES = 'fm2_pilot_roles';
    private const RIGHTS = 'fm2_pilot_role_permissions';

    public function __construct(private readonly MariaDbUserAccessTransaction $tx) {}

    /** Access administration, deployment-owned and unknown permissions are not delegable. */
    private function allowed(): array
    {
        $permissions = [];
        foreach (LocalRoleCatalog::roles() as $role) {
            foreach ($role['permissions'] as $permission) {
                if (!str_starts_with($permission, 'access.')) $permissions[$permission] = true;
            }
        }
        return array_keys($permissions);
    }

    private function editable(array $role): bool
    {
        return $role['active'] && !in_array($role['code'], ['user','access_administrator','superadministrator','erp_factory_reconciler'], true)
            && !array_diff($role['permissions'], $this->allowed());
    }

    private function load(int $id): ?array
    {
        $db = $this->tx->db;
        $row = $db->createCommand('SELECT code,name,description,status FROM '.$this->tx->table(self::ROLES).' WHERE role_id=:id', [':id'=>$id])->queryOne();
        if (!$row) return null;
        $column = fn(string $table, string $key) => $db->createCommand('SELECT '.$key.' FROM '.$this->tx->table($table).' WHERE role_id=:id ORDER BY '.$key, [':id'=>$id])->queryColumn();
        $members = $column('fm2_pilot_user_roles', 'user_id');
        $version = $db->createCommand('SELECT MAX(id) FROM '.$this->tx->table(self::EVENTS).' WHERE role_id=:id', [':id'=>$id])->queryScalar();
        $state = ['id'=>$id, 'code'=>$row['code'], 'name'=>$row['name'], 'description'=>$row['description'], 'active'=>(bool)$row['status'],
            'permissions'=>$column(self::RIGHTS, 'permission'), 'userCount'=>count($members)];
        $state['revision'] = hash('sha256', json_encode([$state,$members,$version], JSON_THROW_ON_ERROR));
        return $state;
    }

    private function mayManage(int $actor): bool
    {
        return $this->tx->authorized($actor, 'access.administer') && $this->tx->authorized($actor, 'access.superadminister');
    }

    public function editor(int $actor, int $id): array
    {
        if (!$this->mayManage($actor)) throw new \DomainException('ACCESS_DENIED');
        $role = $id === 0 ? null : $this->load($id);
        if ($id !== 0 && !$role) throw new \OutOfBoundsException();
        $events = [];
        if ($role && $this->tx->authorized($actor, 'access.audit.read')) {
            $events = $this->tx->db->createCommand('SELECT e.action,e.occurred_at,e.before_json,e.after_json,u.full_name FROM '.$this->tx->table(self::EVENTS).' e LEFT JOIN '.$this->tx->table('fm2_pilot_users').' u ON u.user_id=e.actor_user_id WHERE e.role_id=:id ORDER BY e.id DESC', [':id'=>$id])->queryAll();
            foreach ($events as &$event) {
                $event['before'] = json_decode($event['before_json'], true, flags: JSON_THROW_ON_ERROR);
                $event['after'] = json_decode($event['after_json'], true, flags: JSON_THROW_ON_ERROR);
                unset($event['before_json'], $event['after_json']);
            }
            unset($event);
        }
        return ['role'=>$role, 'editable'=>!$role || $this->editable($role), 'allowed'=>$this->allowed(), 'events'=>$events];
    }

    public function save(int $actor, string $action, int $id, string $revision, string $name, string $description, array $permissions): array
    {
        return $this->tx->run(function () use ($actor,$action,$id,$revision,$name,$description,$permissions): array {
            if (!$this->mayManage($actor)) return ['status'=>'access_denied'];
            if (!in_array($action, ['create','copy','edit','archive'], true) || ($action === 'create') !== ($id === 0)) return ['status'=>'invalid'];
            $original = $id ? $this->load($id) : null;
            if ($id && (!$original || !$this->editable($original))) return ['status'=>'access_denied'];
            if ($original && $revision !== $original['revision']) return ['status'=>'conflict'];
            $new = in_array($action, ['create','copy'], true);
            $archive = $action === 'archive';
            if ($archive) {
                $name = $original['name'];
                $description = $original['description'];
                $permissions = $original['permissions'];
            }
            $name = trim($name);
            $description = trim($description);
            if ($name === '' || !mb_check_encoding([$name,$description], 'UTF-8') || mb_strlen($name)>300 || mb_strlen($description)>500
                || !array_is_list($permissions) || count(array_filter($permissions, 'is_string')) !== count($permissions)
                || array_diff($permissions, $this->allowed()) || count(array_unique($permissions)) !== count($permissions)) return ['status'=>'invalid'];
            sort($permissions, SORT_STRING);
            $db = $this->tx->db;
            $duplicate = $db->createCommand('SELECT 1 FROM '.$this->tx->table(self::ROLES).' WHERE LOWER(name)=LOWER(:name) AND role_id<>:id LIMIT 1', [':name'=>$name, ':id'=>$new ? 0 : $id])->queryScalar();
            if ($duplicate !== false && !$archive) return ['status'=>'duplicate'];
            if (!$new && !$archive && $name === $original['name'] && $description === $original['description'] && !array_diff($permissions, $original['permissions']) && !array_diff($original['permissions'], $permissions)) return ['status'=>'unchanged','id'=>$id];
            $columns = ['name'=>$name,'description'=>$description,'status'=>$archive ? 0 : 1,'source_updated_at'=>$this->tx->now()];
            if ($new) {
                $db->createCommand()->insert($this->tx->raw(self::ROLES), $columns + ['code'=>'custom_'.bin2hex(random_bytes(16))])->execute();
                $id = (int)$db->getLastInsertID();
            } else {
                $db->createCommand()->update($this->tx->raw(self::ROLES), $columns, ['role_id'=>$id])->execute();
            }
            $previous = $new ? [] : $original['permissions'];
            foreach (array_diff($previous, $permissions) as $permission) {
                $db->createCommand()->delete($this->tx->raw(self::RIGHTS), ['role_id'=>$id,'permission'=>$permission])->execute();
            }
            foreach (array_diff($permissions, $previous) as $permission) {
                $db->createCommand()->insert($this->tx->raw(self::RIGHTS), ['role_id'=>$id,'permission'=>$permission])->execute();
            }
            $after = $this->load($id);
            if ($action === 'copy') $after['copiedFrom'] = $original['id'];
            $db->createCommand()->insert($this->tx->raw(self::EVENTS), [
                'role_id'=>$id, 'actor_user_id'=>$actor, 'action'=>$action, 'occurred_at'=>$this->tx->now(),
                'before_json'=>json_encode($new ? null : $original, JSON_THROW_ON_ERROR), 'after_json'=>json_encode($after, JSON_THROW_ON_ERROR),
            ])->execute();
            return ['status'=>'changed','id'=>$id];
        });
    }
}
