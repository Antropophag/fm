<?php
declare(strict_types=1);

namespace FMonitor2\EquipmentReclamation;

use DomainException;

final class OsTicketCsv
{
    private const INVALID = 'OSTICKET_INVALID_CSV';
    private const MAX_BYTES = 33554432;
    private const COLUMNS = [
        'number' => 'Номер Заявки', 'category' => 'Категория заявки', 'status' => 'Текущий Статус',
        'reason' => 'Тип несоответствия', 'createdAt' => 'Дата создания', 'updatedAt' => 'Последнее обновление',
        'closedAt' => 'Дата закрытия', 'factoryNumbers' => 'Зав.номер лифта XXXXX.XX',
    ];

    public static function read(string $path): array
    {
        if (str_contains($path, "\0") || str_contains($path, '://') || !is_file($path)) {
            throw new DomainException(self::INVALID);
        }
        $file = @fopen($path, 'rb');
        if (!$file) throw new DomainException(self::INVALID);
        try {
            $size = fstat($file)['size'];
            if ($size > self::MAX_BYTES) throw new DomainException(self::INVALID);
            if (fread($file, 3) !== "\xef\xbb\xbf") rewind($file);
            $header = self::row($file);
            if (!$header || count(array_unique($header)) !== count($header) || array_diff(self::COLUMNS, $header)) {
                throw new DomainException(self::INVALID);
            }
            $rows = [];
            while (($row = self::row($file)) !== null) {
                if (count($row) !== count($header) || count($rows) >= 50000 || ftell($file) > $size) {
                    throw new DomainException(self::INVALID);
                }
                $fields = array_combine($header, $row);
                $item = ['ticketId' => null];
                foreach (self::COLUMNS as $key => $column) $item[$key] = $fields[$column];
                $item['factoryNumbers'] = OsTicketRecord::factoryNumbers($item['factoryNumbers']);
                $item['createdAt'] = OsTicketRecord::moscowTime($item['createdAt']);
                $item['updatedAt'] = OsTicketRecord::moscowTime($item['updatedAt']);
                $item['closedAt'] = $item['closedAt'] === '' ? null : OsTicketRecord::moscowTime($item['closedAt']);
                $rows[] = OsTicketRecord::normalize($item);
            }
            if (!$rows || !feof($file) || ftell($file) !== $size) throw new DomainException(self::INVALID);
            return $rows;
        } finally {
            fclose($file);
        }
    }

    /** str_getcsv alone silently accepts a truncated last quoted cell. */
    private static function row($file): ?array
    {
        $line = '';
        $quotes = 0;
        while (($part = fgets($file, 65538)) !== false) {
            $line .= $part;
            if (strlen($line) > 65536) throw new DomainException(self::INVALID);
            $quotes += substr_count($part, '"');
            if ($quotes % 2 === 0) break;
        }
        if ($line === '') return null;
        if (!mb_check_encoding($line, 'UTF-8') || str_contains($line, "\0")
            || !preg_match('/\A(?:"(?:[^"]++|"")*+"|[^,"\r\n]*+)(?:,(?:"(?:[^"]++|"")*+"|[^,"\r\n]*+))*+\r?\n?\z/', $line)) {
            throw new DomainException(self::INVALID);
        }
        return str_getcsv($line, escape: '');
    }
}
