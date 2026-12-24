<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/PreopeningFixture.php';

use FMonitor2\InstallationProcess\OtizHistorySchemaMigration as History;

$fixture = new PreopeningFixture(dirname(__DIR__, 2));
try {
    $db = $fixture->db;
    // Minimal sources in a separate namespace; canonical sources are covered by admission_history_001.
    $p = 'resume_';
    $ops = $p.'fm2_checklist_operations';
    $markers = $p.'fm2_otiz_history_markers';
    $db->query("CREATE TABLE `$ops` (client_operation_id INT PRIMARY KEY, installation_case_id BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB");
    $db->query("CREATE TABLE `{$p}fm2_checklist_operation_installers` (client_operation_id INT PRIMARY KEY) ENGINE=InnoDB");
    $tokens = static fn() => array_column($db->query("SELECT case_id, HEX(generation) token FROM `$markers` ORDER BY case_id")->fetch_all(MYSQLI_ASSOC), 'token', 'case_id');
    $expectFailure = static function (callable $check, string $reason): void {
        try { $check(); } catch (RuntimeException $error) {
            assertSameValue($reason, $error->getMessage(), 'precise migration diagnostic');
            return;
        }
        throw new TestFailure('Expected '.$reason);
    };
    assertSameValue(true, History::apply($db, $p)['applied'], 'empty installation');
    assertSameValue([0], array_keys($tokens()), 'empty source only needs an epoch');
    $names = array_keys(iterator_to_array(History::triggers($p)));
    for ($step = 0; $step <= count($names); ++$step) {
        $epoch = $tokens()[0];
        $db->query("DELETE FROM `$markers`");
        foreach (array_slice($names, $step) as $name) $db->query("DROP TRIGGER `$name`");
        if ($step >= 2) {
            $db->query("INSERT INTO `{$p}fm2_checklist_operation_installers` VALUES ($step)");
            assertSameValue([], $tokens(), 'orphan cannot publish an epoch between DDL steps');
        }
        $expectFailure(fn() => History::assertReadable($db, $p), 'OTIZ_HISTORY_EPOCH_MISSING');
        History::apply($db, $p);
        assertSameValue(true, $tokens()[0] !== $epoch, 'resume creates fresh epoch after step '.$step);
        assertSameValue(false, History::apply($db, $p)['applied'], 'empty repeat');
    }
    $db->query("DROP TRIGGER `{$names[0]}`");
    $db->query("CREATE TRIGGER `{$names[0]}` AFTER INSERT ON `$ops` FOR EACH ROW SET @ignored=1");
    $expectFailure(fn() => History::apply($db, $p), 'OTIZ_HISTORY_TRIGGER_MISMATCH');
    $db->query("INSERT INTO `$ops` SELECT seq, seq FROM seq_1_to_1001");
    $db->query("DROP TRIGGER `{$names[0]}`");
    $db->query("DELETE FROM `$markers`");
    $db->query("CREATE TRIGGER pause_backfill BEFORE INSERT ON `$markers` FOR EACH ROW BEGIN
        IF NEW.case_id=501 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='STOP_AFTER_BATCH'; END IF; END");
    $expectFailure(fn() => History::apply($db, $p), 'STOP_AFTER_BATCH');
    $db->query('DROP TRIGGER pause_backfill');
    assertSameValue(range(0, 500), array_keys($tokens()), 'first batch durable');
    $expectFailure(fn() => History::assertCompatible($db, $p), 'OTIZ_HISTORY_BACKFILL_INCOMPLETE');
    $env = $fixture->environment();
    $writer = new mysqli($env['FMONITOR_DB_HOST'], $fixture->dmlUser, $fixture->dmlPassword, $fixture->database, (int)$env['FMONITOR_DB_PORT']);
    $writer->query("UPDATE `$ops` SET installation_case_id=1002 WHERE client_operation_id=750");
    $before = $tokens();
    assertSameValue(true, isset($before[750], $before[1002]), 'DML writer marks both sides between batches');
    History::apply($db, $p);
    assertSameValue([], array_diff_assoc($before, $tokens()), 'resume preserves committed generations');
    assertSameValue(range(0, 1002), array_keys($tokens()), 'all batches complete');
    History::assertReadable($writer, $p);
    $writer->close();
    // Same SQL, but a definer without TRIGGER must never pass strict verification.
    $name = $names[0];
    [$source, $event, $body] = iterator_to_array(History::triggers($p))[$name];
    $db->query("DROP TRIGGER `$name`");
    $db->query("CREATE DEFINER='{$fixture->dmlUser}'@'%' TRIGGER `$name` AFTER $event ON `$source` FOR EACH ROW $body");
    $expectFailure(fn() => History::assertCompatible($db, $p), 'OTIZ_HISTORY_TRIGGER_MISMATCH');
    echo "admission_history_migration_001_test: OK\n";
} finally {
    $fixture->close();
}
