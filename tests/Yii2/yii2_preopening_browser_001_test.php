<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require __DIR__.'/PreopeningFixture.php';
// YII2-PREOPENING-JOURNEY-001: actual controls, accepted-response loss, independent history/bytes audit.
$f=null;$process=null;$config=null;
try {
 $f=new PreopeningFixture(dirname(__DIR__,2));\FMonitor2\Tests\Support\ContractNormFixture::amend($f->db,$f->p,62);$f->start();$pdf=FMonitor2\Tests\Support\SelectedOriginalFixture::pdf();$pdf2=FMonitor2\Tests\Support\AssignmentOrderOriginalPdfCorpus::classic(['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 144 144] >>']);
 $longAddress='Очень длинный адрес объекта монтажа, который проверяет перенос и читаемость без горизонтального overflow';$q=$f->db->prepare("UPDATE {$f->p}fm_maintable SET ordadr_address=?,workdatestart=NULL,workdateendadjusted=NULL,plan_finish_date=NULL WHERE id=4512");$q->execute([$longAddress]);
 $details=json_decode($f->rows('fm2_pilot_object_details')[0]['payload_json'],true,flags:JSON_THROW_ON_ERROR);
 $details['contract'] = ['number' => 'ПЗЛД-000020-26'];
 unset($details['fields']['stops']);
 $withoutStops=json_encode($details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
 $f->db->query("UPDATE {$f->p}fm2_pilot_object_details SET payload_json='null' WHERE object_id=4512");
 $config=$f->artifacts.'/browser.json';file_put_contents($config,json_encode(['origin'=>'http://127.0.0.1:'.$f->server['port'],'email'=>$f->emails[18],'readerEmail'=>$f->emails[95],'password'=>$f->password,'pdf'=>base64_encode($pdf),'pdf2'=>base64_encode($pdf2),'artifacts'=>$f->artifacts,'result'=>$f->artifacts.'/result.json','playwright'=>getenv('FMONITOR_TEST_PLAYWRIGHT_MODULE')?:dirname($f->root).'/shlz-ui/node_modules/playwright'],JSON_THROW_ON_ERROR));chmod($config,0600);
 $process=proc_open([getenv('FMONITOR_TEST_NODE_BINARY')?:'node',__DIR__.'/preopening_browser.mjs',$config],[0=>['file','/dev/null','r'],1=>['file',$f->artifacts.'/browser.log','a'],2=>['file',$f->artifacts.'/browser.log','a']],$pipes,$f->root);if(!is_resource($process))throw new TestFailure('SETUP_FAILURE browser');$deadline=microtime(true)+150;
 do {
  $state=proc_get_status($process);
  if(!$state['running'])break;
  if(is_file($f->artifacts.'/corruption-observed')) {
   unlink($f->artifacts.'/corruption-observed');
   $restore=$f->db->prepare("UPDATE {$f->p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512");
   $restore->execute([$withoutStops,hash('sha256',$withoutStops)]);
   touch($f->artifacts.'/snapshot-restored');
  }
  usleep(20000);
 }while(microtime(true)<$deadline);
 if($state['running'])throw new TestFailure('browser timeout '.$f->artifacts);$exit=$state['exitcode'];proc_close($process);$process=null;assertSameValue(0,$exit,'browser path '.file_get_contents($f->artifacts.'/browser.log'));
 $r=json_decode(file_get_contents($f->artifacts.'/result.json'),true,flags:JSON_THROW_ON_ERROR);assertSameValue(true,$r['networkRetry'],'real response-loss retry');$rows=$f->rows('fm2_assignment_order_original_revisions');assertSameValue(2,count($rows),'initial retry no duplicate, correction appended');assertSameValue([$r['firstReceipt']['currentRevisionId'],$r['corrected']['currentRevisionId']],array_column($rows,'revision_id'),'exact received revision identities');assertSameValue([hash('sha256',$pdf),hash('sha256',$pdf2)],array_column($rows,'pdf_sha256'),'both independent fixture hashes');assertSameValue([$r['firstReceipt']['documentDate'],$r['firstReceipt']['documentDate']],array_column($rows,'document_date'),'scan replacement preserves server-assigned document date');
 $applications=$f->rows('fm2_assignment_order_applications');assertSameValue(2,count($applications),'initial and correction applications');assertSameValue($r['corrected']['currentRevisionId'],$applications[1]['original_revision_id'],'correction applied exact original');$case=$f->rows('fm2_installation_cases')[0];assertSameValue(['working','2026-09-03','18'],[$case['process_state'],$case['actual_start_date'],$case['opened_by_user_id']],'browser durable opening');
 $generated=array_values(array_filter($f->rows('fm2_process_events'),static fn($x)=>$x['event_type']==='assignment_order_template_generated'));assertSameValue(1,count($generated),'one actual template click/audit');assertSameValue(1,count($f->rows('fm2_assignment_order_selections')),'one selection');$f->noLegacy();echo 'PASS: YII2-PREOPENING-JOURNEY-001 browser; artifacts '.$f->artifacts."\n";
}finally{if(is_resource($process)){proc_terminate($process,9);proc_close($process);}if($config!==null&&is_file($config))unlink($config);if($f instanceof PreopeningFixture)$f->close();}
