<?php
declare(strict_types=1);

use FMonitor2\Otiz\{MariaDbOtizCalculationRegister, OtizSettlementV2};
use yii\db\Connection;

$root = dirname(__DIR__, 3);
require $root.'/tests/bootstrap.php';
require $root.'/tests/Yii2/PreopeningFixture.php';

function measureRead(Connection $db, callable $read): array
{
    $sent = static fn()=>(int)$db->pdo->query("SHOW SESSION STATUS LIKE 'Bytes_sent'")->fetchColumn(1);
    gc_collect_cycles();
    $before = $sent();
    $base = memory_get_usage();
    memory_reset_peak_usage();
    $result = $read();
    $peak = memory_get_peak_usage();
    $bytes = $sent() - $before;
    return [$result, ['sent'=>$bytes, 'peak'=>$peak, 'extra'=>$peak-$base]];
}

$h = new PreopeningFixture($root);
try {
    $env = $h->environment();
    $db = new Connection([
        'dsn'=>"mysql:host={$env['FMONITOR_DB_HOST']};port={$env['FMONITOR_DB_PORT']};dbname={$h->database}",
        'username'=>$env['FMONITOR_DB_USER'], 'password'=>$env['FMONITOR_DB_PASSWORD'], 'charset'=>'utf8mb4',
    ]);
    $db->open();
    $p = $h->p;
    $owner = new OtizSettlementV2($db, $p, static fn()=>'2026-12-20T12:00:00+03:00', static fn()=>'allow', $p);
    $list = new MariaDbOtizCalculationRegister($db, $p);
    $recipients = [];
    for ($i=0; $i<1000; ++$i) {
        $recipients[] = ['employeeId'=>"E$i", 'tabNumber'=>"E$i", 'name'=>"Synthetic $i", 'weight'=>1, 'employment'=>'dismissed'];
    }
    $input = ['reportDate'=>'2026-12-20', 'recipientPolicyVersion'=>'reserved-shares-v1', 'objects'=>[[
        'objectId'=>4512, 'regnumber'=>'PERF', 'fundCents'=>3000000, 'kssBp'=>10000,
        'entitlements'=>[['sourceKind'=>'fixture', 'sourceId'=>'perf-reserve', 'sourceRevision'=>'1',
            'kind'=>'progress', 'recognitionDate'=>'2026-12-20', 'grossCents'=>3000000]],
        'recipients'=>$recipients,
    ]]];
    // Global counters are comparable only on an otherwise idle, isolated test server.
    $lsn = static fn() => (int)$h->db->query("SHOW GLOBAL STATUS LIKE 'Innodb_lsn_current'")->fetch_column(1);
    $initialLsn = $lsn();
    $writeMs = [];
    for ($i=1; $i<=25; ++$i) {
        $op = sprintf('90000000-0000-4000-8000-%012d', $i);
        $start = hrtime(true);
        $created = $owner->createDraft(96, $input, $op);
        $writeMs[] = (hrtime(true)-$start)/1e6;
        $id = $created['calculationId'];
        $hash = $created['contentHash'];
        unset($created);
    }
    sort($writeMs);
    echo json_encode(['createDraftMs'=>['median'=>$writeMs[12], 'p95'=>$writeMs[23], 'total'=>array_sum($writeMs)],
        'redoLsnDelta'=>$lsn()-$initialLsn], JSON_THROW_ON_ERROR).PHP_EOL;
    $before = $owner->read($id);
    assertSameValue($before, $owner->createDraft(96, $input, $op), 'replay preserves the complete result');
    unset($recipients, $input, $before);
    foreach (['calculation_revisions'=>['input_json','projection_json','register_json','release_json','recipients_json'], 'v2_operations'=>['result_json']] as $table=>$fields) {
        $sums = implode(',', array_map(static fn($field)=>"COALESCE(SUM(OCTET_LENGTH($field)),0) AS $field", $fields));
        $sizes = $h->db->query("SELECT COUNT(*) AS n,$sums FROM {$p}fm2_otiz_$table")->fetch_assoc();
        assertSameValue(25, (int)$sizes['n'], $table);
        echo json_encode([$table=>$sizes], JSON_THROW_ON_ERROR).PHP_EOL;
    }
    $page = static fn()=>$list->read('drafts','2026',1,25);
    $detail = static fn()=>$owner->read($id);
    $page();
    $detail();
    for ($i=0; $i<3; ++$i) {
        [, $control] = measureRead($db, static fn()=>null);
        [$rows, $summary] = measureRead($db, $page);
        assertSameValue(25, count($rows['rows']), 'full page');
        unset($rows);
        [$record, $single] = measureRead($db, $detail);
        assertSameValue($hash, $record['contentHash'], 'original projection');
        assertSameValue(1000, count($record['recipients']), 'complete detail');
        unset($record);
        echo json_encode(['control'=>$control['sent'], 'page'=>$summary, 'detail'=>$single], JSON_THROW_ON_ERROR).PHP_EOL;
    }
} finally {
    if (isset($db)) $db->close();
    $h->close();
}
