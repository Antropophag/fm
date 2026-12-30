<?php

declare(strict_types=1);

namespace FMonitor2\InspectionEvidence;

/** Both adapters use the same operation and snapshot wire format. */
final class MariaDbInspectionAppend
{
    public static function enabled(): bool
    {
        return match (getenv('FMONITOR_INSPECTION_WRITE_MODE')) {
            false, 'direct' => false,
            'atomic' => true,
            default => throw new \RuntimeException('Unknown inspection write mode.'),
        };
    }

    public static function sql(string $prefix): string
    {
        return "CALL `{$prefix}fm2_append_inspection`(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
    }

    public static function snapshots(array $selected): string
    {
        $rows = [];
        foreach ($selected as $row) {
            $rows[] = [$row['tabId'], $row['fio'], $row['position'], $row['employmentStatus'],
                $row['dismissalEffectiveAt'], $row['sourceUpdatedAt']];
        }
        return json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
