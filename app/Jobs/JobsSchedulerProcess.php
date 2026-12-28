<?php
declare(strict_types=1);
namespace FMonitor2\Jobs;

/** Foreground scheduler orchestration; transport is never constructed here. */
final class JobsSchedulerProcess
{
    private bool $stop=false;
    private \Closure $clock;
    public function __construct(private MariaDbWorkforceScheduler $scheduler,private ?OutboxDispatchScheduler $outbox,
        private MariaDbOrderDocumentLinksScheduler $documentLinks,
        private MariaDbWorkerHeartbeat $heartbeat,callable $clock,private string $identity,
        private ?MariaDbWeeklyFkrScheduler $weekly=null, private ?MariaDbEquipmentFactsScheduler $equipmentFacts=null,private ?MariaDbInstallerUtilizationScheduler $installerUtilization=null,private ?MariaDbFactoryNumberDailyScheduler$factoryNumbers=null,
        private ?MariaDbLegacyChecklistScheduler $legacyChecklist=null,
        private ?OtizDisplayScheduler $otizDisplay=null,
        private ?MariaDbOsTicketScheduler $osTicket=null)
    {
        $this->clock=\Closure::fromCallable($clock);
    }
    public function run(): array
    {
        pcntl_async_signals(true);$stop=function(): void{$this->stop=true;};
        pcntl_signal(SIGTERM,$stop);pcntl_signal(SIGQUIT,$stop);$last=null;
        $drain = new JobDrain();
        try {
            while(!$this->stop){
                $now=JobValues::date(($this->clock)());
                if($last===null||$now>=JobValues::plus($last,60)){$this->heartbeat->observe($this->identity,$now);$last=$now;}
                if ($drain->paused($this->otizDisplay)) {
                    usleep(1_000_000);
                    continue;
                }
                $this->scheduler->tick($now);$this->installerUtilization?->tick($now);$this->documentLinks->tick($now);$this->weekly?->tick($now);$this->equipmentFacts?->tick($now);$this->factoryNumbers?->tick($now);$this->legacyChecklist?->tick($now);
                $this->osTicket?->tick($now);
                $this->outbox?->enqueuePending();
                if(!$this->stop)$this->otizDisplay?->tick(hrtime()[0]);
                if(!$this->stop)usleep(1_000_000);
            }
        } finally {
            $this->otizDisplay?->stop();
        }
        return ['status'=>'stopped','exitCode'=>0];
    }
}
