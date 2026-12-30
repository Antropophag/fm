<?php
declare(strict_types=1);

use FMonitor2\InstallationProcess\InspectionEvidenceSchemaMigration;
use FMonitor2\InstallationProcess\InspectionHistoryVersionSchemaMigration as HistorySchema;
use FMonitor2\InstallationProcess\InspectionPhotoContentIndexSchemaMigration;
use FMonitor2\InstallationProcess\MariaDbMigrationLock;
use FMonitor2\InstallationProcess\MariaDbSchemaInspector;

require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__, 2).'/app/autoload.php';

if (!class_exists(HistorySchema::class)) throw new TestFailure('Missing opt-in inspection history migration');
$connect = static fn(string $name): mysqli => new mysqli(
    getenv('FMONITOR_TEST_DB_HOST') ?: '127.0.0.1',
    getenv('FMONITOR_TEST_DB_ADMIN_USER') ?: 'root',
    getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD') ?: 'fmonitor2_test_root_local',
    $name,
    (int)(getenv('FMONITOR_TEST_DB_PORT') ?: 23306),
);
$name = 't_history_'.bin2hex(random_bytes(6));
$admin = $connect('');
$admin->query("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
    $db = $connect($name);
    $other = $connect($name);
    $marker = 'fm2_checklist_generation';
    $revisions = 'fm2_checklist_revisions';
    $fresh = static function (string $prefix) use ($db): void {
        assertSameValue(true, InspectionEvidenceSchemaMigration::apply($db, $prefix)['applied'], 'literal v8');
        assertSameValue(true, InspectionPhotoContentIndexSchemaMigration::apply($db, $prefix)['applied'], 'current evidence');
    };
    $absent = static function (string $prefix) use ($db, $revisions): bool {
        return $db->query("SHOW COLUMNS FROM `$prefix$revisions` WHERE Field='history_version'")->num_rows === 0;
    };
    $fresh('');
    $fresh('alt_');
    $lock = MariaDbMigrationLock::acquire($other, '');
    try {
        assertSameValue('MIGRATION_LOCK_UNAVAILABLE', HistorySchema::apply($db)['reason'], 'exclude deployment');
    } finally {
        MariaDbMigrationLock::release($other, $lock);
    }
    $db->begin_transaction();
    $db->query("INSERT INTO `$revisions` VALUES(1,1,'2026-09-10T00:00:00Z')");
    assertSameValue('MIGRATION_TRANSACTION_ACTIVE', HistorySchema::apply($db)['reason'], 'DDL must not implicitly commit application work');
    $db->rollback();
    assertSameValue(0, (int)$db->query("SELECT COUNT(*) FROM `$revisions`")->fetch_column(), 'caller retained transaction');
    assertSameValue(true, $absent('') && !MariaDbSchemaInspector::tableExists($db, $marker), 'no early DDL');
    assertSameValue(['applied'=>true], HistorySchema::apply($db), 'clean install');
    assertSameValue(true, $absent('alt_') && !MariaDbSchemaInspector::tableExists($db, 'alt_'.$marker), 'other prefix untouched');
    assertSameValue(0, (int)$db->query("SELECT COUNT(*) FROM `$marker`")->fetch_column(), 'no active generation');
    assertSameValue(['applied'=>false], HistorySchema::apply($db), 'repeat on empty source');

    $db->query("ALTER TABLE `alt_$revisions` ADD history_version BIGINT UNSIGNED NULL");
    $db->query("INSERT INTO `alt_$revisions` VALUES(9,4,'2026-09-10T00:00:00Z',18)");
    assertSameValue(['applied'=>true], HistorySchema::apply($db, 'alt_'), 'resume after ADD');
    $db->query("INSERT INTO `alt_$marker` VALUES (1,UNHEX(REPEAT('ab',16)))");
    assertSameValue(['applied'=>false], HistorySchema::apply($db, 'alt_'), 'no reinitialization');
    assertSameValue(18, (int)$db->query("SELECT history_version FROM `alt_$revisions`")->fetch_column(), 'counter preserved');
    assertSameValue(str_repeat('AB',16), $db->query("SELECT HEX(generation) FROM `alt_$marker`")->fetch_column(), 'generation preserved');
    $db->query("INSERT INTO `alt_$marker` VALUES (2,UNHEX(REPEAT('cd',16)))");
    assertSameValue('SCHEMA_MIGRATION_CONFLICT', HistorySchema::apply($db, 'alt_')['reason'], 'ambiguous generation refused');
    assertSameValue(2, (int)$db->query("SELECT COUNT(*) FROM `alt_$marker`")->fetch_column(), 'no automatic choice of generation');
    $db->query("DELETE FROM `alt_$marker` WHERE singleton=1");
    assertSameValue('SCHEMA_MIGRATION_CONFLICT', HistorySchema::apply($db, 'alt_')['reason'], 'wrong singleton refused');
    $db->query("UPDATE `alt_$marker` SET singleton=1");
    $db->query("ALTER TABLE `alt_$revisions` DROP COLUMN history_version");
    assertSameValue('SCHEMA_MIGRATION_CONFLICT', HistorySchema::apply($db, 'alt_')['reason'], 'cannot repair a previously initialized source');
    assertSameValue(true, $absent('alt_'), 'no silent repair');

    $db->query("ALTER TABLE `$revisions` DROP COLUMN history_version");
    assertSameValue(['applied'=>true], HistorySchema::apply($db), 'resume with empty marker table');
    $db->query("ALTER TABLE `$revisions` DROP COLUMN history_version");
    $db->query("ALTER TABLE `$marker` ADD stray INT");
    assertSameValue('SCHEMA_MIGRATION_CONFLICT', HistorySchema::apply($db)['reason'], 'malformed marker refused before ADD');
    assertSameValue(true, $absent(''), 'marker conflict leaves revisions untouched');
    $db->query("DROP TABLE `$marker`");
    $db->query("ALTER TABLE `$revisions` ADD history_version BIGINT NULL");
    assertSameValue('SCHEMA_MIGRATION_CONFLICT', HistorySchema::apply($db)['reason'], 'signed counter not compatible');
    assertSameValue(false, MariaDbSchemaInspector::tableExists($db, $marker), 'no marker on invalid source');
    echo "PASS opt-in inspection history migration: locks, prefixes, resume, drift and preservation\n";
} finally {
    if (isset($other)) $other->close();
    if (isset($db)) $db->close();
    $admin->query("DROP DATABASE `$name`");
    $admin->close();
}
