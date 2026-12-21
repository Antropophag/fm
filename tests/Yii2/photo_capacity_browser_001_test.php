<?php
/** PHOTO-CAPACITY-001 A3-A5: historical120 fixture + actual browser queue/gallery. */
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require __DIR__.'/InspectionFixture.php';require dirname(__DIR__).'/Support/PhotoCapacityImages.php';
$f=null;$process=null;
try {
 $f=new InspectionFixture(dirname(__DIR__,2));$f->open();$h=$f->http;
 $dir=$h->base->privateRoot.'/checklist';if(!is_dir($dir))mkdir($dir,0700,true);
 foreach([0=>120,1=>150]as$section=>$count)for($n=0;$n<$count;$n++){$bytes=InspectionFixture::png($n);$sha=hash('sha256',$bytes);file_put_contents($dir.'/'.$sha.'.bin',$bytes);$h->insert($h->p.'fm2_checklist_photos',['installation_case_id'=>6101,'section_id'=>$section,'upload_operation_id'=>InspectionFixture::operation(50000+$section*1000+$n)['clientOperationId'],'sha256'=>$sha,'mime_type'=>'image/png','byte_size'=>strlen($bytes),'original_name'=>'history-'.$section.'-'.$n.'.png','storage_name'=>$sha.'.bin','actor_user_id'=>73,'device_time'=>'2026-09-10T09:00:00+03:00','server_received_at'=>'2026-09-10 06:00:00']);}
 $large=$h->artifacts.'/large.jpg';photoCapacityImage($large,6048,8064,'jpeg',6);$boundary=$h->artifacts.'/boundary.jpg';photoCapacityImage($boundary,8000,8000);
 $config=$h->artifacts.'/capacity-browser.json';$log=$h->artifacts.'/capacity-browser.log';
 file_put_contents($config,json_encode(['origin'=>'http://127.0.0.1:'.$h->server['port'],'email'=>$h->emails[73],'password'=>$h->password,'artifacts'=>$h->artifacts,'large'=>$large,'boundary'=>$boundary,'playwright'=>getenv('FMONITOR_TEST_PLAYWRIGHT_MODULE')?:dirname($h->root).'/shlz-ui/node_modules/playwright'],JSON_THROW_ON_ERROR));chmod($config,0600);
 $process=proc_open([getenv('FMONITOR_TEST_NODE_BINARY')?:'node',dirname(__DIR__).'/Support/photo_capacity_browser.cjs',$config],[0=>['file','/dev/null','r'],1=>['file',$log,'w'],2=>['file',$log,'a']],$pipes,$h->root);
 $deadline=microtime(true)+180;do{$state=proc_get_status($process);if(!$state['running'])break;usleep(20000);}while(microtime(true)<$deadline);
 if($state['running'])throw new TestFailure('browser bounded timeout '.$h->artifacts);$exit=$state['exitcode'];proc_close($process);$process=null;
 assertSameValue(0,$exit,'INTENDED_RED browser capacity '.file_get_contents($log));
 assertSameValue(300,count($h->rows('fm2_checklist_photos')),'270 history plus30 uploaded after replay');
 assertSameValue(30,count($h->rows('fm2_checklist_operations')),'only30 photo facts, no checklist changes');echo 'PASS PHOTO-CAPACITY-001 browser '.$h->artifacts."\n";
}finally{if(is_resource($process)){proc_terminate($process,9);proc_close($process);}if($f)$f->close();}
