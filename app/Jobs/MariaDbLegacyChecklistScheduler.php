<?php
declare(strict_types=1);

namespace FMonitor2\Jobs;

final readonly class MariaDbLegacyChecklistScheduler
{
    public const JOB_TYPE = 'legacy.checklist.sync';
    private const SCHEDULE = 'legacy-checklist-hourly-v1';

    use MariaDbHourlySyncSchedule;
}
