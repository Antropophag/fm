<?php
declare(strict_types=1);

namespace FMonitor2\Jobs;

use FMonitor2\Otiz\OtizDisplayProjection;

/** A local, replaceable index must not occupy the shared queue worker or delay heartbeats. */
final class OtizDisplayScheduler
{
    private const INTERVAL_SECONDS = 3600;
    private const TIMEOUT_SECONDS = 600;
    private const CHILD_ENV = [
        'FMONITOR_DB_HOST', 'FMONITOR_DB_PORT', 'FMONITOR_DB_NAME', 'FMONITOR_DB_USER', 'FMONITOR_DB_PASSWORD',
        'FMONITOR_PROCESS_TABLE_PREFIX', 'FMONITOR_OTIZ_DISPLAY_DIR', 'FMONITOR_OTIZ_DISPLAY_KEY',
        'FMONITOR_OTIZ_HISTORY_CONTROL', 'FMONITOR_OTIZ_HISTORY_SOURCE', 'FMONITOR_OTIZ_HISTORY_DIR',
        'FMONITOR_INSPECTION_WRITE_MODE',
    ];

    /** @var resource|null */
    private $child = null;
    /** @var resource|null */
    private $report = null;
    private int $failures = 0;
    private int $nextRun = 0;
    private int $deadline = 0;
    private bool $timedOut = false;

    private function __construct(private readonly string $console) {}

    public static function fromEnvironment(string $console): ?self
    {
        return getenv('FMONITOR_OTIZ_DISPLAY_ENABLED') === 'true' ? new self($console) : null;
    }

    public function tick(int $monotonicSeconds): void
    {
        $metrics = '';
        try {
            if ($this->child === null) {
                if ($monotonicSeconds < $this->nextRun) return;
                $this->start();
                $this->deadline = $monotonicSeconds + self::TIMEOUT_SECONDS;
                $this->timedOut = false;
                return;
            }
            $status = proc_get_status($this->child);
            if ($status['running']) {
                if ($monotonicSeconds >= $this->deadline && !$this->timedOut) {
                    $this->timedOut = proc_terminate($this->child, SIGKILL);
                }
                return;
            }
            $outcome = $this->timedOut ? 'TIMEOUT' : ($status['exitcode'] === 0 ? 'OK' : 'FAILED');
            if ($outcome === 'OK') {
                $line = stream_get_contents($this->report, 64);
                if (is_string($line) && preg_match('/\A(\d{1,18}) (\d{1,18}) (\d{1,9})\n\z/', $line, $parts)
                    && (int)$parts[2] <= (int)$parts[1]) {
                    $metrics = " processed=$parts[1] published=$parts[2] duration_ms=$parts[3]";
                }
            }
            $this->closeChild();
        } catch (\Throwable) {
            $this->stop();
            $outcome = 'FAILED';
        }
        $this->nextRun = $monotonicSeconds + self::INTERVAL_SECONDS;
        error_log('OTIZ_DISPLAY_PREPARE_'.$outcome.$metrics);
        $this->failures = $outcome === 'OK' ? 0 : $this->failures + 1;
        if ($this->failures === 2) error_log('OTIZ_DISPLAY_PREPARE_STALE');
    }

    private function start(): void
    {
        foreach (['proc_open', 'proc_get_status', 'proc_terminate', 'proc_close'] as $function) {
            if (!function_exists($function)) throw new \RuntimeException();
        }
        // Only provision the dedicated sibling on the private state volume, outside state backups.
        $root = getenv('FMONITOR_SESSION_STATE_ROOT');
        $dir = getenv('FMONITOR_OTIZ_DISPLAY_DIR');
        if (is_string($root) && $root === realpath($root) && $dir === dirname($root).'/otiz-display'
            && !file_exists($dir) && !is_link($dir)) {
            $parent = @lstat(dirname($root));
            if (!$parent || $parent['mode'] !== 0040700 || $parent['uid'] !== posix_geteuid()) throw new \RuntimeException();
            @mkdir($dir, 0700);
        }
        if (OtizDisplayProjection::configured() === null) throw new \RuntimeException();

        $this->child = @proc_open(
            [PHP_BINARY, $this->console, 'otiz-display/prepare', '--interactive=0'],
            [0=>['file', '/dev/null', 'r'], 1=>['file', '/dev/null', 'w'], 2=>['file', '/dev/null', 'w'], 3=>['pipe', 'w']],
            $pipes, null, ['FMONITOR_OTIZ_DISPLAY_REPORT'=>'1'] + array_intersect_key(getenv(), array_flip(self::CHILD_ENV)),
        );
        if (!is_resource($this->child)) throw new \RuntimeException();
        $this->report = $pipes[3];
        stream_set_blocking($this->report, false);
    }

    public function drained(int $monotonicSeconds): bool
    {
        if ($this->child !== null) $this->tick($monotonicSeconds);
        return $this->child === null;
    }

    public function stop(): void
    {
        if (is_resource($this->child)) {
            if (proc_get_status($this->child)['running']) proc_terminate($this->child, SIGKILL);
            $this->closeChild();
        }
    }

    private function closeChild(): void
    {
        if (is_resource($this->report)) fclose($this->report);
        $this->report = null;
        proc_close($this->child);
        $this->child = null;
    }
}
