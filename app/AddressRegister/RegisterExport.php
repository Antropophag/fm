<?php
declare(strict_types=1);
namespace FMonitor2\AddressRegister;

final class RegisterExport
{
    public static function headers(array $visible): array
    {
        $columns = Columns::catalogue();
        return array_map(static fn(string $key): string => $columns[$key]['label'], $visible);
    }

    public static function rows(array $visible, iterable $objects): \Generator
    {
        foreach ($objects as $object) {
            $row = [];
            foreach ($visible as $key) $row[] = self::cell($key, $object[$key] ?? null);
            yield $row;
        }
    }

    private static function cell(string $key, mixed $value): string|int|float|\DateTimeImmutable|null
    {
        if ($value === null || $value === '') return null;
        if (is_bool($value)) return $value ? 'Да' : 'Нет';
        if (is_array($value)) return implode(', ', $value);
        if (str_ends_with($key, 'Date')) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$value);
            if ($date && $date->format('Y-m-d') === $value) return $date;
        }
        if (in_array($key, ['completionProgress','floors','stops','weight','speed','contractNormDays'], true)) {
            $number = str_replace(',', '.', (string)$value);
            if (is_numeric($number)) return $number + 0;
        }
        return (string)$value;
    }
}
