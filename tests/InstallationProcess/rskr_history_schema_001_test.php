<?php

declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';

use FMonitor2\InstallationProcess\CanonicalMigrationApplication as Runner;
use FMonitor2\InstallationProcess\ProductionPilotMigrationCatalogue as Catalogue;
use FMonitor2\InstallationProcess\RskrHistorySchemaMigration as History;
use FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV50 as Previous;
use FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV51 as Recovery;
use FMonitor2\Tests\Support\IdentityRegistryTestDatabase;

$catalogue = array_slice(Catalogue::migrations(), 0, 51, true);
assertSameValue(History::class, $catalogue[51] ?? null, 'canonical v51 registration');
$f = new IdentityRegistryTestDatabase('history_');
try {
    $db = $f->connection;
    $p = $f->prefix;
    $batches = $p.'fm2_rskr_batches';
    $observations = $p.'fm2_rskr_observations';
    $previous = Runner::run($db, $p, array_slice($catalogue, 0, 50, true));
    assertSameValue(50, $previous['result']['schemaVersion'] ?? null, 'v50 predecessor');
    assertSameValue(false, History::isCompleteCompatible($db, $p), 'missing history not ready');
    $before = $f->allState();
    $upgrade = Runner::run($db, $p, $catalogue);
    assertSameValue(['ok'=>true, 'schemaVersion'=>51, 'appliedVersions'=>[51]], $upgrade['result'], 'only v51 applied');
    $after = $f->allState();
    assertSameValue($before, array_intersect_key($after, $before), 'all previous DDL and data preserved');
    assertSameValue([$batches, $observations], array_keys(array_diff_key($after, $before)), 'only prefixed history added');
    assertSameValue(true, History::isCompleteCompatible($db, $p), 'both tables ready');
    assertSameValue([$batches, $observations], array_values(array_diff(Recovery::tables($p), Previous::tables($p))), 'backup inventory delta');
    assertSameValue([$batches], array_values(array_diff(Recovery::autoIncrement($p), Previous::autoIncrement($p))), 'only batch counter added');

    foreach ([
        $batches => ['bigint(20) unsigned','char(64)','char(64)','varchar(32)','varchar(32)','bigint(20) unsigned','longtext'],
        $observations => ['bigint(20) unsigned','int(10) unsigned','varchar(16)','char(64)','varchar(16)','longtext'],
    ] as $table => $types) {
        $columns = $db->query("SHOW COLUMNS FROM `$table`")->fetch_all(MYSQLI_ASSOC);
        assertSameValue($types, array_column($columns, 'Type'), "exact types for $table");
        assertSameValue(['NO'], array_unique(array_column($columns, 'Null')), "no nullable columns in $table");
    }
    $keys = [];
    foreach ([$batches, $observations] as $table) {
        foreach ($db->query("SHOW INDEX FROM `$table`") as $row) {
            $keys[$table][$row['Key_name']][] = $row['Column_name'];
        }
    }
    assertSameValue(['id'], $keys[$batches]['PRIMARY'], 'batch identity');
    assertSameValue(['scope_hash','source_hash'], $keys[$batches]['scope_source'], 'scoped source identity');
    assertSameValue(['batch_id','plan_line','work_kind'], $keys[$observations]['PRIMARY'], 'observation identity');
    assertSameValue(['object_hash','work_kind','status','batch_id'], $keys[$observations]['by_object'], 'observation lookup order');

    $batch = "INSERT INTO `$batches` (scope_hash,source_hash,snapshot_at,received_at,actor_id,metadata)
        VALUES (REPEAT('a',64),REPEAT('b',64),'2026-10-01','2026-10-02',17,'{}')";
    $db->query($batch);
    $id = $db->insert_id;
    $observation = "INSERT INTO `$observations` (batch_id,plan_line,work_kind,object_hash,status,evidence)
        VALUES ($id,3,'work',REPEAT('c',64),'seen','{}')";
    $db->query($observation);
    foreach ([$batch, $observation] as $duplicate) {
        $code = null;
        try { $db->query($duplicate); } catch (mysqli_sql_exception $e) { $code = $e->getCode(); }
        assertSameValue(1062, $code, 'duplicate history key rejected');
    }
    $history = $f->allState();
    $repeat = Runner::run($db, $p, $catalogue);
    assertSameValue(['ok'=>true, 'schemaVersion'=>51, 'appliedVersions'=>[]], $repeat['result'], 'canonical replay');
    assertSameValue($history, $f->allState(), 'rows and counters preserved');

    $db->query("ALTER TABLE `$batches` DROP INDEX scope_source");
    assertSameValue(false, History::isCompleteCompatible($db, $p), 'missing batch uniqueness rejected');
    $db->query("ALTER TABLE `$batches` ADD UNIQUE KEY scope_source(scope_hash,source_hash)");
    $db->query("DROP TABLE `$observations`");
    assertSameValue([$observations], History::apply($db, $p)['tablesCreated'], 'resume interrupted creation');
    assertSameValue($history[$batches], $f->allState()[$batches], 'resume preserves batches');
    $db->query("ALTER TABLE `$observations` DROP INDEX by_object");
    assertSameValue(false, History::isCompleteCompatible($db, $p), 'missing lookup index rejected');
    $db->query("DROP TABLE `$batches`");
    $damaged = $f->allState();
    $conflict = Runner::run($db, $p, $catalogue);
    assertSameValue(['ok'=>false, 'reason'=>'SCHEMA_MIGRATION_CONFLICT', 'schemaVersion'=>51], $conflict['result'], 'partial drift rejected');
    assertSameValue($damaged, $f->allState(), 'no creation or repair on conflict');
    echo "PASS RSKR history schema, upgrade, replay, recovery inventory and drift\n";
} finally {
    $f->close();
}
