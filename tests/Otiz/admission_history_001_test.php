<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';

use FMonitor2\InspectionEvidence\MariaDbLegacyChecklistSync;
use FMonitor2\InstallationProcess\OtizHistorySchemaMigration as History;

$fixture = new InspectionFixture(dirname(__DIR__, 2));
try {
    $fixture->open();
    $http = $fixture->http;
    $db = $http->db;
    $p = $http->p;
    $operations = $p.'fm2_checklist_operations';
    $installers = $p.'fm2_checklist_operation_installers';
    $markers = $p.'fm2_otiz_history_markers';
    $env = $http->environment();
    $connect = static fn() => new mysqli($env['FMONITOR_DB_HOST'], $env['FMONITOR_DB_USER'],
        $env['FMONITOR_DB_PASSWORD'], $http->database, (int)$env['FMONITOR_DB_PORT']);
    $other = $connect();
    $versions = static fn(mysqli $c): array => array_column($c->query(
        "SELECT case_id,HEX(generation) token FROM `$markers` ORDER BY case_id"
    )->fetch_all(MYSQLI_ASSOC), 'token', 'case_id');
    $csrf = InspectionFixture::csrf($fixture->page());
    $send = static function(int $seq, int $rev, int $item) use ($fixture, $csrf): array {
        $op = InspectionFixture::operation($seq, $rev, $item);
        $op['deviceTime'] = '2026-09-03T10:00:00+03:00';
        $op['installerTabIds'] = [7001];
        InspectionFixture::result($fixture->send($op, $csrf), 200, 'accepted');
        return $op;
    };
    $a = $send(22001, 0, 28)['clientOperationId'];
    $triggers = $db->query("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
        AND EVENT_OBJECT_TABLE IN ('$operations','$installers') AND TRIGGER_NAME LIKE '{$p}otiz_%' ORDER BY TRIGGER_NAME")->fetch_all();
    assertSameValue(6, count($triggers), 'all mutation paths registered');
    // Simulate each interrupted installation with a populated source and no epoch.
    foreach ($triggers as [$name]) {
        $db->query("DROP TRIGGER `$name`");
        assertSameValue('SCHEMA_MIGRATION_CONFLICT', History::apply($db, $p)['reason'] ?? '', 'drift rejected');
        $db->query("DELETE FROM `$markers`");
        History::apply($db, $p);
        History::assertCompatible($db, $p);
    }
    History::assertReadable($other, $p);
    $initial = $versions($db);
    assertSameValue(true, isset($initial[0], $initial[6101]), 'epoch and existing case backfilled');
    $changed = static function(array $before, array $expected, string $reason) use ($db, $versions): void {
        $now = $versions($db);
        assertSameValue([], array_diff_key($before, $now), 'no marker removed: '.$reason);
        assertSameValue($expected, array_keys(array_diff_assoc($now, $before)), $reason);
    };
    $change = static function(string $sql, array $expected, int $rows = 1) use ($db, $versions, $changed): void {
        $before = $versions($db);
        $db->query($sql);
        assertSameValue($rows, $db->affected_rows, 'fixture mutation affects expected source rows');
        $changed($before, $expected, 'only affected histories change');
    };
    $op = $send(22002, 1, 29);
    $b = $op['clientOperationId'];
    $changed($initial, [6101], 'actual checklist command advances history');
    $reader = [];
    assertSameValue(303, $http->login($reader, 95)['status'], 'read-only login');
    $page = $http->request('GET', '/pilot/objects/4512/checklist', [], $reader);
    assertSameValue(200, $page['status'], 'reader may open the checklist');
    $readerCsrf = InspectionFixture::csrf($page);
    $correction = InspectionFixture::operation(22003, 2, 28);
    $correction['type'] = 'item_installers_changed';
    $correction['installerTabIds'] = [7002];
    $c = $correction['clientOperationId'];
    $after = $versions($db);
    $facts = $http->facts();
    InspectionFixture::result($fixture->send($op, $csrf), 200, 'duplicate');
    assertSameValue(true, in_array($fixture->send($op, 'invalid-csrf')['status'], [400,403], true), 'CSRF rejected');
    InspectionFixture::result($fixture->send($correction, $readerCsrf, $reader), 403, 'rejected');
    assertSameValue($after, $versions($db), 'replay and rejected commands preserve history');
    assertSameValue(true, $facts === $http->facts(), 'replay and rejection append no facts');
    InspectionFixture::result($fixture->send($correction, $csrf), 200, 'accepted');
    $changed($after, [6101], 'authorized Yii installer correction advances history');

    // Use the fixture mirror as the legacy object directory; only the source journal is synthetic.
    $db->query("CREATE TEMPORARY TABLE `{$p}fm_install_checklists_values_log` (
        id INT, value_id INT, checklist_id INT, `value` INT, ctime DATETIME) ENGINE=InnoDB");
    $db->query("INSERT INTO `{$p}fm_install_checklists_values_log` VALUES (1,4512,30,1,'2026-09-04 10:00:00')");
    $sync = new MariaDbLegacyChecklistSync($other, $db, $p, $p.'fm_');
    $before = $versions($db);
    assertSameValue(1, $sync->sync('2026-09-10T10:00:00.000000Z')['completed'], 'legacy completion imported');
    $changed($before, [6101], 'legacy operation without installers advances history');
    $before = $versions($db);
    assertSameValue(0, $sync->sync('2026-09-10T10:00:00.000000Z')['completed'], 'legacy replay');
    $changed($before, [], 'unchanged source preserves history');
    $legacy = $db->query("SELECT client_operation_id FROM `$operations` WHERE item_id=30")->fetch_column();
    $change("UPDATE `$operations` SET installation_case_id=6201 WHERE client_operation_id='$legacy'", [6101,6201]);
    $device = MariaDbLegacyChecklistSync::DEVICE_ID;
    $import = static fn(string $id, int $case): string => "INSERT INTO `$operations`
        (installation_case_id,client_operation_id,device_installation_id,operation_type,section_id,item_id,
         actor_user_id,device_time,server_received_at,base_revision,accepted_revision,payload_json)
        VALUES ($case,'$id','$device','item_completed',1,30,0,'2026-09-04','2026-09-04',0,1,'{}')";
    $change("UPDATE `$operations` SET actor_user_id=73 WHERE client_operation_id='$legacy'", [6201]);
    $change("UPDATE `$operations` SET actor_user_id=0 WHERE client_operation_id='$legacy'", [6201]);
    $change("UPDATE `$operations` SET device_installation_id='{$op['deviceInstallationId']}' WHERE client_operation_id='$legacy'", [6201]);
    $change("UPDATE `$operations` SET device_installation_id='$device' WHERE client_operation_id='$legacy'", [6201]);
    $change("INSERT INTO `$installers` SELECT client_operation_id,7003,'Fixture','Installer','employed',
        NULL,'2026-09-04','payroll_historical_reconstruction' FROM `$operations` WHERE installation_case_id=6201", [6201]);
    $change("UPDATE `$installers` SET assignment_source='completion' WHERE client_operation_id='$legacy'", [6201]);
    $change("UPDATE `$installers` SET assignment_source='payroll_historical_reconstruction' WHERE client_operation_id='$legacy'", [6201]);
    $change("DELETE FROM `$operations` WHERE client_operation_id='$legacy'", [6201]);
    $change("UPDATE `$installers` SET installer_tab_id=7004 WHERE client_operation_id='$legacy'", [0]);
    $change($import($legacy, 6202), [6202]); // Reusing the identifier binds the surviving attribution.
    $change("UPDATE `$operations` SET client_operation_id='eeeeeeee-eeee-4eee-8eee-000000000098' WHERE client_operation_id='$legacy'", [6202]);
    $change("DELETE FROM `$installers` WHERE client_operation_id='$legacy'", [0]);

    $change("UPDATE `$operations` SET installation_case_id=6102 WHERE client_operation_id='$b'", [6101,6102]);
    $before = $http->facts();
    $db->begin_transaction();
    $change("UPDATE `$installers` SET client_operation_id='$legacy' WHERE client_operation_id='$b'", [0,6102]);
    $change("UPDATE `$installers` SET client_operation_id='$a',installer_tab_id=7006 WHERE client_operation_id='$legacy'", [0,6101]);
    $change("DELETE FROM `$operations` WHERE client_operation_id IN ('$a','$b')", [6101,6102], 2);
    $db->rollback();
    assertSameValue(true, $before === $http->facts(), 'rollback restores facts, per-case tokens and epoch');

    // The second statement must actually wait on the first transaction, not merely run later.
    $other->query('SET SESSION innodb_lock_wait_timeout=8');
    $waitingOn = static fn() => $db->query("SELECT l.lock_table FROM information_schema.INNODB_LOCK_WAITS w
        JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id
        JOIN information_schema.INNODB_TRX b ON b.trx_id=w.blocking_trx_id
        JOIN information_schema.INNODB_LOCKS l ON l.lock_id=w.requested_lock_id
        WHERE t.trx_mysql_thread_id={$other->thread_id} AND b.trx_mysql_thread_id=CONNECTION_ID()
        LIMIT 1")->fetch_column();
    $waitAndRelease = static function(string $sql, string $table, int $rows = 1) use ($db, $other, $waitingOn): void {
        // InnoDB status may briefly retain the previous wait for this pair of connections.
        $deadline = microtime(true) + 5;
        while ($waitingOn() !== false && microtime(true) < $deadline) usleep(100000);
        assertSameValue(false, $waitingOn(), 'previous wait cleared');
        $other->query($sql, MYSQLI_ASYNC);
        $deadline = microtime(true) + 5;
        do {
            $lock = $waitingOn();
            if ($lock !== false) break;
            usleep(100000);
        } while (microtime(true) < $deadline);
        $db->commit();
        $read = $errors = $reject = [$other];
        assertSameValue(1, mysqli_poll($read, $errors, $reject, 5), 'second writer completed');
        assertSameValue(true, $other->reap_async_query(), 'second writer succeeded');
        assertSameValue($rows, $other->affected_rows, 'second writer changed all expected facts');
        assertSameValue(true, str_contains((string)$lock, $table), 'expected wait on '.$table.', observed '.$lock);
    };

    // Bulk attribution reads the same operations in reverse order while they are being changed.
    $other->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $other->begin_transaction();
    $db->begin_transaction();
    $change("UPDATE `$operations` SET actor_user_id=actor_user_id+1 WHERE client_operation_id IN ('$a','$b')
        ORDER BY client_operation_id", [6101,6102], 2);
    $first = $versions($db);
    $waitAndRelease("INSERT INTO `$installers` SELECT client_operation_id,7005,'Fixture','Installer','employed',
        NULL,'2026-09-04','completion' FROM `$operations` WHERE client_operation_id IN ('$a','$b')
        ORDER BY client_operation_id DESC", $operations, 2);
    assertSameValue($first, $versions($db), 'only bulk operation changes are visible');
    $other->commit();
    $changed($first, [6101,6102], 'bulk installer commit advances both cases');
    $change("UPDATE `$installers` SET assignment_source='correction' WHERE installer_tab_id=7005", [6101,6102], 2);
    $change("DELETE FROM `$installers` WHERE installer_tab_id=7005", [6101,6102], 2);

    $snapshot = $connect();
    $history = static fn(mysqli $conn): array => [$versions($conn), $conn->query(
        "SELECT o.installation_case_id, o.client_operation_id, i.installer_tab_id FROM `$operations` o
         LEFT JOIN `$installers` i USING(client_operation_id) ORDER BY o.id,i.installer_tab_id"
    )->fetch_all()];
    $returnTab = 7002;
    foreach (['REPEATABLE READ'=>7011, 'READ COMMITTED'=>7012] as $level => $tab) {
        $other->query("SET SESSION TRANSACTION ISOLATION LEVEL $level");
        $snapshot->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $snapshot->begin_transaction(MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT);
        $old = $history($snapshot);
        $other->begin_transaction();
        assertSameValue($old, $history($other), 'writer takes initial snapshot');
        $db->begin_transaction();
        $change("UPDATE `$operations` SET installation_case_id=6103 WHERE client_operation_id='$b'", [6102,6103]);
        $first = $history($db);
        $waitAndRelease("UPDATE `$installers` SET installer_tab_id=$tab WHERE client_operation_id='$b'", $operations);
        assertSameValue($first, $history($db), 'only the move is visible before installer commit');
        $other->commit();
        $changed($first[0], [6103], "$level writer finds current parent despite earlier snapshot");
        assertSameValue($old, $history($snapshot), 'old snapshot keeps both old facts and tokens');
        $snapshot->commit();
        assertSameValue($history($db), $history($snapshot), 'fresh snapshot sees both commits');

        $db->begin_transaction();
        $change("UPDATE `$operations` SET installation_case_id=6102 WHERE client_operation_id='$b'", [6102,6103]);
        $first = $versions($db);
        $other->query("UPDATE `$operations` SET actor_user_id=actor_user_id+1 WHERE client_operation_id='$a'");
        $db->commit();
        $changed($first, [6101], 'independent writer commits without waiting for another case');

        // The two installers move in opposite directions between the same two cases.
        $other->begin_transaction();
        $db->begin_transaction();
        $change("UPDATE `$installers` SET client_operation_id='$b' WHERE client_operation_id='$c' AND installer_tab_id=$returnTab", [6101,6102]);
        $first = $versions($db);
        $waitAndRelease("UPDATE `$installers` SET client_operation_id='$c' WHERE client_operation_id='$b' AND installer_tab_id=$tab", $markers);
        assertSameValue($first, $versions($db), 'first transfer published before second');
        $other->commit();
        $changed($first, [6101,6102], 'opposite transfer replaces both tokens');

        assertSameValue([[$b, (string)$returnTab], [$c, (string)$tab]], $db->query(
            "SELECT client_operation_id,installer_tab_id FROM `$installers`
             WHERE client_operation_id IN ('$b','$c') ORDER BY client_operation_id"
        )->fetch_all(), 'both transferred installers survive');
        $returnTab = $tab;

        // RR locks the missing key; RC permits a parent commit before the orphan becomes visible.
        $missing = $level === 'READ COMMITTED' ? 'eeeeeeee-eeee-4eee-8eee-000000000100' : 'eeeeeeee-eeee-4eee-8eee-000000000101';
        $db->query("SET TRANSACTION ISOLATION LEVEL $level");
        $db->begin_transaction();
        $change("INSERT INTO `$installers` VALUES ('$missing',7010,'Fixture','Installer','employed',NULL,'2026-09-04','completion')", [0]);
        $other->begin_transaction();
        if ($level === 'READ COMMITTED') {
            $other->query($import($missing, 6203));
            $other->commit();
            $first = $versions($other);
            $db->commit();
            $changed($first, [0], 'late orphan invalidates even a newly committed parent');
        } else {
            $first = $versions($db);
            $waitAndRelease($import($missing, 6203), $operations);
            $other->commit();
            $changed($first, [6203], 'parent publishes after orphan commit');
        }
    }
    $db->query("DELETE FROM `$markers` WHERE case_id=6101");
    $before = $versions($db);
    History::apply($db, $p);
    $changed($before, [6101], 'resume fills only missing marker');
    $before = $versions($db);
    History::apply($db, $p);
    assertSameValue($before, $versions($db), 'reapply does not rewrite existing markers');
    History::renewEpoch($db, $p);
    $changed($before, [0], 'restore changes epoch');
    echo "admission_history_001_test: OK\n";
} finally {
    if (isset($snapshot)) $snapshot->close();
    if (isset($other) && $other->thread_id) $other->close();
    $fixture->close();
}
