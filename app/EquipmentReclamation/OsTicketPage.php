<?php
declare(strict_types=1);

namespace FMonitor2\EquipmentReclamation;

use Dom\HTMLDocument;
use DomainException;

/** Parse only staff UI controls/fields needed for a read. Never return raw source HTML. */
final class OsTicketPage
{
    private const CHANGED = 'OSTICKET_SCHEMA_CHANGED';

    public static function html(#[\SensitiveParameter] string $body): HTMLDocument
    {
        if ($body === '' || !mb_check_encoding($body, 'UTF-8')) throw new DomainException(self::CHANGED);
        return HTMLDocument::createFromString($body, LIBXML_NOERROR | LIBXML_COMPACT, 'UTF-8');
    }

    public static function searchBody(HTMLDocument $form, HTMLDocument $field, string $start, string $end): string
    {
        $parts = [];
        $add = static function ($element, string $value) use (&$parts): void {
            $name = $element?->getAttribute('name');
            if (!$name) throw new DomainException(self::CHANGED);
            $parts[] = urlencode($name).'='.urlencode($value);
        };
        $fields = [];
        foreach ($form->querySelectorAll('input[name]') as $input) {
            if ($input->getAttribute('name') !== 'fields[]' && $input->getAttribute('type') !== 'hidden') continue;
            $value = $input->getAttribute('value') ?? '';
            if ($input->getAttribute('name') === 'fields[]') $fields[] = $value;
            $add($input, $value);
        }
        if (!$fields) throw new DomainException(self::CHANGED);
        if (!in_array('lastupdate', $fields, true)) $parts[] = 'fields%5B%5D=lastupdate';
        $checkbox = $field->querySelector('input[type="checkbox"]');
        $between = $field->querySelector('option[value="between"]');
        $dates = $field->querySelectorAll('input.dp');
        if (!$checkbox || !$between || $dates->length < 6) {
            throw new DomainException(self::CHANGED);
        }
        $add($checkbox, $checkbox->getAttribute('value') ?? 'on');
        $add($between->parentElement, 'between');
        $add($dates->item(4), $start);
        $add($dates->item(5), $end);
        return implode('&', $parts);
    }

    /** @return array{tickets: array<int,string>, next: ?string, probe?: int} */
    public static function listing(HTMLDocument $page, int $pageNumber, int $seen, ?int $probe = null): array
    {
        $tickets = [];
        foreach ($page->querySelectorAll('a.preview') as $link) {
            $href = $link->getAttribute('href') ?? '';
            if (!preg_match('~^(?:/scp/)?tickets\.php\?id=([1-9]\d*)$~D', $href, $m)
                || (string)(int)$m[1] !== $m[1] || isset($tickets[$m[1]])) {
                throw new DomainException(self::CHANGED);
            }
            $tickets[(int)$m[1]] = ltrim(trim($link->textContent), '#');
        }
        $next = null;
        $higherPage = false;
        foreach ($page->querySelectorAll('a[href*="p="]') as $link) {
            $href = $link->getAttribute('href');
            // osTicket may retain the current page before appending the destination.
            if (!preg_match('~^(?:/scp/)?(tickets\.php\?queue=[\w%,.-]+)(?:&p=(\d+))?&p=(\d+)$~D', $href, $m)) continue;
            if ($m[2] !== '' && $m[2] !== (string)$pageNumber) continue;
            if ((int)$m[3] > $pageNumber) $higherPage = true;
            if ((int)$m[3] === $pageNumber + 1) {
                $target = $m[1].'&p='.($pageNumber + 1);
                if ($next !== null && $next !== $target) throw new DomainException(self::CHANGED);
                $next = $target;
            }
        }
        $text = $page->body?->textContent ?? '';
        if (!preg_match('/Показано\s+(\d+)\s*[-–]\s*(\d+)\s+(?:of|из)\s+(?:(about|около)\s+)?(\d+(?:,\d{3})*)/iu', $text, $range)) {
            throw new DomainException(self::CHANGED);
        }
        [$first, $last, $total] = [(int)$range[1], (int)$range[2], (int)str_replace(',', '', $range[4])];
        // osTicket may print the full page capacity and an estimated total even on empty pages.
        // Only accept its known queue structure. A short page must be followed by an empty one.
        if ($probe !== null || ($range[3] !== '' && $last !== $seen + count($tickets))) {
            $table = $page->querySelector('table.list.queue.tickets');
            $rows = $table?->querySelectorAll('tbody tr');
            $capacity = $last - $first + 1;
            if ($range[3] === '' || $capacity < 1 || $first !== ($probe ?? $seen + 1)
                || $first !== 1 + ($pageNumber - 1) * $capacity || count($tickets) >= $capacity
                || !$table?->querySelector('thead th') || !$table->querySelector('tfoot')
                || !$table->querySelector('tbody') || $rows->length !== count($tickets)
                || ($probe !== null && $tickets)) throw new DomainException('OSTICKET_INCOMPLETE');
            foreach ($rows as $row) {
                if ($row->querySelectorAll('a.preview')->length !== 1) throw new DomainException(self::CHANGED);
            }
            if (!$tickets) return ['tickets'=>[], 'next'=>null];
            if ($next === null) throw new DomainException('OSTICKET_INCOMPLETE');
            return ['tickets'=>$tickets, 'next'=>$next, 'probe'=>$last + 1];
        }
        if (!$tickets) {
            if ($seen || $first || $last || $total || $higherPage || $range[3]) throw new DomainException(self::CHANGED);
        } elseif ($first !== $seen + 1 || $last !== $seen + count($tickets)
            || ($next === null && ($higherPage || $range[3] !== '' || $last !== $total))) {
            // Approximate counts alone cannot prove the search was exhausted.
            throw new DomainException('OSTICKET_INCOMPLETE');
        }
        return ['tickets' => $tickets, 'next' => $next];
    }

    public static function card(HTMLDocument $page, int $id): array
    {
        $title = $page->querySelector('title')?->textContent ?? '';
        if (!preg_match('/Заявка\s*#([\pL\d_-]+)(?=\s|$)/u', $title, $number)) throw new DomainException(self::CHANGED);
        $labels = [
            'статус' => 'status', 'категория заявки' => 'category', 'тип несоответствия' => 'reason',
            'зав.номер лифта xxxxx.xx' => 'factoryNumbers', 'дата создания' => 'createdAt',
            'дата закрытия' => 'closedAt', 'последнее обновление' => 'updatedAt',
        ];
        $values = [];
        foreach ($page->querySelectorAll('th,td') as $cell) {
            $value = $cell->nextElementSibling;
            if ($value?->localName !== 'td' || $cell->querySelector('table')) continue;
            $label = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $cell->textContent), ' :'), 'UTF-8');
            if (!isset($labels[$label])) continue;
            $key = $labels[$label];
            if (isset($values[$key])) throw new DomainException(self::CHANGED);
            $values[$key] = trim(preg_replace('/\s+/u', ' ', $value->textContent));
        }
        if (!isset($values['category'], $values['status'], $values['createdAt'])
            || (OsTicketRecord::included($values['category']) && !isset($values['factoryNumbers']))) {
            throw new DomainException(self::CHANGED);
        }
        return OsTicketRecord::normalize([
            'number' => $number[1], 'ticketId' => $id, 'category' => $values['category'], 'status' => $values['status'],
            'reason' => $values['reason'] ?? '', 'factoryNumbers' => OsTicketRecord::factoryNumbers($values['factoryNumbers'] ?? ''),
            'createdAt' => OsTicketRecord::moscowTime($values['createdAt'], true),
            'updatedAt' => isset($values['updatedAt']) ? OsTicketRecord::moscowTime($values['updatedAt'], true) : null,
            'closedAt' => ($values['closedAt'] ?? '') === '' ? null : OsTicketRecord::moscowTime($values['closedAt'], true),
        ]);
    }
}
