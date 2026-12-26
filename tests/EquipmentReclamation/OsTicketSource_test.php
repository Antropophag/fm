<?php
declare(strict_types=1);

use FMonitor2\EquipmentReclamation\{OsTicketCsv, OsTicketRecord};

require dirname(__DIR__).'/bootstrap.php';

function refusedSource(Closure $operation, string $code): void
{
    try {
        $operation();
    } catch (DomainException $error) {
        assertSameValue($code, $error->getMessage(), 'Only a stable diagnostic code');
        return;
    }
    throw new TestFailure('Expected '.$code);
}

$file = __DIR__.'/fixtures/OsTicketSource.csv';
$rows = OsTicketCsv::read($file);
assertSameValue(2, count($rows), 'All categories retained');
assertSameValue([
    'number' => '00A7', 'ticketId' => null, 'category' => 'Рекламации', 'status' => 'Закрыта',
    'reason' => 'Замена "А", деталь', 'createdAt' => '2026-02-28 23:05:00',
    'updatedAt' => '2026-03-01 07:11:12', 'closedAt' => '2026-03-01 07:11:12',
    'factoryNumbers' => ['00001.02', '00002.01'],
], $rows[0], 'CSV BOM, multiline text, Moscow time, exact factory numbers, no ID from number');
assertSameValue([], $rows[1]['factoryNumbers'], 'No partial matches or order number fallback');
assertSameValue(null, $rows[1]['closedAt'], 'Reopened ticket');
assertSameValue(false, OsTicketRecord::included($rows[1]['category']), 'Unrelated category');
foreach (['Рекламации', 'Повторная рекламация', 'Рекламации / ОК1', 'Рекламации ECLD', 'ОК1 Повторная', 'Претензии/Монтаж/Фонды'] as $name) {
    assertSameValue(true, OsTicketRecord::included($name), 'Explicit category '.$name);
}
foreach (['number' => 7, 'ticketId' => 0, 'category' => '', 'reason' => str_repeat('я', 2049),
    'createdAt' => '2026-02-29 12:00:00', 'closedAt' => 'yesterday', 'factoryNumbers' => ['100001.02']] as $key => $value) {
    refusedSource(fn() => OsTicketRecord::normalize([$key => $value] + $rows[0]), 'OSTICKET_INVALID_RECORD');
}
$csv = file_get_contents($file);
$tmp = tempnam(sys_get_temp_dir(), 'synthetic-');
try {
    file_put_contents($tmp, strtr($csv, [
        '"Номер Заявки","Дата создания"' => '"Дата создания","Номер Заявки"',
        '"00A7","2026-03-01 02:05:00"' => '"2026-03-01 02:05:00","00A7"',
        '"002","2026-03-02 00:01:00"' => '"2026-03-02 00:01:00","002"',
    ]));
    assertSameValue($rows, OsTicketCsv::read($tmp), 'Columns identified by name');
    $last = substr($csv, strrpos($csv, '"002",'));
    file_put_contents($tmp, $csv.$last);
    assertSameValue([...$rows, $rows[1]], OsTicketCsv::read($tmp), 'Preserve repeated observations for register conflict checks');
    foreach ([str_replace('Последнее обновление', 'Дата создания', $csv), $csv.'partial,row',
        substr($csv, 0, -2), str_replace('02.02.01', "\xff", $csv), $csv.str_repeat('a', 65537)] as $invalid) {
        file_put_contents($tmp, $invalid);
        refusedSource(fn() => OsTicketCsv::read($tmp), 'OSTICKET_INVALID_CSV');
    }
    file_put_contents($tmp, str_replace('2026-03-02 00:01:00",,1', '",,1', $csv));
    refusedSource(fn() => OsTicketCsv::read($tmp), 'OSTICKET_INVALID_RECORD');
} finally {
    unlink($tmp);
}
echo "PASS osTicket source CSV and canonical records\n";
