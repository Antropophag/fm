<?php
declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

final class RskrHistoryInput
{
    public const V3 = 'rskr-plan-08-05-tmc/v3';
    private const V1 = 'rskr-plan-08-05/v1';
    private const V2 = 'rskr-plan-08-05-tmc/v2';
    private const REASONS = [
        'missing' => ['нет строки №08','нет строки №05'],
        'ambiguous' => ['неполный ключ перечня','несколько кандидатов','конфликт УНОМ','нет уникального ID работы'],
    ];

    public static function validate(array $input, string $received): array
    {
        self::keys($input, ['format','contract','year','snapshot','sources','rows']);
        self::sources($input['format'], $input['sources']);
        ksort($input['sources'], SORT_STRING);
        $stamp = $input['snapshot'];
        self::ensure(is_string($stamp) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(Z|[+-](?:0\d|1[0-3]):[0-5]\d|[+-]14:00)$/D', $stamp) === 1);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $stamp);
        self::ensure($date !== false && $date->format('Y-m-d\TH:i:s') === substr($stamp,0,19));
        $input['snapshot'] = gmdate('Y-m-d\TH:i:s\Z', $date->getTimestamp());
        self::ensure($input['snapshot'] <= $received);
        $rows = $input['rows'];
        self::ensure(is_array($rows) && array_is_list($rows) && count($rows) > 0);
        $lines = $objects = $seen = $regLines = $exactRegs = [];
        foreach ($rows as $row) {
            self::ensure(is_array($row) && is_string($row['status'] ?? null));
            $exact = $row['status'] === 'exact';
            self::row($row, $input['format'], $input['sources']);
            $line = $row['line'];
            $object = [$row['reg'],$row['unom']];
            self::ensure(!isset($lines[$line][$row['kind']]) && ($objects[$line] ?? $object) === $object);
            $objects[$line] = $object;
            $regLines[$row['reg']][$line] = true;
            $lines[$line][$row['kind']] = true;
            if (!$exact) {
                self::ensure(in_array($row['reason'], self::REASONS[$row['status']] ?? [], true));
                continue;
            }
            foreach (['line05','line08','workId'] as $field) {
                self::ensure(!isset($seen[$field][$row[$field]]));
                $seen[$field][$row[$field]] = true;
            }
            $exactRegs[$row['reg']] = true;
        }
        foreach ($exactRegs as $reg => $_) {
            self::ensure(count($regLines[$reg]) === 1);
        }
        self::ensure(count($rows) === 2 * count($lines));
        return $input;
    }

    /** Повторяем проверку источников и точной строки перед выдачей данных или привязкой. */
    public static function confirmed(array $record, string $scope, string $reg, string $unom): ?array
    {
        $meta = json_decode($record['metadata'], true, 16);
        $row = json_decode($record['evidence'], true, 16);
        if (!is_string($meta['contract'] ?? null) || !is_string($meta['year'] ?? null)
            || RskrKey::scope($meta['contract'], $meta['year']) !== $scope
            || ($meta['snapshot'] ?? null) !== $record['snapshot_at'] || $record['snapshot_at'] > $record['received_at']
            || !self::utc($record['snapshot_at']) || !self::utc($record['received_at'])
            || ($row['reg'] ?? null) !== $reg || ($row['unom'] ?? null) !== $unom
            || ($row['kind'] ?? null) !== $record['work_kind'] || ($row['status'] ?? null) !== 'exact'
            || ($row['line'] ?? null) !== (int)$record['plan_line']) return null;
        try {
            self::keys($meta, ['format','contract','year','snapshot','sources']);
            self::sources($meta['format'], $meta['sources']);
            self::ensure(RskrKey::sources($meta['format'], $meta['sources']) === $record['source_hash']);
            self::row($row, $meta['format'], $meta['sources']);
        } catch (\InvalidArgumentException) {
            return null;
        }
        return $row;
    }

    private static function utc(string $stamp): bool
    {
        return preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D', $stamp) === 1
            && gmdate('Y-m-d\TH:i:s\Z', (int)strtotime($stamp)) === $stamp;
    }

    private static function sources(mixed $format, mixed $sources): void
    {
        self::ensure(is_array($sources) && in_array($format, [self::V1,self::V2,self::V3], true));
        $keys = ['plan','08','05'];
        if ($format !== self::V1) $keys[] = 'tmc';
        if ($format === self::V3) {
            foreach (['01','КР'] as $name) if (isset($sources[$name])) $keys[] = $name;
        }
        self::keys($sources, $keys);
        foreach ($sources as $digest) {
            self::ensure(is_string($digest) && preg_match('/^[a-f0-9]{64}$/D', $digest) === 1);
        }
    }

    private static function row(array $row, string $format, array $sources): void
    {
        $exact = $row['status'] === 'exact';
        $fields = $exact ? ['line08','line05','workId'] : ['reason'];
        if ($exact && $format !== self::V1) $fields[] = 'facts';
        self::keys($row, ['line','reg','unom','kind','status', ...$fields]);
        self::ensure(self::line($row['line']) && in_array($row['kind'], ['design','replacement'], true));
        foreach (['reg','unom'] as $key) {
            self::ensure(is_string($row[$key]) && strlen($row[$key]) <= 128);
        }
        if (!$exact) return;
        self::ensure(trim($row['reg']) !== '' && self::line($row['line05']) && self::line($row['line08']));
        foreach (['workId','unom'] as $field) {
            self::ensure(is_string($row[$field]) && preg_match('/^(?=[0-9]*[1-9])[0-9]{1,64}$/D', $row[$field]) === 1);
        }
        if ($format !== self::V1) {
            RskrDesignFacts::validate($row['kind'], $row['facts'], $format === self::V3 ? $sources : null);
        }
    }

    private static function line(mixed $value): bool
    {
        return is_int($value) && $value > 0 && $value <= 1048576;
    }

    private static function keys(array $value, array $keys): void
    {
        self::ensure(count($value) === count($keys) && !array_diff($keys, array_keys($value)));
    }

    private static function ensure(bool $condition): void
    {
        if (!$condition) throw new \InvalidArgumentException('invalid_rskr_input');
    }
}
