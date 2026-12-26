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
    $zip->close();
    $sheet = simplexml_load_string($xml);
    assertSameValue(52, count($sheet->sheetData->row), 'includes second page');
    $cells = $sheet->sheetData->row[1]->c;
    assertSameValue('00012', (string)$cells[0]->is->t, 'leading zeros');
    assertSameValue('46023', (string)$cells[1]->v, 'Excel date');
    assertSameValue('12', (string)$cells[2]->v, 'numeric floors');
    assertSameValue('=1+2 & <x>', (string)$cells[3]->is->t, 'literal text');
    assertSameValue(false, str_contains($xml,'HIDDEN'), 'no hidden columns');
    assertSameValue('А, Б', (string)$cells[4]->is->t, 'multi-value cell');
} finally { unlink($file); }
echo "PASS: address register XLSX\n";
