<?php
declare(strict_types=1);

namespace FMonitor2\Jobs;

final class MariaDbLegacyChecklistScheduler
{
    public const JOB_TYPE = 'legacy.checklist.sync';
    private const MINUTE = 5;
    private const SCHEDULE = 'legacy-checklist-hourly-v1';

    use MariaDbHourlySyncSchedule;
}
