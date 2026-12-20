<?php
// OTIZ-HISTORICAL-RECONSTRUCTION-001 R6: root-authored public download/return flow.
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/app/autoload.php';require __DIR__.'/PreopeningFixture.php';
use FMonitor2\Tests\Support\AssignmentOrderOriginalPdfCorpus as Pdf;
$f=null;
try {
 $f=new PreopeningFixture(dirname(__DIR__,2));$db=$f->db;$p=$f->p;$at='2026-12-20T12:00:00Z';
 $canary='HISTORICAL_DOCUMENT_PRIVATE_BYTES_83279';$pdf=Pdf::classic(['<< /Type /Catalog /Pages 2 0 R /Canary ('.$canary.') >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 72 72] >>']);
 $sha=hash('sha256',$pdf);$locator='historical-fixture/'.$sha;
 $meta=['stableLocator'=>$locator,'sha256'=>$sha,'filename'=>'Историческая справка.pdf','mediaType'=>'application/pdf','size'=>strlen($pdf),'sourceLabel'=>'Письмо <Микрюковой>'];
 $jpeg=base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAABAAEDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD3+iiigD//2Q==');$jpegSha=hash('sha256',$jpeg);$imageMeta=['stableLocator'=>'historical-fixture/'.$jpegSha,'sha256'=>$jpegSha,'filename'=>'image001.jpg','mediaType'=>'image/jpeg','size'=>strlen($jpeg),'sourceLabel'=>'Изображение из письма'];
 $object=['objectId'=>4512,'caseId'=>6101,'regnumber'=>'TEST-4512','address'=>'Тестовый объект','grossCents'=>100,'deadlineCents'=>0,'disciplineCents'=>0,'payableCents'=>100,'reservedCents'=>0,'confirmedBp'=>100,'newBp'=>100,'acceptedBp'=>0,'calculationState'=>'ready','entitlements'=>[],'recipients'=>[],'issues'=>[],'historicalDocuments'=>[$meta,$imageMeta]];
 $projection=['objects'=>[$object],'recipients'=>[],'totalCents'=>100,'reservedCents'=>0];
 foreach([701,702] as $id)$f->insert($p.'fm2_otiz_calculation_revisions',['id'=>$id,'revision'=>1,'status'=>'accepted','report_date'=>'2026-11-28','actor_user_id'=>96,'input_json'=>json_encode(['objects'=>[$object]]),'projection_json'=>json_encode($id===701?$projection:array_replace($projection,['objects'=>[array_replace($object,['objectId'=>4513,'historicalDocuments'=>[]])]])),'created_at'=>$at,'updated_at'=>$at]);
 $payload=$meta+['kind'=>'immutable_historical_document_evidence','base64'=>base64_encode($pdf)];
 $f->insert($p.'fm2_otiz_v2_events',['calculation_id'=>null,'event_type'=>'document_evidence','payload_json'=>json_encode($payload),'actor_user_id'=>96,'created_at'=>$at]);$event=(int)$db->insert_id;
 $f->insert($p.'fm2_otiz_v2_events',['calculation_id'=>null,'event_type'=>'document_evidence','payload_json'=>json_encode($imageMeta+['kind'=>'immutable_historical_document_evidence','base64'=>base64_encode($jpeg)]),'actor_user_id'=>96,'created_at'=>$at]);
 FMonitor2\Tests\Support\DeadlineCertificateFixture::grants($db,$p);
 $current=new FMonitor2\DeadlineTransferCertificate\DeadlineTransferCertificates($db,$p,static fn():string=>$at);$sent=false;$currentPdf=Pdf::classic(['<< /Type /Catalog /Pages 2 0 R /Canary (CURRENT_CERTIFICATE_DISTINCT_SOURCE) >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 72 72] >>']);
 $current->submit(['requestId'=>'11111111-2222-4333-8444-555555555555','installationCaseId'=>6101,'actorId'=>18,'expectedVersion'=>0,'certificateDate'=>'2026-12-19','newDeadline'=>'2027-01-31','correctionReason'=>null,'sourceLabel'=>'Действующая справка','sourceLocator'=>'fixture/current','mediaType'=>'application/pdf'],static function()use(&$sent,$currentPdf):?string{if($sent)return null;$sent=true;return $currentPdf;});
 $tables=['fm2_otiz_calculation_revisions','fm2_otiz_v2_events','fm2_deadline_certificate_roots','fm2_deadline_certificate_revisions','fm2_deadline_certificate_pdf_chunks','fm2_otiz_payment_facts','fm2_otiz_entitlement_claims'];
 $fingerprint=static function()use($db,$p,$tables):array{$out=[];foreach($tables as $t)$out[$t]=hash('sha256',serialize([$db->query("SELECT * FROM {$p}{$t} ORDER BY 1")->fetch_all(MYSQLI_ASSOC),$db->query("SHOW CREATE TABLE {$p}{$t}")->fetch_row()]));return $out;};$before=$fingerprint();
 $read=static function(string $method,string $path,array $form,array &$cookies,array $headers=[])use($f,$fingerprint):array{$beforeRead=$fingerprint();$response=$f->request($method,$path,$form,$cookies,$headers);assertSameValue($beforeRead,$fingerprint(),'every HTTP read preserves rows/schema/auto increment');return $response;};
 $f->start();$cookies=[];$f->login($cookies,96);$path='/pilot/otiz/calculations/701/objects/4512/documents/'.$sha;
 $download=$read('GET',$path,[],$cookies);assertSameValue(200,$download['status'],'INTENDED_RED historical document route absent');assertSameValue($pdf,$download['body'],'exact immutable PDF');
 foreach(['content-type'=>'application/pdf','content-length'=>(string)strlen($pdf),'x-content-type-options'=>'nosniff'] as $header=>$value)assertSameValue($value,$download['headers'][$header][0]??null,$header);
 assertSameValue(true,str_contains($download['headers']['content-disposition'][0]??'','attachment;'),'safe attachment');assertSameValue(0,preg_match('/[\r\n]/',$download['headers']['content-disposition'][0]??''),'no header controls');assertSameValue(true,str_contains($download['headers']['content-disposition'][0]??'','filename'),'download filename present');foreach(['private','no-store'] as $v)assertSameValue(true,str_contains($download['headers']['cache-control'][0]??'',$v),'cache '.$v);
 $image=$read('GET',str_replace($sha,$jpegSha,$path),[],$cookies);assertSameValue([200,$jpeg,'image/jpeg'],[$image['status'],$image['body'],$image['headers']['content-type'][0]??null],'original email JPEG preserved');
 $head=$read('HEAD',$path,[],$cookies);assertSameValue([200,''],[$head['status'],$head['body']],'HEAD metadata without bytes');foreach(['content-type','content-length','content-disposition','cache-control','x-content-type-options'] as $header)assertSameValue($download['headers'][$header]??null,$head['headers'][$header]??null,'HEAD header '.$header);
 $page=$read('GET','/pilot/otiz/calculations/701',[],$cookies);assertSameValue(200,$page['status'],'saved calculation opens');assertSameValue(true,str_contains($page['body'],$path),'document link on saved calculation');assertSameValue(true,str_contains($page['body'],'Историческая справка.pdf'),'filename visible');assertSameValue(false,str_contains($page['body'],'<Микрюковой>'),'source escaped');assertSameValue(true,str_contains($page['body'],'&lt;Микрюковой&gt;'),'escaped source actually visible');assertSameValue(false,str_contains($page['body'],$canary),'no inline original bytes');
 foreach([str_replace('/4512/','/4513/',$path),str_replace('/701/','/702/',$path),str_replace('/701/','/999999/',$path),str_replace($sha,str_repeat('0',64),$path)] as $unknown)assertSameValue(404,$read('GET',$unknown,[],$cookies)['status'],'scoped not found');
 $csrf=$f->csrf($page['body']);foreach(['POST','PUT','PATCH','DELETE'] as $method)assertSameValue(405,$read($method,$path,['_csrf'=>$csrf],$cookies)['status'],'read-only '.$method);
 $guest=[];assertSameValue(303,$read('GET',$path,[],$guest)['status'],'anonymous redirect');$forbidden=[];$f->login($forbidden,95);foreach([$path,str_replace('/701/','/999999/',$path)] as $hidden)assertSameValue(403,$read('GET',$hidden,[],$forbidden)['status'],'forbidden parity');
 $set=$db->prepare("UPDATE {$p}fm2_otiz_v2_events SET payload_json=? WHERE id=?");
 foreach([array_replace($payload,['sha256'=>str_repeat('0',64)]),array_replace($payload,['size'=>1]),array_replace($payload,['base64'=>'!!!']),array_replace($payload,['mediaType'=>'text/html']),array_replace($payload,['filename'=>"bad\r\nInjected: yes.pdf"]),array_replace($payload,['filename'=>'../secret.pdf']),array_replace($payload,['kind'=>'unrelated_event']),array_replace($payload,['base64'=>base64_encode('<script>not a PDF</script>')]),array_replace($payload,['mediaType'=>'image/jpeg'])] as $bad){$set->execute([json_encode($bad),$event]);$badResponse=$read('GET',$path,[],$cookies);assertSameValue(503,$badResponse['status'],'corrupt evidence unavailable');assertSameValue(false,str_contains($badResponse['body'],$canary),'corruption does not leak bytes');}
 // Rebuilt integrity matrix: metadata and payload agree, so mismatch checks alone cannot pass.
 $projectionSet=$db->prepare("UPDATE {$p}fm2_otiz_calculation_revisions SET projection_json=? WHERE id=701");
 $badPdf='<html>not a PDF</html>';$badJpeg='not a JPEG';
 $matchedCases=[
  ['bytes'=>$badPdf,'mediaType'=>'application/pdf','filename'=>'bad.pdf'],
  ['bytes'=>$badJpeg,'mediaType'=>'image/jpeg','filename'=>'bad.jpg'],
  ['bytes'=>$pdf,'mediaType'=>'image/jpeg','filename'=>'crossed.jpg'],
  ['bytes'=>$jpeg,'mediaType'=>'application/pdf','filename'=>'crossed.pdf'],
  ['bytes'=>$pdf,'mediaType'=>'text/html','filename'=>'unsafe.html'],
  ['bytes'=>$pdf,'mediaType'=>'application/pdf','filename'=>'../secret.pdf'],
  ['bytes'=>$pdf,'mediaType'=>'application/pdf','filename'=>"bad\r\nInjected: yes.pdf"],
  ['bytes'=>$pdf,'mediaType'=>'application/pdf','filename'=>'size.pdf','declaredSize'=>1],
  ['bytes'=>$pdf,'mediaType'=>'application/pdf','filename'=>'hash.pdf','declaredHash'=>str_repeat('0',64)],
  ['bytes'=>$pdf,'mediaType'=>'application/pdf','filename'=>'encoding.pdf','base64'=>'!!!']
 ];
 foreach($matchedCases as $invalid){
  $badHash=$invalid['declaredHash']??hash('sha256',$invalid['bytes']);
  $badMeta=array_replace($meta,['stableLocator'=>'historical-fixture/'.$badHash,'sha256'=>$badHash,'size'=>$invalid['declaredSize']??strlen($invalid['bytes']),'mediaType'=>$invalid['mediaType'],'filename'=>$invalid['filename']]);
  $badPayload=$badMeta+['kind'=>'immutable_historical_document_evidence','base64'=>$invalid['base64']??base64_encode($invalid['bytes'])];
  $invalidProjection=$projection;$invalidProjection['objects'][0]['historicalDocuments'][0]=$badMeta;
  $set->execute([json_encode($badPayload),$event]);$projectionSet->execute([json_encode($invalidProjection)]);
  $badResponse=$read('GET',str_replace($sha,$badHash,$path),[],$cookies);assertSameValue(503,$badResponse['status'],'matched corruption rejected '.$invalid['filename']);assertSameValue(false,str_contains($badResponse['body'],$canary),'matched corruption no bytes');
 }
 $projectionSet->execute([json_encode($projection)]);$set->execute(['{',$event]);assertSameValue(503,$read('GET',$path,[],$cookies)['status'],'malformed stored event JSON unavailable');
 $set->execute([json_encode($payload),$event]);$projectionSet->execute(['{']);assertSameValue(503,$read('GET',$path,[],$cookies)['status'],'malformed saved metadata JSON unavailable');$projectionSet->execute([json_encode($projection)]);
 $set->execute([json_encode($payload),$event]);
 $f->insert($p.'fm2_otiz_v2_events',['calculation_id'=>null,'event_type'=>'document_evidence','payload_json'=>json_encode($payload),'actor_user_id'=>96,'created_at'=>$at]);$duplicate=(int)$db->insert_id;
 assertSameValue(503,$read('GET',$path,[],$cookies)['status'],'ambiguous evidence rejected');$db->query("DELETE FROM {$p}fm2_otiz_v2_events WHERE id=$duplicate");
 // Fixture mutations above are intentional; each HTTP call has its own before/after fingerprint.
 $set->execute([json_encode($payload),$event]);$kind=$db->prepare("UPDATE {$p}fm2_otiz_v2_events SET event_type=? WHERE id=?");$kind->execute(['unrelated',$event]);assertSameValue(404,$read('GET',$path,[],$cookies)['status'],'event type must bind');$kind->execute(['document_evidence',$event]);
 $set->execute([json_encode(array_replace($payload,['stableLocator'=>'different-locator'])), $event]);assertSameValue(404,$read('GET',$path,[],$cookies)['status'],'locator must bind');$set->execute([json_encode($payload),$event]);
 foreach(['draft','cancelled','deleted'] as $status){$db->prepare("UPDATE {$p}fm2_otiz_calculation_revisions SET status=? WHERE id=701")->execute([$status]);assertSameValue(404,$read('GET',$path,[],$cookies)['status'],'accepted history only '.$status);}$db->query("UPDATE {$p}fm2_otiz_calculation_revisions SET status='accepted' WHERE id=701");
 $directBefore=$fingerprint();$owner=new FMonitor2\Otiz\HistoricalOtizDocumentEvidence($db,$p);$listing=$owner->listing(96,701);assertSameValue(false,str_contains(json_encode($listing),base64_encode($pdf)),'listing does not contain document bytes');assertSameValue($pdf,$owner->download(96,701,4512,$sha)['bytes'],'public application exact download');assertSameValue($directBefore,$fingerprint(),'direct reads preserve all evidence');
 foreach([$f->artifacts.'/server.log',$f->base->safeLog,...(glob($f->base->control.'/yii-runtime/logs/*')?:[])] as $log)if(is_file($log))assertSameValue(false,str_contains(file_get_contents($log),$canary),'no original in logs');
 echo "PASS OTIZ-HISTORICAL-RECONSTRUCTION-001 R6\n";
} finally {if($f!==null)$f->close();}
