<?php
declare(strict_types=1);

use FMonitor2\Jobs\OtizDisplayScheduler;

require dirname(__DIR__).'/bootstrap.php';

$base = realpath(sys_get_temp_dir()).'/fm2-otiz-scheduler-'.bin2hex(random_bytes(6));
mkdir($base, 0700);
mkdir($base.'/fmonitor2', 0700);
$dir = $base.'/otiz-display';
$console = $base.'/yii';
$log = $base.'/scheduler.log';
ini_set('error_log', $log);
$secret = bin2hex(random_bytes(32));
putenv('FMONITOR_SESSION_STATE_ROOT='.$base.'/fmonitor2');
putenv('FMONITOR_OTIZ_DISPLAY_DIR='.$dir);
putenv('FMONITOR_OTIZ_DISPLAY_KEY='.$secret);
putenv('FMONITOR_PROCESS_TABLE_PREFIX=fixture_');
putenv('FMONITOR_SMTP_PASSWORD=private-fixture');
foreach (['HOST', 'PORT', 'NAME', 'USER', 'PASSWORD'] as $suffix) putenv('FMONITOR_DB_'.$suffix.'=fixture');
file_put_contents($console, <<<'PHP'
<?php
$dir = getenv('FMONITOR_OTIZ_DISPLAY_DIR');
if (array_slice($argv, 1) !== ['otiz-display/prepare', '--interactive=0']) exit(64);
if (strlen(getenv('FMONITOR_OTIZ_DISPLAY_KEY')) !== 64 || getenv('FMONITOR_PROCESS_TABLE_PREFIX') !== 'fixture_'
    || getenv('FMONITOR_SMTP_PASSWORD') !== false) exit(65);
foreach (['HOST', 'PORT', 'NAME', 'USER', 'PASSWORD'] as $suffix) if (getenv('FMONITOR_DB_'.$suffix) !== 'fixture') exit(65);
fwrite(STDERR, getenv('FMONITOR_OTIZ_DISPLAY_KEY'));
echo str_repeat('x', 100000);
file_put_contents($dir.'/runs', getmypid()."\n", FILE_APPEND);
while (!is_file($dir.'/finish')) usleep(10000);
$code = (int)file_get_contents($dir.'/finish');
if (getenv('FMONITOR_OTIZ_DISPLAY_REPORT') === '1') {
    $valid = $code === 0 && !is_file($dir.'/malformed');
    file_put_contents('php://fd/3', $valid ? "17 12 432\n" : getenv('FMONITOR_OTIZ_DISPLAY_KEY'));
}
exit($code);
PHP);
$wait = static function (callable $ready): void {
    $deadline = microtime(true) + 4;
    while (!$ready()) {
        if (microtime(true) >= $deadline) throw new TestFailure('Scheduler child did not reach expected state');
        usleep(10000);
    }
};
$runs = static fn(): array => is_file($dir.'/runs') ? file($dir.'/runs', FILE_IGNORE_NEW_LINES) : [];
$scheduler = null;
try {
    foreach ([null, 'false', '1', 'TRUE'] as $flag) {
        putenv('FMONITOR_OTIZ_DISPLAY_ENABLED'.($flag === null ? '' : '='.$flag));
        assertSameValue(null, OtizDisplayScheduler::fromEnvironment($console), 'only explicit true enables preparation');
    }
    putenv('FMONITOR_OTIZ_DISPLAY_ENABLED=true');
    $scheduler = OtizDisplayScheduler::fromEnvironment($console);
    $scheduler->tick(0);
    $wait(static fn(): bool => count($runs()) === 1);
    assertSameValue(0700, fileperms($dir) & 0777, 'private shared directory');
    assertSameValue(false, $scheduler->drained(63), 'active preparation prevents shutdown');
    file_put_contents($dir.'/finish', '0');
    $wait(static function () use ($scheduler, $log): bool {
        if (!$scheduler->drained(70)) return false;
        return is_file($log) && str_contains(file_get_contents($log), 'OTIZ_DISPLAY_PREPARE_OK');
    });
    assertSameValue(true, str_contains(file_get_contents($log), 'OTIZ_DISPLAY_PREPARE_OK processed=17 published=12 duration_ms=432'), 'only numeric build report reaches scheduler');
    assertSameValue(true, $scheduler->drained(3670), 'drain cannot start another preparation');
    $scheduler->tick(3669);
    assertSameValue(1, count($runs()), 'delay starts at completion, not at launch');
    file_put_contents($dir.'/finish', '69');
    $scheduler->tick(3670);
    $wait(static function () use ($scheduler, $log): bool {
        $scheduler->tick(3671);
        return str_contains(file_get_contents($log), 'OTIZ_DISPLAY_PREPARE_FAILED');
    });
    assertSameValue(false, str_contains(file_get_contents($log), 'OTIZ_DISPLAY_PREPARE_STALE'), 'one failure does not trigger a stale warning');
    unlink($dir.'/finish');
    $scheduler->tick(7270);
    assertSameValue(2, count($runs()), 'failed run has the same cooldown');
    $scheduler->tick(7271);
    $wait(static fn(): bool => count($runs()) === 3);
    $pid = (int)$runs()[2];
    $scheduler->tick(7870);
    assertSameValue(true, posix_kill($pid, 0), 'no early timeout');
    $wait(static function () use ($scheduler, $pid): bool {
        $scheduler->tick(7871);
        return !@posix_kill($pid, 0);
    });
    assertSameValue(true, str_contains(file_get_contents($log), 'OTIZ_DISPLAY_PREPARE_TIMEOUT'), 'bounded timeout');
    assertSameValue(1, substr_count(file_get_contents($log), 'OTIZ_DISPLAY_PREPARE_STALE'), 'consecutive unsuccessful builds warn once');
    $scheduler->tick(50000);
    $wait(static fn(): bool => count($runs()) === 4);
    $pid = (int)$runs()[3];
    $scheduler->stop();
    assertSameValue(false, @posix_kill($pid, 0), 'shutdown reaps child');
    touch($dir.'/malformed');
    file_put_contents($dir.'/finish', '0');
    $scheduler->tick(50001);
    $wait(static function () use ($scheduler, $log): bool {
        $scheduler->tick(50002);
        return substr_count(file_get_contents($log), 'OTIZ_DISPLAY_PREPARE_OK') === 2;
    });
    assertSameValue(1, substr_count(file_get_contents($log), 'processed='), 'invalid telemetry does not replace the child outcome or reach logs');
    chmod($dir, 0755);
    $scheduler = OtizDisplayScheduler::fromEnvironment($console);
    $scheduler->tick(0);
    assertSameValue(2, substr_count(file_get_contents($log), 'OTIZ_DISPLAY_PREPARE_FAILED'), 'insecure directory rejected before launch');
    $scheduler->stop();
    assertSameValue(0755, fileperms($dir) & 0777, 'insecure existing directory is never repaired');
    assertSameValue(5, count($runs()), 'insecure directory must not start a child');
    assertSameValue(false, str_contains(file_get_contents($log), $secret), 'no child stderr in scheduler log');
    echo "PASS: opt-in, nonblocking preparation, cooldown, timeout, shutdown and private directory\n";
} finally {
    ini_restore('error_log');
    $scheduler?->stop();
    foreach (glob($dir.'/*') ?: [] as $file) unlink($file);
    if (is_dir($dir)) rmdir($dir);
    foreach ([$console, $log] as $file) if (is_file($file)) unlink($file);
    rmdir($base.'/fmonitor2');
    rmdir($base);
}
