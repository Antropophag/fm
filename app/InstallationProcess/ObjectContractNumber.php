<?php
declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

final class ObjectContractNumber
{
    public static function normalize(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match('/[\p{C}\p{Zl}\p{Zp}]/u', $value)) {
            throw new \InvalidArgumentException('Invalid object contract number.');
        }
        $number = preg_replace('/^\s+|\s+$/u', '', $value);
        if ($number === null || mb_strlen($number) > 255 || !preg_match('/[1-9]/', $number)) {
            throw new \InvalidArgumentException('Object contract number required.');
        }
        return $number;
    }

    public static function fromSnapshot(array $payload): ?string
    {
        try {
            return self::normalize($payload['contract']['number'] ?? null);
        } catch (\InvalidArgumentException) {
            // Legacy snapshots can predate the contract field. Never invent a number.
            return null;
        }
    }
}
