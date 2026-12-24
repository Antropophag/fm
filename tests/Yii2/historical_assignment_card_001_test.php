<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require __DIR__.'/PreopeningFixture.php';
use FMonitor2\Tests\Support\SelectionNativeFixture as SF;
use FMonitor2\Tests\Support\SelectedOriginalFixture as OF;
use FMonitor2\AssignmentOrderOriginal as O;
use FMonitor2\YiiRuntime\InstallationProcessFactory;
$f=new PreopeningFixture(dirname(__DIR__,2));
try {
 $d=$f->db;$p=$f->p;
 assertSameValue('selected',$f->base->selection->app()->selectAssignmentOrderComposition(SF::command())->status()->value,'normal selection remains supported');
 $r=$f->base->app()->submitAssignmentOrderOriginal(new O\SubmitAssignmentOrderOriginalCommand('22222222-2222-4222-8222-000000000001',O\AssignmentOrderOriginalMode::INITIAL,6101,81,18,'2026-09-01',true,null,null,null,null,new O\AssignmentOrderOriginalUpload(new O\AssignmentOrderOriginalMemoryStream(OF::pdf()),'signed.pdf','application/pdf')));assertSameValue('accepted',$r->status()->value,'actual original fixture');
 $original=$d->query("SELECT r.installation_case_id,v.revision_id,v.pdf_sha256,v.document_date FROM {$p}fm2_assignment_order_original_roots r JOIN {$p}fm2_assignment_order_original_revisions v ON v.root_original_id=r.root_original_id")->fetch_assoc();
 $proof=['installationCaseId'=>(int)$original['installation_case_id'],'assignmentOrderId'=>81,'installerTabId'=>7001,'originalRevisionId'=>$original['revision_id'],'originalSha256'=>$original['pdf_sha256'],'orderDate'=>$original['document_date']];
 $q=$d->prepare("UPDATE {$p}fm2_assignment_order_selection_members SET employment_status_snapshot='dismissed',employed_from_snapshot=NULL,employment_proof_kind='historical_order',full_snapshot_json=? WHERE assignment_order_id=81");$q->execute([json_encode($proof,JSON_THROW_ON_ERROR)]);$d->query("UPDATE {$p}fm2_workforce_catalog SET employment_status='dismissed' WHERE installer_tab_id=7001");
 $db=new yii\db\Connection(['dsn'=>'mysql:host='.(getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1').';port='.(getenv('FMONITOR_TEST_DB_PORT')?:23306).';dbname='.$f->database,'username'=>$f->dmlUser,'password'=>$f->dmlPassword,'charset'=>'utf8mb4']);
 $reader=InstallationProcessFactory::card($db,$p,$p);$card=$reader->read(18,4512);assertSameValue('dismissed',$card['order']['installers'][0]['status'],'confirmed historical participant status remains truthful');assertSameValue(false,$card['opened'],'card read does not open work');assertSameValue(null,$card['actualStartDate'],'unknown actual date remains unknown');assertSameValue('confirmed',$card['order']['status'],'original-backed historical roster visible');
 $f->start();$cookies=[];$f->login($cookies);
 $path='/pilot/objects/4512/assignment-order/selection';
 $before=$f->facts();
 assertSameValue(200,$f->request('GET',$path,[],$cookies)['status'],'selection reads signed historical roster');
 assertSameValue($before,$f->facts(),'selection GET preserves historical facts');
 $bad=$proof;$bad['originalSha256']=str_repeat('f',64);$q->execute([json_encode($bad,JSON_THROW_ON_ERROR)]);$rejected=false;try{$reader->read(18,4512);}catch(Throwable){$rejected=true;}assertSameValue(true,$rejected,'card fails closed for tampered historical evidence');
 assertSameValue(503,$f->request('GET',$path,[],$cookies)['status'],'selection rejects mismatched historical PDF hash');
 $db->close();echo"historical_assignment_card_001_test: PASS\n";
}finally{$f->close();}
