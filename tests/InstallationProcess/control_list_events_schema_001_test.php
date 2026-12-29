<?php

declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__, 2).'/vendor/autoload.php';
require dirname(__DIR__, 2).'/vendor/yiisoft/yii2/Yii.php';

use FMonitor2\InstallationProcess\CanonicalMigrationApplication as Runner;
use FMonitor2\InstallationProcess\MariaDbYiiSchemaFingerprint as Fingerprint;
use FMonitor2\InstallationProcess\ProductionPilotMigrationCatalogue as Catalogue;
use FMonitor2\Tests\Support\IdentityRegistryTestDatabase;

$f = new IdentityRegistryTestDatabase('personal_');
try {
    $db = $f->connection;
    $p = $f->prefix;
    $table = $p.'fm2_control_list_events';
    $catalogue = array_slice(Catalogue::migrations(), 0, 50, true);
    $previous = Runner::run($db, $p, array_slice($catalogue, 0, 49, true));
    assertSameValue(49, $previous['result']['schemaVersion'] ?? null, 'v49 predecessor');
    $db->query("INSERT INTO {$p}fm2_pilot_inspection_schedules VALUES (91,6101,451201,7301,'2026-06-18',18,'2026-06-10T09:00:00+03:00')");
    $db->query("INSERT INTO {$p}fm2_pilot_inspection_schedule_events VALUES
        (101,91,6101,'scheduled',1,'00000000-0000-4000-8000-000000000101',REPEAT('a',64),'{}',18,'2026-06-10T09:00:00+03:00')");
    $before = $f->allState();
    $upgrade = Runner::run($db, $p, $catalogue);
    assertSameValue(['ok'=>true, 'schemaVersion'=>50, 'appliedVersions'=>[50]], $upgrade['result'], 'only v50 applied');
    $after = $f->allState();
    assertSameValue([$table], array_keys(array_diff_key($after, $before)), 'only the personal history table added');
    assertSameValue($before, array_intersect_key($after, $before), 'all previous DDL, plan owners, events and dates preserved');
    assertSameValue([], $after[$table][1], 'no personal additions inferred from previous plans');

    $insert = $db->prepare("INSERT INTO `$table` (installation_case_id,user_id,event_version,added,request_identity,request_fingerprint,occurred_at)
        VALUES (?,?,?,?,?,REPEAT('b',64),'2026-06-11T09:00:00+03:00')");
    $insert->execute([6101, 7302, 1, 1, str_repeat('a', 64)]);
    $insert->execute([6101, 7302, 2, 0, str_repeat('A', 64)]);
    $insert->execute([6101, 7303, 1, 1, 'other-user']);
    $insert->execute([6102, 7302, 1, 1, 'other-case']);
    foreach ([[6101, 7302, 2, 1, 'new'], [6102, 7303, 1, 1, 'other-case']] as $duplicate) {
        $code = null;
        try { $insert->execute($duplicate); } catch (mysqli_sql_exception $e) { $code = $e->getCode(); }
        assertSameValue(1062, $code, 'duplicate pair version or request rejected');
    }
    $history = $f->allState();
    assertSameValue(4, count($history[$table][1]), 'add and remove are separate events');
    $repeat = Runner::run($db, $p, $catalogue);
    assertSameValue(['ok'=>true, 'schemaVersion'=>50, 'appliedVersions'=>[]], $repeat['result'], 'canonical replay');
    assertSameValue($history, $f->allState(), 'replay preserves history and identity counters');

    $host = getenv('FMONITOR_TEST_DB_HOST') ?: '127.0.0.1';
    $port = getenv('FMONITOR_TEST_DB_PORT') ?: '23306';
    $yii = new yii\db\Connection([
        'dsn'=>"mysql:host=$host;port=$port;dbname={$f->name}",
        'username'=>getenv('FMONITOR_TEST_DB_ADMIN_USER') ?: 'root',
        'password'=>getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD') ?: 'fmonitor2_test_root_local',
    ]);
    assertSameValue(true, Fingerprint::planningReady($yii, $p) && Fingerprint::queueFamiliesReady($yii, $p), 'planning and queue accept v50');
    $db->query("ALTER TABLE `$table` DROP INDEX request_identity");
    assertSameValue(false, Fingerprint::planningReady($yii, $p), 'planning rejects missing request uniqueness');
    assertSameValue(false, Fingerprint::queueFamiliesReady($yii, $p), 'queue rejects missing request uniqueness');
    $damaged = $f->allState();
    $conflict = Runner::run($db, $p, $catalogue);
    assertSameValue(['ok'=>false, 'reason'=>'SCHEMA_MIGRATION_CONFLICT', 'schemaVersion'=>50], $conflict['result'], 'invalid table fails closed');
    assertSameValue($damaged, $f->allState(), 'no repair or history rewrite on conflict');
    echo "PASS control list events schema, upgrade, replay and drift\n";
} finally {
    if (isset($yii)) $yii->close();
    $f->close();
}
