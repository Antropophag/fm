<?php
declare(strict_types=1);

namespace FMonitor2\Jobs;

final readonly class MariaDbOsTicketScheduler
{
    public const JOB_TYPE = 'osticket.sync';
    private const SCHEDULE = 'osticket-hourly-v1';

    use MariaDbHourlySyncSchedule;
}
