<?php
declare(strict_types=1);

namespace FMonitor2\EquipmentReclamation;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class OsTicketRecord
{
    private const INVALID = 'OSTICKET_INVALID_RECORD';
    private const TIMESTAMP = 'Y-m-d H:i:s';
    private const FACTORY_NUMBER = '/^[0-9]{5}\.[0-9]{2}$/D';

    public static function included(string $category): bool
    {
        return in_array($category, [
            'Рекламации', 'Повторная рекламация', 'Рекламации / ОК1',
            'Рекламации ECLD', 'ОК1 Повторная', 'Претензии/Монтаж/Фонды',
        ], true);
    }

    public static function factoryNumbers(string $field): array
    {
        $field = preg_replace('/\h*\.\h*/u', '.', $field);
        if ($field === null) throw new DomainException(self::INVALID);
        return array_values(preg_grep(self::FACTORY_NUMBER, preg_split('~[\s,;/]+~u', $field)));
    }

    public static function moscowTime(string $value, bool $display = false): string
    {
        $formats = $display ? ['d.m.Y H:i:s', 'd.m.Y H:i', self::TIMESTAMP] : [self::TIMESTAMP];
        foreach ($formats as $format) {
            $date = self::parse($value, $format, 'Europe/Moscow');
            if ($date !== null) return $date->setTimezone(new DateTimeZone('UTC'))->format(self::TIMESTAMP);
        }
        throw new DomainException(self::INVALID);
    }

    private static function parse(string $value, string $format, string $zone): ?DateTimeImmutable
    {
        if (str_contains($value, "\0")) return null;
        $date = DateTimeImmutable::createFromFormat('!'.$format, $value, new DateTimeZone($zone));
        return $date && $date->format($format) === $value && (int)$date->format('Y') >= 1000 ? $date : null;
    }

    /** Missing timestamps of the last modification remain unknown, never the fetch time or creation time. */
    public static function normalize(array $record): array
    {
        $result = [];
        foreach (['number' => 64, 'category' => 255, 'status' => 255, 'reason' => 2048] as $key => $limit) {
            $value = $record[$key] ?? null;
            if (!is_string($value) || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', $value) !== 0) {
                throw new DomainException(self::INVALID);
            }
            $value = trim(preg_replace('/\s+/u', ' ', $value));
            if (($key !== 'reason' && $value === '') || mb_strlen($value, 'UTF-8') > $limit) {
                throw new DomainException(self::INVALID);
            }
            $result[$key] = $value;
        }
        $id = $record['ticketId'] ?? null;
        if (!array_key_exists('ticketId', $record) || ($id !== null && (!is_int($id) || $id < 1))) {
            throw new DomainException(self::INVALID);
        }
        foreach (['createdAt', 'updatedAt', 'closedAt'] as $key) {
            if (!array_key_exists($key, $record)) throw new DomainException(self::INVALID);
            $date = $record[$key];
            if ($date === null && $key !== 'createdAt') continue;
            if (!is_string($date) || self::parse($date, self::TIMESTAMP, 'UTC') === null || $date < $record['createdAt']) {
                throw new DomainException(self::INVALID);
            }
        }
        $numbers = $record['factoryNumbers'] ?? null;
        if (!is_array($numbers) || !array_is_list($numbers)) throw new DomainException(self::INVALID);
        foreach ($numbers as $number) {
            if (!is_string($number) || !preg_match(self::FACTORY_NUMBER, $number)) throw new DomainException(self::INVALID);
        }
        $numbers = array_unique($numbers);
        sort($numbers, SORT_STRING);
        return [
            'number' => $result['number'], 'ticketId' => $id, 'category' => $result['category'],
            'status' => $result['status'], 'reason' => $result['reason'], 'createdAt' => $record['createdAt'],
            'updatedAt' => $record['updatedAt'], 'closedAt' => $record['closedAt'], 'factoryNumbers' => $numbers,
        ];
    }
}
