<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use FMonitor2\IdentityAccess\LocalRoleCatalog;
use FMonitor2\YiiRuntime\RolePermissionLabels;

assertSameValue([], RolePermissionLabels::groups([]), 'No groups without permissions');
assertSameValue(
    ['Прочее' => ['Дополнительное полномочие']],
    RolePermissionLabels::groups(['unknown.internal_key']),
    'Unknown permission does not expose its key'
);
assertSameValue(
    [
        'Объекты монтажа' => ['Просмотр объектов монтажа', 'Изменение данных объекта'],
        'Администрирование' => ['Управление пользователями и ролями'],
    ],
    RolePermissionLabels::groups(['access.administer', 'objects.details.edit', 'objects.read', 'objects.read']),
    'Group and label order is stable across overlapping roles'
);

$permissions = array_unique(array_merge(
    ['erp.factory_number.reconcile', 'assignment_order.confirm_registration', 'control_engineer.assign', 'composition_mismatch.produce'],
    ...array_column(LocalRoleCatalog::roles(), 'permissions')
));
$labels = [];
foreach ($permissions as $permission) {
    $groups = RolePermissionLabels::groups([$permission]);
    assertSameValue(1, count($groups), 'One group for ' . $permission);
    $group = array_key_first($groups);
    assertSameValue(false, $group === 'Прочее', 'Missing label for ' . $permission);
    assertSameValue([0], array_keys($groups[$group]), 'One label for ' . $permission);
    $label = $groups[$group][0];
    foreach ([$group, $label] as $text) {
        assertSameValue(1, preg_match('/^[А-Яа-яЁё0-9 -]+$/u', $text), 'Russian text for ' . $permission);
    }
    $labels[] = $label;
}
assertSameValue(count($permissions), count(array_unique($labels)), 'Distinct labels for all catalogue and migration permissions');
echo "PASS role permission labels: " . count($permissions) . " permissions\n";
