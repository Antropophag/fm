<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/PreopeningFixture.php';

use FMonitor2\AssignmentOrderOriginal\MariaDbRestoreHistoricalOrderNumbers;

$f = new PreopeningFixture(dirname(__DIR__,2), seedNorm: true);
try {
    $f->start();
    $cookies = [];
    $f->login($cookies,18);
    assertSameValue(303,$f->selection($cookies)['status'],'prepare order');
    assertSameValue(201,$f->upload($cookies,$f->metadata($cookies))['status'],'apply original');
    $v = $f->rows('fm2_assignment_order_original_revisions')[0];
    $a = $f->rows('fm2_assignment_order_applications')[0];
    $row = ['installationCaseId'=>(int)$a['installation_case_id'],'applicationId'=>(int)$a['application_id'],
        'assignmentOrderId'=>81,'objectId'=>4512,'originalRevisionId'=>$v['revision_id'],
        'pdfSha256'=>$v['pdf_sha256'],'documentDate'=>$v['document_date'],'externalDocumentNumber'=>'123-Р',
        'sourceSha256'=>str_repeat('c',64),'signedPage'=>2];
    $service = new MariaDbRestoreHistoricalOrderNumbers($f->db,$f->p);
    $reject = static function(int $actor, array $rows, string $reason) use ($service): void {
        try { $service->restore($actor,$rows,false); }
        catch (DomainException $e) { assertSameValue($reason,$e->getMessage(),'safe rejection'); return; }
        throw new TestFailure('Unexpected restoration: '.$reason);
    };
    $reject(18,[$row],'Native upload cannot be reconstructed');
    $f->db->query("DELETE FROM {$f->p}fm2_assignment_order_original_starts");
    $before = $f->rows('fm2_process_events');
    $reject(95,[$row],'Forbidden');
    $reject(18,[$row,$row],'Ambiguous evidence');
    $reject(18,[$row,array_replace($row,['installationCaseId'=>999999])],'Original binding mismatch');
    $reject(18,[array_replace($row,['pdfSha256'=>str_repeat('0',64)])],'Original binding mismatch');
    assertSameValue(1,$service->restore(18,[$row])['missing'],'dry run');
    assertSameValue($before,$f->rows('fm2_process_events'),'no partial write');
    assertSameValue(1,$service->restore(18,[$row],false)['inserted'],'restore once');
    assertSameValue(1,$service->restore(18,[$row],false)['existing'],'idempotent replay');
    $reject(18,[array_replace($row,['externalDocumentNumber'=>'999-Р'])],'Conflicting restoration');
    assertSameValue(count($before)+1,count($f->rows('fm2_process_events')),'one audit fact');
    assertSameValue([$v],$f->rows('fm2_assignment_order_original_revisions'),'unchanged PDF revision');
    assertSameValue([$a],$f->rows('fm2_assignment_order_applications'),'unchanged applied roster and dates');
    assertSameValue([],$f->rows('fm2_assignment_order_original_starts'),'no synthetic opening');
    echo "PASS historical order number restoration\n";
} finally { $f->close(); }
