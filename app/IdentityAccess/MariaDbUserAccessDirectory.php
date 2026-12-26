<?php
declare(strict_types=1);
namespace FMonitor2\IdentityAccess;

use DomainException;

final class MariaDbUserAccessDirectory
{
    public function __construct(private readonly MariaDbUserAccessTransaction $context) {}

    public function read(int $actorId): array
    {
        if (!$this->context->authorized($actorId, 'access.administer')) throw new DomainException('ACCESS_DENIED');
        $db = $this->context->db;
        $users = $db->createCommand(
            'SELECT u.user_id,u.full_name,u.email,u.phone,u.status,u.activation_state,u.source_updated_at,
                    (SELECT e.occurred_at_utc FROM '.$this->context->table('fm2_password_events').' e
                     WHERE e.user_id=u.user_id AND BINARY e.action=BINARY :loginAction
                     ORDER BY e.occurred_at_utc DESC LIMIT 1) AS last_login_at_utc
             FROM '.$this->context->table('fm2_pilot_users').' u ORDER BY u.status DESC,u.full_name,u.user_id',
            [':loginAction' => MariaDbYiiLocalIdentityStore::LOGIN_SUCCEEDED],
        )->queryAll();
        $roles = $db->createCommand('SELECT r.role_id,r.code,r.name,r.status,r.source_updated_at,COUNT(ur.user_id) user_count FROM '.$this->context->table('fm2_pilot_roles').' r LEFT JOIN '.$this->context->table('fm2_pilot_user_roles').' ur ON ur.role_id=r.role_id GROUP BY r.role_id,r.code,r.name,r.status,r.source_updated_at ORDER BY r.status DESC,r.name,r.role_id')->queryAll();
        $members = $db->createCommand('SELECT ur.user_id,r.role_id,r.name,r.status FROM '.$this->context->table('fm2_pilot_user_roles').' ur JOIN '.$this->context->table('fm2_pilot_roles').' r ON r.role_id=ur.role_id ORDER BY r.name,r.role_id')->queryAll();
        $permissions = $db->createCommand('SELECT role_id,permission FROM '.$this->context->table('fm2_pilot_role_permissions').' ORDER BY role_id,permission')->queryAll();
        $byUser = $byRole = [];
        foreach ($members as $row) $byUser[(int) $row['user_id']][] = ['id'=>(int)$row['role_id'], 'name'=>(string)$row['name'], 'active'=>(int)$row['status'] === 1];
        foreach ($permissions as $row) $byRole[(int) $row['role_id']][] = (string) $row['permission'];
        $normalized = [];
        foreach ($users as $row) {
            $id = (int) $row['user_id'];
            $effective = [];
            foreach ($byUser[$id] ?? [] as $membership) if ($membership['active']) foreach ($byRole[$membership['id']] ?? [] as $permission) $effective[$permission] = true;
            $normalized[] = ['id'=>$id, 'name'=>(string)$row['full_name'], 'email'=>(string)$row['email'], 'phone'=>(string)$row['phone'], 'active'=>(int)$row['status'] === 1 && $row['activation_state'] === 'active', 'invited'=>(int)$row['status'] === 1 && $row['activation_state'] === 'pending_password', 'invitationValid'=>false, 'updatedAt'=>(string)$row['source_updated_at'], 'lastLoginAtUtc'=>$row['last_login_at_utc'], 'roles'=>$byUser[$id] ?? [], 'permissions'=>array_keys($effective)];
        }
        return ['users'=>$normalized, 'roles'=>array_map(static fn(array $row):array => ['id'=>(int)$row['role_id'], 'code'=>(string)$row['code'], 'name'=>(string)$row['name'], 'active'=>(int)$row['status'] === 1, 'userCount'=>(int)$row['user_count'], 'updatedAt'=>(string)$row['source_updated_at'], 'permissions'=>$byRole[(int)$row['role_id']] ?? []], $roles)];
    }
}
