<?php
declare(strict_types=1);

namespace FMonitor2\Jobs;

final class MariaDbOsTicketScheduler
{
    public const JOB_TYPE = 'osticket.sync';
    private const MINUTE = 15;
    private const SCHEDULE = 'osticket-hourly-v1';

    use MariaDbHourlySyncSchedule;
}
