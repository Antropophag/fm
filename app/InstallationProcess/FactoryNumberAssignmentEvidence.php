<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Extra vetoes, never tie-breakers: no row is eliminated to manufacture uniqueness. */
final class FactoryNumberAssignmentEvidence
{
    private const MAX_EARLY_DAYS = 90;

    public static function addressConflict(array $row): bool
    {
        $survey = self::address($row['rawAddress'] ?? null);
        return $survey === '' || $survey !== self::address($row['orderAddress'] ?? null);
    }

    private static function address(mixed $value): string
    {
        if (!is_string($value)) return '';
        return trim((string) preg_replace('/^\d{6},\s*/u', '', trim($value)));
    }

    public static function dateReason(array $object, array $row): ?string
    {
        if (!array_key_exists('acceptanceDate', $row)) return 'order_evidence_missing';
        $act = $row['acceptanceDate'];
        if ($act === null || $act === '0001-01-01') return null;
        $accepted = self::date($act);
        $start = self::date($object['actualStartDate'] ?? $object['plannedStartDate'] ?? null);
        if ($accepted === null || $start === null) return 'acceptance_date_unknown';
        return $accepted < $start && $accepted->diff($start)->days > self::MAX_EARLY_DAYS
            ? 'early_acceptance' : null;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return null;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
