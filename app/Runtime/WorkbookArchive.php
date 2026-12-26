<?php
declare(strict_types=1);
namespace FMonitor2\Runtime;

/** Store the workbook's fixed OOXML parts without requiring ext-zip in the web image. */
final class WorkbookArchive
{
    /** @param array<string,string> $parts */
    public static function bytes(array $parts): string
    {
        $body = $directory = '';
        foreach ($parts as $name => $data) {
            $crc = crc32($data);
            $size = strlen($data);
            $length = strlen($name);
            $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0, $crc, $size, $size, $length, 0, 0, 0, 0, 0, strlen($body)).$name;
            $body .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $crc, $size, $size, $length, 0).$name.$data;
        }
        return $body.$directory.pack('VvvvvVVv', 0x06054b50, 0, 0, count($parts), count($parts), strlen($directory), strlen($body), 0);
    }
}
