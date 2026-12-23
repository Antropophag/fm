<?php

declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';

use FMonitor2\InspectionEvidence\ActivityJournalFilters;

$now = new DateTimeImmutable('2026-12-22T22:30:00Z');
foreach (['today'=>['2026-12-23','2026-12-23'], '7'=>['2026-12-17','2026-12-23'], '30'=>['2026-11-24','2026-12-23']] as $period => $dates) {
    $filters = new ActivityJournalFilters(['period'=>(string)$period], $now);
    assertSameValue($dates, [$filters->values['from'],$filters->values['to']], 'Moscow calendar interval '.$period);
}
$filters = new ActivityJournalFilters(['period'=>'custom','from'=>'2026-12-22','to'=>'2026-12-22','author'=>'0','q'=>'  50%_!  '], $now);
assertSameValue(['2026-12-21 21:00:00','2026-12-22 21:00:00'], [$filters->boundary('from'),$filters->boundary('to')], 'inclusive Moscow dates to half-open UTC');
assertSameValue('50%_!', $filters->params()['q'], 'literal search preserved');
assertSameValue(true, $filters->hasEventFilters(), 'technical author selected');
foreach ([['period'=>'custom','from'=>'2026-02-30'], ['period'=>'custom','from'=>'2026-12-23','to'=>'2026-12-22'], ['kind'=>['photo']], ['author'=>'-1'], ['author'=>'1 OR 1=1'], ['stale'=>'60'], ['stale'=>'none'], ['period'=>'broken']] as $input) {
    assertSameValue(true, (new ActivityJournalFilters($input, $now))->errors !== [], 'invalid filter rejected '.json_encode($input));
}
assertSameValue([], (new ActivityJournalFilters([], $now))->params(), 'default query compact');
assertSameValue(false, (new ActivityJournalFilters(['stale'=>'14','q'=>'address'], $now))->hasEventFilters(), 'object filters do not exclude objects without events');
assertSameValue([1,1,1,1000000,2], array_map(ActivityJournalFilters::page(...), [[], '-1', '0', '9999999', '2']), 'bounded page');
echo "PASS activity journal filters\n";
