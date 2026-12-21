<?php
/** PHOTO-CAPACITY-001 A1-A2: real HTTP, independent expected counts and forced SQL contention. */
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/InspectionFixture.php';
$f=null;$second=null;$multi=null;
try {
 $f=new InspectionFixture(dirname(__DIR__,2));$f->open();$h=$f->http;
 $csrf=InspectionFixture::csrf($f->page());$revision=0;$sequence=33000;
 $photo=static function(int $section,int $revision,int $seq,string $bytes):array {
  return ['clientOperationId'=>InspectionFixture::operation($seq)['clientOperationId'],'deviceInstallationId'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb','deviceTime'=>'2026-09-10T09:00:00+03:00','type'=>'photo_uploaded','sectionId'=>$section,'baseRevision'=>$revision,'mime'=>'image/png','size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'originalName'=>'capacity-'.$seq.'.png'];
 };
 // A second independent PHP server and login avoid web-server/session serialization.
 $first=$h->server;$h->start();$second=$h->server;$h->server=$first;
 $cookies2=[];$h->login($cookies2,73);$page2=$h->request('GET','/pilot/objects/4512/checklist',[],$cookies2);$csrf2=InspectionFixture::csrf($page2);
 foreach(range(0,7) as $section) {
  $firstOp=null;$firstBytes=null;
  for($n=0;$n<149;$n++) {
   $bytes=InspectionFixture::png($n);$op=$photo($section,$revision,$sequence++,$bytes);
   InspectionFixture::result($f->send($op,$csrf,bytes:$bytes),200,'accepted');$revision++;
   if($n===0){$firstOp=$op;$firstBytes=$bytes;}
  }
  $beforeCount=count($h->rows('fm2_checklist_operations'));
  $h->db->begin_transaction();$h->db->query("SELECT id FROM {$h->p}fm2_installation_cases WHERE id=6101 FOR UPDATE");
  $multi=curl_multi_init();$handles=[];$ops=[];
  foreach([0,1]as$which) {
   $bytes=InspectionFixture::png(200+$which);$op=$photo($section,$revision,$sequence++,$bytes);$ops[]=$op;
   $cookie=$which?$cookies2:$f->cookies;$headers=['Content-Type: image/png','X-FM2-CSRF: '.($which?$csrf2:$csrf),'Origin: http://127.0.0.1:'.($which?$second['port']:$first['port']),'Sec-Fetch-Site: same-origin','X-FM2-Operation: '.base64_encode(json_encode($op,JSON_THROW_ON_ERROR)),'Cookie: '.implode('; ',array_map(fn($k,$v)=>$k.'='.$v,array_keys($cookie),$cookie))];
   $ch=curl_init('http://127.0.0.1:'.($which?$second['port']:$first['port']).'/pilot/objects/4512/checklist/photos');curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$bytes,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20]);curl_multi_add_handle($multi,$ch);$handles[]=$ch;
  }
  $deadline=microtime(true)+5;$blocked=0;
  do {
   curl_multi_exec($multi,$running);usleep(20000);
   $blocked=(int)$h->db->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB='".$h->database."' AND ID<>".$h->db->thread_id." AND COMMAND='Query' AND INFO LIKE '%FOR UPDATE%'")->fetch_column();
  }while($blocked<2&&microtime(true)<$deadline);
  $h->db->commit();
  do{curl_multi_exec($multi,$running);if($running)curl_multi_select($multi,.1);}while($running);
  $out=[];foreach($handles as$ch){$out[]=json_decode(curl_multi_getcontent($ch),true,flags:JSON_THROW_ON_ERROR);curl_multi_remove_handle($multi,$ch);}curl_multi_close($multi);$multi=null;
  assertSameValue(true,$blocked>=2,'two independent uploads reached row-lock contention: '.json_encode(array_map(fn($r)=>array_intersect_key($r,array_flip(['status','reasonCode','reason'])),$out)));
  $statuses=array_column($out,'status');sort($statuses);assertSameValue(['accepted','rejected'],$statuses,'INTENDED_RED exactly one150th upload wins section'.$section);
  $loser=$out[0]['status']==='accepted'?1:0;assertSameValue('PHOTO_LIMIT_REACHED',$out[$loser]['reasonCode'],'loser reaches serialized capacity check');$revision++;
  assertSameValue($beforeCount+1,count($h->rows('fm2_checklist_operations')),'race appends one operation only');
  $projection=InspectionFixture::projection($f->page());$bucket=array_values(array_filter($projection['photos'],fn($p)=>$p['sectionId']===$section));assertSameValue(150,count($bucket),'exact active capacity');assertSameValue([],array_values($projection['items']),'photos do not complete items');assertSameValue([],array_values($projection['completedSections']),'photos do not complete sections');
  $before=$h->facts();InspectionFixture::result($f->send($firstOp,$csrf,bytes:$firstBytes),200,'duplicate');
  InspectionFixture::result($f->send($photo($section,$revision,$sequence++,$firstBytes),$csrf,bytes:$firstBytes),200,'duplicate');
  $bytes=InspectionFixture::png(220);$rejected=InspectionFixture::result($f->send($photo($section,$revision,$sequence++,$bytes),$csrf,bytes:$bytes),422,'rejected');assertSameValue('PHOTO_LIMIT_REACHED',$rejected['reasonCode'],'151 rejected after resync');assertSameValue($before,$h->facts(),'replay/rejection no new facts');
  $revoke=['clientOperationId'=>InspectionFixture::operation($sequence++)['clientOperationId'],'deviceInstallationId'=>$firstOp['deviceInstallationId'],'deviceTime'=>$firstOp['deviceTime'],'type'=>'photo_revoked','sectionId'=>$section,'baseRevision'=>$revision,'photoId'=>$bucket[0]['id'],'reason'=>'Ошибочный снимок'];
  InspectionFixture::result($f->send($revoke,$csrf),200,'accepted');$revision++;InspectionFixture::result($f->send($revoke,$csrf),200,'duplicate');
  InspectionFixture::result($f->send($photo($section,$revision,$sequence++,$bytes),$csrf,bytes:$bytes),200,'accepted');$revision++;
  $rows=array_values(array_filter($h->rows('fm2_checklist_photos'),fn($p)=>(int)$p['section_id']===$section));assertSameValue(151,count($rows),'revoked upload history retained');assertSameValue(1,count(array_filter($rows,fn($p)=>$p['revoked_at']!==null)),'exactly one revoked history row');
 }
 assertSameValue(1200,count(InspectionFixture::projection($f->page())['photos']),'no object-wide150 cap');
 // Header-only oversized input must fail before persistence; exact64MP valid PNG generated streamingly.
 $chunk=static fn($type,$data)=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
 $bytes="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',8000,8001,8,2,0,0,0)).$chunk('IEND','');
 $before=$h->facts();$bad=InspectionFixture::result($f->send($photo(2,$revision,$sequence++,$bytes),$csrf,bytes:$bytes),422,'rejected');assertSameValue('PHOTO_INVALID',$bad['reasonCode'],'over64MP rejected at upload boundary');assertSameValue($before,$h->facts(),'oversize no facts');
 $compressed=deflate_init(ZLIB_ENCODING_DEFLATE);$data='';$row="\0".str_repeat("\x20\x40\x60",8000);for($y=0;$y<8000;$y++)$data.=deflate_add($compressed,$row,$y===7999?ZLIB_FINISH:ZLIB_NO_FLUSH);
 $bytes="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',8000,8000,8,2,0,0,0)).$chunk('IDAT',$data).$chunk('IEND','');
 $projection=InspectionFixture::projection($f->page());$target=array_values(array_filter($projection['photos'],fn($p)=>$p['sectionId']===2))[0];$revoke=array_replace($revoke,['clientOperationId'=>InspectionFixture::operation($sequence++)['clientOperationId'],'sectionId'=>2,'photoId'=>$target['id'],'baseRevision'=>$revision]);InspectionFixture::result($f->send($revoke,$csrf),200,'accepted');$revision++;
 InspectionFixture::result($f->send($photo(2,$revision,$sequence++,$bytes),$csrf,bytes:$bytes),200,'accepted');
 echo "PASS PHOTO-CAPACITY-001 HTTP quotas, concurrency, replay, revoke\n";
} finally {if($f){@$f->http->db->rollback();$f->close();}if($second){proc_terminate($second['process']);proc_close($second['process']);}if($multi)curl_multi_close($multi);}
