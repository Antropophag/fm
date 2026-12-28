<?php
declare(strict_types=1);
namespace FMonitor2\Jobs;

/** One consumer per container. Docker replaces its private /dev/shm on restart. */
final class JobDrain
{
    public function __construct(private string $path = '/dev/shm/fm2-drain') {}

    /** Called by manage under the existing project lock, never by HTTP. */
    public function control(string $operation, string $owner): string
    {
        if (!preg_match('/\A[0-9a-f]{32}\z/', $owner)) throw new \InvalidArgumentException();
        $now = hrtime(true);
        $current = $this->request($now);
        if ($operation === 'cancel') {
            if ($current === $owner) unlink($this->path);
            return 'cancelled';
        }
        if ($operation !== 'poll' || ($current !== null && $current !== $owner)) {
            throw new \RuntimeException('Conflicting drain request');
        }
        if ($current === null && is_file($this->path . '.ack') && !unlink($this->path . '.ack')) {
            throw new \RuntimeException('Cannot reset drain acknowledgement');
        }
        // Bound a lost controller even on SIGKILL. Reserve time for sequential stops.
        $value = $owner . ':' . ($now + 360_000_000_000);
        if (file_put_contents($this->path . '.new', $value) !== strlen($value)
            || !rename($this->path . '.new', $this->path)) throw new \RuntimeException('Drain unavailable');
        return $current === $owner && @file_get_contents($this->path . '.ack') === $owner ? 'idle' : 'waiting';
    }

    /** Acknowledge only between attempts, after settlement. Never interrupt a handler. */
    public function paused(?OtizDisplayScheduler $display = null): bool
    {
        $owner = $this->request(hrtime(true));
        if ($owner === null) return false;
        if ($display === null || $display->drained(hrtime()[0])) {
            file_put_contents($this->path . '.ack', $owner);
        }
        return true;
    }

    private function request(int $now): ?string
    {
        $value = @file_get_contents($this->path);
        if (!is_string($value) || !preg_match('/\A([0-9a-f]{32}):([0-9]+)\z/', $value, $parts)) return null;
        return (int)$parts[2] > $now ? $parts[1] : null;
    }
}
