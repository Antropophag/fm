<?php
declare(strict_types=1);
namespace FMonitor2\YiiRuntime;

/** Single-sheet registry downloads. Strings always remain text, including leading '=' and zeros. */
final class TableXlsx
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const REL_ROOT = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

    /** @param list<string> $headers @param iterable<list<string|int|float|\DateTimeImmutable|null>> $rows */
    public static function bytes(string $title, array $headers, iterable $rows): string
    {
        $file = tempnam(sys_get_temp_dir(), 'fm-xlsx-');
        if ($file === false) throw new \RuntimeException('Temporary file unavailable');
        try {
            $zip = new \ZipArchive();
            if ($zip->open($file, \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Cannot open XLSX');
            $parts = [
                '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                    .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                    .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                    .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                    .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
                '_rels/.rels' => self::REL_ROOT.'<Relationship Id="rId1" Type="'.self::REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml' => '<workbook xmlns="'.self::NS.'" xmlns:r="'.self::REL.'"><sheets><sheet name="'.self::xml($title).'" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels' => self::REL_ROOT.'<Relationship Id="rId1" Type="'.self::REL.'/worksheet" Target="worksheets/sheet1.xml"/>'
                    .'<Relationship Id="rId2" Type="'.self::REL.'/styles" Target="styles.xml"/></Relationships>',
                'xl/styles.xml' => self::styles(),
                'xl/worksheets/sheet1.xml' => self::sheet($headers, $rows),
            ];
            foreach ($parts as $path => $content) {
                if (!$zip->addFromString($path, $content)) throw new \RuntimeException('Cannot write XLSX');
            }
            if (!$zip->close() || ($bytes = file_get_contents($file)) === false) throw new \RuntimeException('Cannot finish XLSX');
            return $bytes;
        } finally {
            if (is_file($file)) unlink($file);
        }
    }

    private static function sheet(array $headers, iterable $rows): string
    {
        $xml = '<worksheet xmlns="'.self::NS.'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
        $letters = [];
        foreach ($headers as $i => $label) {
            $n = $i + 1;
            $width = max(18, mb_strlen($label) + 6);
            $xml .= "<col min=\"$n\" max=\"$n\" width=\"$width\" customWidth=\"1\"/>";
            $code = '';
            while ($n > 0) {
                --$n;
                $code = chr(65 + $n % 26).$code;
                $n = intdiv($n, 26);
            }
            $letters[] = $code;
        }
        $xml .= '</cols><sheetData>'.self::row(1, $letters, $headers);
        $index = 1;
        foreach ($rows as $values) $xml .= self::row(++$index, $letters, $values);
        return $xml.'</sheetData><autoFilter ref="A1:'.end($letters).$index.'"/></worksheet>';
    }

    private static function row(int $index, array $letters, array $values): string
    {
        if (count($values) !== count($letters)) throw new \InvalidArgumentException('Column count mismatch');
        $xml = '<row r="'.$index.'">';
        foreach ($values as $i => $value) {
            if ($value === null || $value === '') continue;
            $cell = '<c r="'.$letters[$i].$index.'"';
            if ($value instanceof \DateTimeImmutable) {
                $days = (new \DateTimeImmutable('1899-12-30', $value->getTimezone()))->diff($value->setTime(0, 0))->format('%r%a');
                $xml .= $cell.' s="1"><v>'.$days.'</v></c>';
            } elseif (is_int($value) || is_float($value)) {
                $xml .= $cell.'><v>'.$value.'</v></c>';
            } else {
                $xml .= $cell.($index === 1 ? ' s="2"' : '').' t="inlineStr"><is><t xml:space="preserve">'.self::xml((string)$value).'</t></is></c>';
            }
        }
        return $xml.'</row>';
    }

    private static function xml(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
    }

    private static function styles(): string
    {
        return '<styleSheet xmlns="'.self::NS.'"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd.mm.yyyy"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3"><xf xfId="0"/><xf xfId="0" numFmtId="164" applyNumberFormat="1"/><xf xfId="0" fontId="1" applyFont="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }
}
