<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;

/** @internal The same immutable work identity for accrual and historical admission. */
final class ChecklistWorkRevision
{
    public static function hash(int $case, int $item, int $share, string $completion, string $operation, array $rows): string
    {
        $basis = [
            'caseId' => $case,
            'itemId' => $item,
            'shareBp' => $share,
            'activeOperationId' => $completion,
            'attributionOperationId' => $operation,
            'attribution' => array_map(static fn(array $row): array => array_map(
                static fn($value) => $value === null ? null : (string)$value, $row
            ), $rows),
        ];
        return hash('sha256', json_encode($basis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
