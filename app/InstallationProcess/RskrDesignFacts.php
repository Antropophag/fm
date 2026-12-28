<?php
declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

/** Сведения №05, ТМЦ и дополнительные источники независимы, факт не вычисляется. */
final class RskrDesignFacts
{
    public static function validate(string $kind, mixed $facts, ?array $v3Sources = null): void
    {
        self::ensure(is_array($facts));
        if ($kind === 'replacement') {
            if ($v3Sources !== null) {
                self::operations($facts['operations'] ?? null, $v3Sources);
                unset($facts['operations']);
            }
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

    private static function operations(mixed $values, array $sources): void
    {
        $dates = ['planStart','planEnd','actualStart','actualEnd','firstAct','lastAct'];
        self::ensure(is_array($values));
        self::keys($values, [...$dates,'progress','status','events','documents']);
        foreach ($dates as $key) self::date($values[$key], false);
        $progress = $values['progress'];
        self::ensure($progress === null || ((is_int($progress) || is_float($progress)) && $progress >= 0 && $progress <= 100));
        self::text($values['status'], 200);
        foreach (['events'=>'01','documents'=>'КР'] as $field=>$source) {
            $list = $values[$field];
            if (!isset($sources[$source])) {
                self::ensure($list === null);
                continue;
            }
            self::ensure(is_array($list) && array_is_list($list));
            foreach ($list as $item) {
                self::ensure(is_array($item));
                if ($field === 'events') {
                    self::keys($item, ['type','date','reason']);
                    self::ensure(in_array($item['type'], ['pause','resume','downtime'], true) && $item['date'] !== null);
                    self::text($item['reason'], 300);
                } else {
                    self::keys($item, ['type','date','number','status','created']);
                    self::ensure($item['type'] !== null);
                    self::text($item['type'], 300);
                    self::text($item['number'], 100);
                    self::text($item['status'], 100);
                    self::date($item['created'], false);
                }
                self::date($item['date'], false);
            }
        }
    }

    private static function text(mixed $value, int $limit): void
    {
        self::ensure($value === null || (is_string($value) && trim($value) !== '' && mb_check_encoding($value, 'UTF-8')
            && mb_strlen($value, 'UTF-8') <= $limit && preg_match('~://|www\.|mailto:~i', $value) === 0));
    }

    private static function date(mixed $value, bool $month, bool $time = false): void
    {
        if ($value === null) return;
        self::ensure(is_string($value) && !str_contains($value, "\0"));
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
