<?php
declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

final class RskrHistoryInput
{
    private const REASONS = [
        'missing' => ['нет строки №08','нет строки №05'],
        'ambiguous' => ['неполный ключ перечня','несколько кандидатов','конфликт УНОМ','нет уникального ID работы'],
    ];

    public static function validate(array $input, string $received): array
    {
        self::keys($input, ['format','contract','year','snapshot','sources','rows']);
        $withFacts = $input['format'] === 'rskr-plan-08-05-tmc/v2';
        self::ensure(($withFacts || $input['format'] === 'rskr-plan-08-05/v1') && is_array($input['sources']));
        self::keys($input['sources'], $withFacts ? ['plan','08','05','tmc'] : ['plan','08','05']);
        ksort($input['sources'], SORT_STRING);
        foreach ($input['sources'] as $digest) {
            self::ensure(is_string($digest) && preg_match('/^[a-f0-9]{64}$/D', $digest) === 1);
        }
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
            $fields = $exact ? ['line08','line05','workId'] : ['reason'];
            if ($exact && $withFacts) $fields[] = 'facts';
            self::keys($row, ['line','reg','unom','kind','status', ...$fields]);
            self::ensure(self::line($row['line']) && in_array($row['kind'], ['design','replacement'], true));
            foreach (['reg','unom'] as $key) {
                self::ensure(is_string($row[$key]) && strlen($row[$key]) <= 128);
            }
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
            self::ensure(trim($row['reg']) !== '' && self::line($row['line05']) && self::line($row['line08']));
            foreach (['workId','unom'] as $field) {
                self::ensure(is_string($row[$field]) && preg_match('/^(?=[0-9]*[1-9])[0-9]{1,64}$/D', $row[$field]) === 1);
            }
            foreach (['line05','line08','workId'] as $field) {
                self::ensure(!isset($seen[$field][$row[$field]]));
                $seen[$field][$row[$field]] = true;
            }
            if ($withFacts) RskrDesignFacts::validate($row['kind'], $row['facts']);
            $exactRegs[$row['reg']] = true;
        }
        foreach ($exactRegs as $reg => $_) {
            self::ensure(count($regLines[$reg]) === 1);
        }
        self::ensure(count($rows) === 2 * count($lines));
        return $input;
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
