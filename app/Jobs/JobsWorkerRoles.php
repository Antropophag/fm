<?php
declare(strict_types=1);
namespace FMonitor2\Jobs;

/** The deployment selects a topology for all processes and a claim role per worker. */
final readonly class JobsWorkerRoles
{
    private function __construct(public bool $split, private ?string $role) {}

    public static function fromEnvironment(): self
    {
        $split = match (getenv('FMONITOR_JOBS_MODE')) {
            false, 'single' => false,
            'split' => true,
            default => throw new \InvalidArgumentException('Invalid jobs mode.'),
        };
        $role = getenv('FMONITOR_JOBS_WORKER_ROLE');
        if ($role !== false && !in_array($role, $split ? ['mail','non-mail'] : ['all'], true)) {
            throw new \InvalidArgumentException('Invalid worker role.');
        }
        return new self($split, $role === false ? null : $role);
    }

    public function claimRole(): string
    {
        if (!$this->split) return 'all';
        return $this->role ?? throw new \InvalidArgumentException('Split worker requires a role.');
    }

    public function isMail(): bool
    {
        return $this->role === 'mail';
    }

    public function workerId(string $instance): string
    {
        return ($this->split ? 'non-mail:' : 'worker:').$instance;
    }

    public function mailId(string $instance): ?string
    {
        return $this->split ? 'mail:'.$instance : null;
    }
}
