<?php
declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

/** Контракт v2: сведения №05 и ТМЦ проверяются отдельно, без вычисления факта. */
final class RskrDesignFacts
{
    public static function validate(string $kind, mixed $facts): void
    {
        self::ensure(is_array($facts));
        if ($kind === 'replacement') {
            self::materials($facts);
            return;
        }
        $dates = ['contractStart','contractEnd','plan08Start','plan08End',
            'psdPlanStart','psdPlanEnd','psdActualStart','psdActualEnd','firstAct','lastAct'];
        $unknown = ['tzkPlanStart','tzkPlanEnd','tzkActualStart','tzkActualEnd'];
        self::keys($facts, [...$dates,...$unknown,'act']);
        foreach ($unknown as $key) self::ensure($facts[$key] === null);
        foreach ($dates as $key) self::date($facts[$key], str_starts_with($key, 'contract'));
        self::ensure($facts['act'] === null || is_bool($facts['act']));
    }

    private static function materials(array $facts): void
    {
        if (in_array($facts['result'] ?? null, ['missing','conflict'], true)) {
            self::keys($facts, ['result']);
            return;
        }
        self::keys($facts, ['result','lines','psdStatus','psdChanged','tzkStatus','tzkChanged']);
        self::ensure($facts['result'] === 'matched' && is_array($facts['lines'])
            && array_is_list($facts['lines']) && $facts['lines'] !== []);
        $previous = 0;
        foreach ($facts['lines'] as $line) {
            self::ensure(is_int($line) && $line > $previous && $line <= 1048576);
            $previous = $line;
        }
        foreach (['psd','tzk'] as $prefix) {
            $status = $facts[$prefix.'Status'];
            self::ensure($status === null || (is_string($status) && trim($status) !== '' && strlen($status) <= 512));
            self::date($facts[$prefix.'Changed'], false, true);
        }
    }

    private static function date(mixed $value, bool $month, bool $time = false): void
    {
        if ($value === null) return;
        self::ensure(is_string($value));
        $format = match (true) {
            $month && strlen($value) === 7 => 'Y-m',
            $time && strlen($value) === 19 => 'Y-m-d\TH:i:s',
            default => 'Y-m-d',
        };
        $parsed = \DateTimeImmutable::createFromFormat('!'.$format, $value, new \DateTimeZone('UTC'));
        self::ensure($parsed !== false && $parsed->format($format) === $value);
    }

    private static function keys(array $facts, array $keys): void
    {
        self::ensure(count($facts) === count($keys) && !array_diff($keys, array_keys($facts)));
    }

    private static function ensure(bool $condition): void
    {
        if (!$condition) throw new \InvalidArgumentException('invalid_rskr_design_facts');
    }
}
