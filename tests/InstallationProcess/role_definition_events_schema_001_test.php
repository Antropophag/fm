<?php

declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';

use FMonitor2\InstallationProcess\CanonicalMigrationApplication as Runner;
use FMonitor2\InstallationProcess\ProductionPilotMigrationCatalogue as Catalogue;
use FMonitor2\InstallationProcess\RoleDefinitionEventsSchemaMigration as Events;
use FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV52 as Previous;
use FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV53 as Recovery;
use FMonitor2\Tests\Support\IdentityRegistryTestDatabase;

$catalogue = Catalogue::migrations();
$f = new IdentityRegistryTestDatabase('roles_');
try {
    $db = $f->connection;
    $p = $f->prefix;
    $table = $p.'fm2_pilot_role_definition_events';
    $previous = Runner::run($db, $p, array_slice($catalogue, 0, 52, true));
    assertSameValue(52, $previous['result']['schemaVersion'] ?? null, 'v52 predecessor');
    $db->query("INSERT INTO `{$p}fm2_pilot_roles` (role_id,code,name,description,status,source_updated_at)
        VALUES (11,'manager','Руководитель ФКР','fixture',1,'2026-09-01T10:00:00Z')");
    $db->query("INSERT INTO `{$p}fm2_pilot_role_permissions` VALUES
        (11,'deadline_certificate.read'),(11,'deadline_certificate.write'),(11,'objects.details.edit')");
    $db->query("DELETE FROM `{$p}fm2_pilot_role_permissions` WHERE role_id=11 AND permission<>'deadline_certificate.read'");
    $before = $f->allState();
    $upgrade = Runner::run($db, $p, $catalogue);
    $after = $f->allState();
    assertSameValue($before, array_intersect_key($after, $before), 'all previous DDL and data preserved, including removed role permissions');
    assertSameValue(Events::class, $catalogue[53] ?? null, 'canonical v53 registration');
    assertSameValue(['ok'=>true, 'schemaVersion'=>53, 'appliedVersions'=>[53]], $upgrade['result'], 'only v53 applied');
    assertSameValue([$table], array_keys(array_diff_key($after, $before)), 'only prefixed role definition history added');
    assertSameValue(true, Events::isCompleteCompatible($db, $p), 'history ready');
    assertSameValue([$table], array_values(array_diff(Recovery::tables($p), Previous::tables($p))), 'backup inventory delta');
    assertSameValue([$table], array_values(array_diff(Recovery::autoIncrement($p), Previous::autoIncrement($p))), 'counter inventory delta');

    $columns = $db->query("SHOW FULL COLUMNS FROM `$table`")->fetch_all(MYSQLI_ASSOC);
    assertSameValue([
        'id'=>'bigint(20) unsigned', 'role_id'=>'bigint(20) unsigned', 'actor_user_id'=>'bigint(20) unsigned',
        'action'=>'varchar(20)', 'occurred_at'=>'varchar(40)', 'before_json'=>'longtext', 'after_json'=>'longtext',
    ], array_column($columns, 'Type', 'Field'), 'exact event columns');
    assertSameValue(['NO'], array_unique(array_column($columns, 'Null')), 'no nullable columns');
    assertSameValue('auto_increment', $columns[0]['Extra'], 'event id allocated by MariaDB');
    $keys = [];
    foreach ($db->query("SHOW INDEX FROM `$table`") as $row) {
        $keys[$row['Key_name']]['unique'] = !(bool)$row['Non_unique'];
        $keys[$row['Key_name']]['columns'][] = $row['Column_name'];
    }
    assertSameValue(['unique'=>true, 'columns'=>['id']], $keys['PRIMARY'], 'event identity');
    assertSameValue(['unique'=>false, 'columns'=>['role_id','id']], $keys['by_role'], 'role history order');

    $db->query("DELETE FROM `{$p}fm2_pilot_role_permissions` WHERE role_id=11");
    $db->query("INSERT INTO `$table` VALUES
        (NULL,11,17,'update','2026-09-02T10:00:00Z','{\"name\":\"A\"}','{\"name\":\"B\"}'),
        (NULL,11,18,'update','2026-09-02T10:00:00Z','{\"name\":\"B\"}','{\"name\":\"C\"}')");
    $history = $f->allState();
    $repeat = Runner::run($db, $p, $catalogue);
    assertSameValue(['ok'=>true, 'schemaVersion'=>53, 'appliedVersions'=>[]], $repeat['result'], 'canonical replay');
    assertSameValue($history, $f->allState(), 'rows, counters and empty permission set preserved');

    $db->query("ALTER TABLE `$table` DROP INDEX by_role, ADD INDEX by_role(id,role_id)");
    assertSameValue(false, Events::isCompleteCompatible($db, $p), 'wrong role history index order rejected');
    $damaged = $f->allState();
    $conflict = Runner::run($db, $p, $catalogue);
    assertSameValue(['ok'=>false, 'reason'=>'SCHEMA_MIGRATION_CONFLICT', 'schemaVersion'=>53], $conflict['result'], 'drift rejected');
    assertSameValue($damaged, $f->allState(), 'no repair or writes on conflict');
    echo "PASS role definition event schema, upgrade, permission replay, recovery inventory and drift\n";
} finally {
    $f->close();
}
