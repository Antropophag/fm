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
        return \FMonitor2\Runtime\WorkbookArchive::bytes([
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
        ]);
    }

    private static function sheet(array $headers, iterable $rows): string
    {
        $xml = '<worksheet xmlns="'.self::NS.'"><sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
        $letters = [];
        $widths = [];
        foreach ($headers as $i => $label) {
            $n = $i + 1;
            $widths[] = max(16, mb_strlen($label) + 7);
            $code = '';
            while ($n > 0) {
                --$n;
                $code = chr(65 + $n % 26).$code;
                $n = intdiv($n, 26);
            }
            $letters[] = $code;
        }
        $data = self::row(1, $letters, $headers, $widths);
        $index = 1;
        foreach ($rows as $values) $data .= self::row(++$index, $letters, $values, $widths);
        foreach ($widths as $i => $width) {
            $n = $i + 1;
            $xml .= "<col min=\"$n\" max=\"$n\" width=\"$width\" customWidth=\"1\"/>";
        }
        return $xml.'</cols><sheetData>'.$data.'</sheetData><autoFilter ref="A1:'.end($letters).$index.'"/></worksheet>';
    }

    private static function row(int $index, array $letters, array $values, array &$widths): string
    {
        if (count($values) !== count($letters)) throw new \InvalidArgumentException('Column count mismatch');
        $xml = $index === 1 ? '<row r="1" ht="32" customHeight="1">' : '<row r="'.$index.'">';
        // Each body band has two consecutive formats: general and date.
        $base = $index === 1 ? 1 : 2 + 2 * ($index % 2);
        foreach ($values as $i => $value) {
            $style = $base + (int)($value instanceof \DateTimeImmutable);
            $cell = '<c r="'.$letters[$i].$index.'" s="'.$style.'"';
            if ($value === null || $value === '') {
                $xml .= $cell.'/>';
                continue;
            }
            if ($value instanceof \DateTimeImmutable) {
                $days = (new \DateTimeImmutable('1899-12-30', $value->getTimezone()))->diff($value->setTime(0, 0))->format('%r%a');
                $xml .= $cell.'><v>'.$days.'</v></c>';
            } elseif (is_int($value) || is_float($value)) {
                $xml .= $cell.'><v>'.$value.'</v></c>';
            } else {
                $widths[$i] = max($widths[$i], min(56, mb_strlen($value) + 5));
                $xml .= $cell.' t="inlineStr"><is><t xml:space="preserve">'.self::xml((string)$value).'</t></is></c>';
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
        $formats = '<xf xfId="0"/>';
        $formats .= '<xf xfId="0" fontId="1" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            .'<alignment horizontal="center" vertical="center" wrapText="1"/></xf>';
        foreach ([0, 3] as $fill) {
            foreach ([0, 164] as $number) {
                $formats .= '<xf xfId="0" fontId="0" fillId="'.$fill.'" borderId="1" numFmtId="'.$number.'"'
                    .' applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1">'
                    .'<alignment vertical="center" wrapText="1"/></xf>';
            }
        }
        $border = '';
        foreach (['left', 'right', 'top', 'bottom'] as $side) {
            $border .= '<'.$side.' style="thin"><color rgb="FFD1D8DF"/></'.$side.'>';
        }
        return '<styleSheet xmlns="'.self::NS.'"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd.mm.yyyy"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><color rgb="FF0B1623"/><name val="Arial"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Arial"/></font></fonts>'
            .'<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF253D98"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF0F4FA"/></patternFill></fill></fills>'
            .'<borders count="2"><border/><border>'.$border.'</border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="6">'.$formats.'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }
}
