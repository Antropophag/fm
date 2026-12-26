<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use FMonitor2\AddressRegister\RegisterExport;
use FMonitor2\YiiRuntime\TableXlsx;

$columns = ['registrationNumber','actualStartDate','floors','comment','installers'];
$row = ['registrationNumber'=>'00012','actualStartDate'=>'2026-01-01','floors'=>'12','comment'=>'=1+2 & <x>', 'address'=>'HIDDEN','installers'=>['А','Б']];
$bytes = TableXlsx::bytes('Адресный перечень', RegisterExport::headers($columns), RegisterExport::rows($columns, array_fill(0, 51, $row)));
$file = tempnam(sys_get_temp_dir(), 'register');
try {
    file_put_contents($file, $bytes);
    $zip = new ZipArchive();
    assertSameValue(true, $zip->open($file), 'opens as ZIP');
    $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $styles = simplexml_load_string($zip->getFromName('xl/styles.xml'));
    $zip->close();
    $sheet = simplexml_load_string($xml);
    assertSameValue(52, count($sheet->sheetData->row), 'includes second page');
    $rows = $sheet->sheetData->row;
    $format = static fn($cell) => $styles->cellXfs->xf[(int)$cell['s']];
    $header = $format($rows[0]->c[0]);
    assertSameValue('FF253D98', (string)$styles->fills->fill[(int)$header['fillId']]->patternFill->fgColor['rgb'], 'OTiZ header');
    assertSameValue('A1:E52', (string)$sheet->autoFilter['ref'], 'filter covers all rows');
    assertSameValue(true, (int)$format($rows[1]->c[0])['fillId'] !== (int)$format($rows[2]->c[0])['fillId'], 'alternating rows');
    foreach ([1, 2] as $i) {
        assertSameValue(164, (int)$format($rows[$i]->c[1])['numFmtId'], 'date format on both bands');
        assertSameValue('1', (string)$format($rows[$i]->c[3])->alignment['wrapText'], 'wrap comments');
    }
    $cells = $rows[1]->c;
    assertSameValue('00012', (string)$cells[0]->is->t, 'leading zeros');
    assertSameValue('46023', (string)$cells[1]->v, 'Excel date');
    assertSameValue('12', (string)$cells[2]->v, 'numeric floors');
    assertSameValue('=1+2 & <x>', (string)$cells[3]->is->t, 'literal text');
    assertSameValue(false, str_contains($xml,'HIDDEN'), 'no hidden columns');
    assertSameValue('А, Б', (string)$cells[4]->is->t, 'multi-value cell');
} finally { unlink($file); }
echo "PASS: address register XLSX\n";
