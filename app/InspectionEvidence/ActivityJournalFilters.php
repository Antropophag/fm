<?php

declare(strict_types=1);

namespace FMonitor2\InspectionEvidence;

final class ActivityJournalFilters
{
    public readonly array $values;
    public readonly array $errors;
    public readonly \DateTimeImmutable $now;

    public function __construct(array $input, ?\DateTimeImmutable $now = null)
    {
        $this->now = ($now ?? new \DateTimeImmutable())->setTimezone(new \DateTimeZone('Europe/Moscow'));
        $values = ['q'=>'', 'author'=>'', 'period'=>'all', 'from'=>'', 'to'=>'', 'kind'=>'all', 'stale'=>'all'];
        $errors = [];
        foreach ($values as $key => $default) {
            if (!array_key_exists($key, $input)) continue;
            if (!is_string($input[$key])) { $errors[] = 'Некорректное значение фильтра.'; continue; }
            $values[$key] = trim($input[$key]);
        }
        $values['q'] = mb_substr($values['q'], 0, 200);
        foreach (['period'=>['all','today','7','30','custom'], 'kind'=>['all','checklist','photo'], 'stale'=>['all','14','30','none']] as $key => $allowed) {
            if (!in_array($values[$key], $allowed, true)) { $errors[] = 'Выберите значение фильтра из списка.'; $values[$key] = 'all'; }
        }
        if ($values['author'] !== '' && preg_match('/^(0|[1-9][0-9]{0,17})$/D', $values['author']) !== 1) {
            $errors[] = 'Выберите автора из списка.'; $values['author'] = '';
        }
        if ($values['period'] === 'all') $values['from'] = $values['to'] = '';
        elseif ($values['period'] !== 'custom') {
            $days = $values['period'] === 'today' ? 0 : (int)$values['period'] - 1;
            $values['from'] = $this->now->modify('-'.$days.' days')->format('Y-m-d');
            $values['to'] = $this->now->format('Y-m-d');
        } else {
            foreach (['from','to'] as $key) {
                if ($values[$key] === '') continue;
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $values[$key]);
                if (!$date || $date->format('Y-m-d') !== $values[$key] || $values[$key] < '1000-01-02' || $values[$key] > '9998-12-31') {
                    $errors[] = 'Укажите корректную дату.'; $values[$key] = '';
                }
            }
            if ($values['from'] !== '' && $values['to'] !== '' && $values['from'] > $values['to']) $errors[] = 'Начало периода не может быть позже окончания.';
        }
        $this->values = $values;
        $this->errors = array_values(array_unique($errors));
    }

    public function params(): array
    {
        return array_filter($this->values, static fn(string $value): bool => $value !== '' && $value !== 'all');
    }

    public function hasEventFilters(): bool
    {
        return $this->values['author'] !== '' || $this->values['kind'] !== 'all' || $this->values['from'] !== '' || $this->values['to'] !== '';
    }

    public function boundary(string $key): ?string
    {
        if ($this->values[$key] === '') return null;
        $date = new \DateTimeImmutable($this->values[$key], new \DateTimeZone('Europe/Moscow'));
        if ($key === 'to') $date = $date->modify('+1 day');
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function page(mixed $value): int
    {
        return is_string($value) && preg_match('/^[1-9][0-9]{0,6}$/D', $value) === 1 ? min(1000000, (int)$value) : 1;
    }
}
