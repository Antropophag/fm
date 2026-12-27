<?php
declare(strict_types=1);require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/Support/BitrixOrderDocumentLinksFixture.php';
use FMonitor2\InstallationProcess\OrderDocumentLinksApplication;
$f=null;try{$f=documentLinksFixture();assertSameValue(true,class_exists(OrderDocumentLinksApplication::class),'INTENDED_RED application owner missing');$owner=new OrderDocumentLinksApplication($f->db,$f->p);$one=[documentLink('1','0012.03','0012.03','https://tenant.bitrix24.test/docs/1'),documentLink('1','0012.03','0012.03','https://tenant.bitrix24.test/docs/1')];assertSameValue(['status'=>'published','count'=>1],$owner->replace($one),'complete list published and duplicate collapsed');assertSameValue(1,count($f->rows('fm2_bitrix_order_document_links')),'one current row');$two=[documentLink('2','4507.2','4507.2','https://tenant.bitrix24.test/docs/2')];assertSameValue(['status'=>'published','count'=>1],$owner->replace($two),'full replacement');assertSameValue('4507.2',$f->rows('fm2_bitrix_order_document_links')[0]['order_number'],'old row removed');$before=$f->rows('fm2_bitrix_order_document_links');try{$owner->replace([documentLink('3','Bad','BAD','http://evil.test/x')]);throw new TestFailure('invalid batch accepted');}catch(DomainException){}assertSameValue($before,$f->rows('fm2_bitrix_order_document_links'),'validation failure preserves current rows');
$f->db->query("CREATE TRIGGER fail_document_link_insert BEFORE INSERT ON {$f->p}fm2_bitrix_order_document_links FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic insert failure'");try{$owner->replace([documentLink('3','THREE','THREE','https://tenant.bitrix24.test/docs/3')]);throw new TestFailure('storage failure accepted');}catch(mysqli_sql_exception){}assertSameValue($before,$f->rows('fm2_bitrix_order_document_links'),'mid-replacement storage failure rolls back delete');$f->db->query('DROP TRIGGER fail_document_link_insert');
$commands = static function () use ($f): int {
    $result = $f->db->query("SHOW SESSION STATUS WHERE Variable_name IN ('Com_insert','Com_delete','Com_update','Com_replace')");
    return array_sum(array_map('intval', array_column($result->fetch_all(MYSQLI_NUM), 1)));
};
$beforeCommands = $commands();
$owner->replace($two);
assertSameValue(0, $commands() - $beforeCommands, 'unchanged snapshot issues no DML');
$many = $two;
for ($i = 1; $i <= 501; ++$i) {
    $many[] = documentLink('2', 'Folder', "A$i", 'https://tenant.bitrix24.test/docs/2');
}
$beforeCommands = $commands();
$owner->replace($many, $stats);
assertSameValue(true, $commands() - $beforeCommands <= 3, 'inserts are batched');
assertSameValue(['inserted'=>501,'updated'=>0,'deleted'=>0,'unchanged'=>1], $stats, 'composite key');
$beforeCommands = $commands();
$owner->replace(array_reverse($many));
assertSameValue(0, $commands() - $beforeCommands, 'order does not affect the diff');
$many[1]['sourceFolderName'] = 'Renamed';
$many[2]['url'] .= '/new';
$many[3] = documentLink('3', 'Other', 'A3', 'https://tenant.bitrix24.test/docs/3');
$owner->replace($many, $stats);
assertSameValue(['inserted'=>1,'updated'=>2,'deleted'=>1,'unchanged'=>499], $stats, 'mixed delta');
$beforeCommands = $commands();
$owner->replace($many);
assertSameValue(0, $commands() - $beforeCommands, 'delta converges');
$renamed = $many;
foreach ($renamed as &$link) $link['sourceFolderName'] = 'Batch rename';
unset($link);
$owner->replace($renamed, $stats);
assertSameValue(502, $stats['updated'], 'all renamed');
assertSameValue(true, $commands() - $beforeCommands <= 3, 'updates are batched');
$beforeCommands = $commands();
assertSameValue(['status'=>'published','count'=>0],$owner->replace([]),'complete empty clears');
assertSameValue(true, $commands() - $beforeCommands <= 3, 'deletes are batched');
assertSameValue([], $f->rows('fm2_bitrix_order_document_links'), 'empty snapshot removes all batches');echo"PASS: BITRIX-ORDER-DOCUMENT-LINKS-001 current projection\n";}finally{if($f instanceof UserAccessFixture)$f->close();}
