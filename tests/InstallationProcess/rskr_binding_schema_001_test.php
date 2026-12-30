<?php

declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';

use FMonitor2\InstallationProcess\CanonicalMigrationApplication as Runner;
use FMonitor2\InstallationProcess\ProductionPilotMigrationCatalogue as Catalogue;
use FMonitor2\InstallationProcess\RskrBindingSchemaMigration as Binding;
use FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV51 as Previous;
use FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV52 as Recovery;
use FMonitor2\Tests\Support\IdentityRegistryTestDatabase;

$catalogue = array_slice(Catalogue::migrations(), 0, 52, true);
assertSameValue(Binding::class, $catalogue[52] ?? null, 'canonical v52 registration');
$f = new IdentityRegistryTestDatabase('binding_');
try {
    $db = $f->connection;
    $p = $f->prefix;
    $table = $p.'fm2_rskr_binding_events';
    $previous = Runner::run($db, $p, array_slice($catalogue, 0, 51, true));
    assertSameValue(51, $previous['result']['schemaVersion'] ?? null, 'v51 predecessor');
    $db->query("INSERT INTO `{$p}fm2_rskr_batches` VALUES (27,REPEAT('a',64),REPEAT('b',64),'2026-09-01','2026-09-02',17,'{}')");
    $db->query("INSERT INTO `{$p}fm2_rskr_observations` VALUES (27,3,'design',REPEAT('c',64),'exact','{}')");
    assertSameValue(false, Binding::isCompleteCompatible($db, $p), 'missing binding registry not ready');
    $before = $f->allState();
    $upgrade = Runner::run($db, $p, $catalogue);
    assertSameValue(['ok'=>true, 'schemaVersion'=>52, 'appliedVersions'=>[52]], $upgrade['result'], 'only v52 applied');
    $after = $f->allState();
    assertSameValue($before, array_intersect_key($after, $before), 'all previous DDL and data preserved');
    assertSameValue([$table], array_keys(array_diff_key($after, $before)), 'only prefixed binding registry added');
    assertSameValue(true, Binding::isCompleteCompatible($db, $p), 'registry ready');
    assertSameValue([$table], array_values(array_diff(Recovery::tables($p), Previous::tables($p))), 'backup inventory delta');
    assertSameValue([$table], array_values(array_diff(Recovery::autoIncrement($p), Previous::autoIncrement($p))), 'counter inventory delta');

    $columns = $db->query("SHOW FULL COLUMNS FROM `$table`")->fetch_all(MYSQLI_ASSOC);
    assertSameValue([
        'id'=>'bigint(20) unsigned', 'scope_hash'=>'char(64)', 'object_id'=>'bigint(20) unsigned',
        'object_hash'=>'char(64)', 'revision'=>'int(10) unsigned', 'decision'=>'varchar(16)',
        'actor_id'=>'bigint(20) unsigned', 'batch_id'=>'bigint(20) unsigned', 'occurred_at'=>'varchar(32)', 'evidence'=>'longtext',
    ], array_column($columns, 'Type', 'Field'), 'exact registry columns');
    assertSameValue(['NO'], array_unique(array_column($columns, 'Null')), 'no nullable columns');
    assertSameValue('auto_increment', $columns[0]['Extra'], 'event id allocated by MariaDB');
    $keys = [];
    foreach ($db->query("SHOW INDEX FROM `$table`") as $row) {
        $keys[$row['Key_name']]['unique'] = !(bool)$row['Non_unique'];
        $keys[$row['Key_name']]['columns'][] = $row['Column_name'];
    }
    assertSameValue(['unique'=>true, 'columns'=>['id']], $keys['PRIMARY'], 'event identity');
    assertSameValue(['unique'=>true, 'columns'=>['scope_hash','object_id','revision']], $keys['scope_object_revision'], 'revision identity');
    assertSameValue(['unique'=>false, 'columns'=>['scope_hash','object_hash','id']], $keys['by_object'], 'scoped lookup order');

    $insert = "INSERT INTO `$table` VALUES (NULL,REPEAT('a',64),5,REPEAT('c',64),1,'bind',17,27,'2026-09-03','{}')";
    $db->query($insert);
    $code = null;
    try { $db->query($insert); } catch (mysqli_sql_exception $e) { $code = $e->getCode(); }
    assertSameValue(1062, $code, 'duplicate scoped revision rejected');
    $db->query("INSERT INTO `$table` VALUES (NULL,REPEAT('a',64),5,REPEAT('c',64),2,'revoke',17,27,'2026-09-04','{}')");
    $history = $f->allState();
    $repeat = Runner::run($db, $p, $catalogue);
    assertSameValue(['ok'=>true, 'schemaVersion'=>52, 'appliedVersions'=>[]], $repeat['result'], 'canonical replay');
    assertSameValue($history, $f->allState(), 'rows and counters preserved');

    $db->query("ALTER TABLE `$table` DROP INDEX scope_object_revision, ADD INDEX scope_object_revision(scope_hash,object_id,revision)");
    assertSameValue(false, Binding::isCompleteCompatible($db, $p), 'non-unique revision index rejected');
    $damaged = $f->allState();
    $conflict = Runner::run($db, $p, $catalogue);
    assertSameValue(['ok'=>false, 'reason'=>'SCHEMA_MIGRATION_CONFLICT', 'schemaVersion'=>52], $conflict['result'], 'drift rejected');
    assertSameValue($damaged, $f->allState(), 'no repair or writes on conflict');
    echo "PASS RSKR binding schema, upgrade, replay, recovery inventory and drift\n";
} finally {
    $f->close();
}
