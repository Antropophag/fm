<?php
declare(strict_types=1);

namespace FMonitor2\Jobs;

/** @internal Before the scheduled minute only the previous Moscow hour is due. */
final class MoscowHourlySlot
{
    public static function latestDue(string $nowUtc, int $minute): \DateTimeImmutable
    {
        $local = (new \DateTimeImmutable(JobValues::date($nowUtc)))->setTimezone(new \DateTimeZone('Europe/Moscow'));
        $due = $local->setTime((int)$local->format('H'), $minute);
        return $due > $local ? $due->modify('-1 hour') : $due;
    }
}
