<?php
declare(strict_types=1);

use FMonitor2\InspectionEvidence\MariaDbInspectionAuthorization;
use FMonitor2\InstallationProcess\CanonicalMigrationApplication;
use FMonitor2\InstallationProcess\InspectionHistoryVersionSchemaMigration;
use FMonitor2\InstallationProcess\MariaDbYiiSchemaFingerprint;
use FMonitor2\InstallationProcess\ProductionPilotMigrationCatalogue;
use FMonitor2\Otiz\MariaDbNativeOtizAdmission;
use FMonitor2\Otiz\MariaDbOtizSettlementV2Access;
use yii\db\Connection;

require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/InspectionFixture.php';

$fixture = new InspectionFixture(dirname(__DIR__, 2));
$yii = null;
try {
    $fixture->open();
    $http = $fixture->http;
    $db = $http->db;
    $prefix = $http->p;
    $table = $prefix.'fm2_checklist_revisions';
    $env = $http->environment();
    $yii = new Connection([
        'dsn'=>'mysql:host='.$env['FMONITOR_DB_HOST'].';port='.$env['FMONITOR_DB_PORT'].';dbname='.$http->database,
        'username'=>$http->dmlUser, 'password'=>$http->dmlPassword, 'charset'=>'utf8mb4',
    ]);
    $auth = new MariaDbInspectionAuthorization($db, $prefix);
    $ready = static function (bool $expected) use ($auth, $yii, $prefix): void {
        assertSameValue($expected, $auth->schemaAvailable(), 'inspection authorization');
        assertSameValue($expected, MariaDbYiiSchemaFingerprint::queueFamiliesReady($yii, $prefix), 'queue readiness');
    };
    $facts = static fn(): array => [
        $http->rows('fm2_checklist_operations'),
        $http->rows('fm2_checklist_operation_installers'),
        $db->query("SELECT installation_case_id,revision_no,updated_at FROM `$table`")->fetch_all(),
    ];
    $csrf = InspectionFixture::csrf($fixture->page());
    $ready(true);
    InspectionFixture::result($fixture->send(InspectionFixture::operation(1, 0, 28), $csrf), 200, 'accepted');
    $before = $facts();
    $access = new MariaDbOtizSettlementV2Access($yii, $prefix);
    $native = new MariaDbNativeOtizAdmission($yii, $prefix);
    $expected = $native->display([4512]);
    assertSameValue('allow', $expected[4512]['decision'], 'valid signed roster and completed item');
    assertSameValue($expected, $access->displayAdmissions([4512]), 'baseline admission');

    // The ordinary catalogue and startup must not opt in on their own.
    assertSameValue(0, $db->query("SHOW COLUMNS FROM `$table` WHERE Field='history_version'")->num_rows, 'base shape');
    assertSameValue(['applied'=>true], InspectionHistoryVersionSchemaMigration::apply($db, $prefix), 'explicit expansion');
    assertSameValue($before, $facts(), 'additive change preserves history');
    assertSameValue($expected, $access->displayAdmissions([4512]), 'column alone cannot change admission');
    $second = InspectionFixture::operation(2, 1, 29);
    InspectionFixture::result($fixture->send($second, $csrf), 200, 'accepted');
    $ready(true);
    $accepted = $facts();
    InspectionFixture::result($fixture->send($second, $csrf), 200, 'duplicate');
    assertSameValue($accepted, $facts(), 'replay preserves facts');
    assertSameValue(null, $db->query("SELECT history_version FROM `$table`")->fetch_column(), 'no implicit trust');
    $repeat = CanonicalMigrationApplication::run($db, $prefix, ProductionPilotMigrationCatalogue::migrations());
    assertSameValue(0, $repeat['exitCode'], 'canonical installer accepts successor');
    assertSameValue([], $repeat['result']['appliedVersions'], 'no repair on repeat');

    // A populated counter is still not authority to change the admission path.
    $db->query("UPDATE `$table` SET history_version=17");
    $ready(true);
    assertSameValue($native->display([4512]), $access->displayAdmissions([4512]), 'populated version ignored');
    foreach ([
        'MODIFY history_version BIGINT NULL',
        'MODIFY history_version BIGINT UNSIGNED NOT NULL DEFAULT 0',
        'MODIFY history_version BIGINT UNSIGNED NULL DEFAULT 0',
        'MODIFY history_version BIGINT UNSIGNED NULL, ADD stray INT',
        'DROP COLUMN stray, ADD INDEX stray_index(history_version)',
    ] as $alter) {
        $db->query("ALTER TABLE `$table` $alter");
        $ready(false);
    }
    $third = InspectionFixture::operation(3, 2, 30);
    InspectionFixture::result($fixture->send($third, $csrf), 503, 'retryable');
    assertSameValue($accepted, $facts(), 'schema conflict leaves no partial evidence');
    $db->query("ALTER TABLE `$table` DROP INDEX stray_index, DROP COLUMN history_version");
    $db->query("DROP TABLE `{$prefix}fm2_checklist_generation`");
    $ready(true);
    InspectionFixture::result($fixture->send($third, $csrf), 200, 'accepted');
    assertSameValue($native->display([4512]), $access->displayAdmissions([4512]), 'admission after rollback');
    echo "PASS inspection history compatibility: HTTP, replay, admission, queue, installer, drift and rollback\n";
} finally {
    $yii?->close();
    $fixture->close();
}
