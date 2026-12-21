<?php
/** PHOTO-CAPACITY-001 A4: public render, real large rasters, immutable bytes, EXIF. */
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/Support/PhotoCapacityImages.php';
use FMonitor2\InspectionEvidence\InspectionPhotoThumbnail;
$root=sys_get_temp_dir().'/fm2-photo-capacity-'.bin2hex(random_bytes(6));mkdir($root,0700);$service=new InspectionPhotoThumbnail();
$clean=static function($p)use(&$clean){if(is_file($p)||is_link($p)){unlink($p);return;}foreach(scandir($p)as$f)if($f!=='.'&&$f!=='..')$clean($p.'/'.$f);rmdir($p);};
try {
 foreach([[6048,8064,'jpeg',6,[640,480]],[8000,8000,'jpeg',1,[640,640]],[8000,8000,'png',1,[640,640]],[8000,8000,'webp',1,[640,640]]]as[$w,$h,$format,$orientation,$expected]){
  $path=$root.'/source.'.$format;photoCapacityImage($path,$w,$h,$format,$orientation);$sha=hash_file('sha256',$path);
  try{$result=$service->render($path,$sha,$root.'/cache');}catch(Throwable$e){throw new TestFailure('INTENDED_RED 64MP safe thumbnail '.$format.': '.$e->getMessage());}
  assertSameValue($expected,[$result['width'],$result['height']],'independent display geometry');assertSameValue($sha,hash_file('sha256',$path),'original immutable');
  $raster=imagecreatefromstring($result['bytes']);$rgb=imagecolorat($raster,20,20);$channels=[($rgb>>16)&255,($rgb>>8)&255,$rgb&255];
  if($format==='png')assertSameValue(true,(($rgb>>24)&127)>=60&&(($rgb>>24)&127)<=65,'PNG transparency preserved');
  assertSameValue(true,$orientation===6?$channels[2]>150&&$channels[0]<80:$channels[0]>150&&$channels[2]<80,'visible corner respects EXIF rotation');unset($raster);
  assertSameValue($result,$service->render($path,$sha,$root.'/cache'),'repeat valid cached derivative');
 }
 // Progressive JPEG uses coefficient buffering: separate fixture worker keeps parent RSS honest.
 $progressive=$root.'/progressive.jpg';photoCapacityImage($progressive,8000,8000,'jpeg',1,true);
 $result=$service->render($progressive,hash_file('sha256',$progressive),$root.'/progressive-cache');assertSameValue([640,640],[$result['width'],$result['height']],'progressive64MP supported');
 // Concurrent cold reads may succeed or return bounded busy/retry; every retry then yields identical bytes.
 $worker=$root.'/render.php';file_put_contents($worker,'<?php require '.var_export(dirname(__DIR__,2).'/app/autoload.php',true).';try{$r=(new FMonitor2\\InspectionEvidence\\InspectionPhotoThumbnail())->render($argv[1],hash_file("sha256",$argv[1]),$argv[2]);echo json_encode(["sha"=>hash("sha256",$r["bytes"])]);}catch(RuntimeException $e){echo json_encode(["retry"=>$e->getMessage()]);}');
 $temporaryBefore=glob(sys_get_temp_dir().'/fm2-vips-*')?:[];$children=[];$started=microtime(true);for($i=0;$i<4;$i++){$out=$root.'/child-'.$i.'.json';$proc=proc_open([PHP_BINARY,'-d','memory_limit=256M',$worker,$progressive,$root.'/race-cache'],[0=>['file','/dev/null','r'],1=>['file',$out,'w'],2=>['file',$root.'/child-'.$i.'.err','w']],$pipes);$children[]=[$proc,$out];}
 foreach($children as[$proc,$out]){do{$state=proc_get_status($proc);if(!$state['running'])break;usleep(10000);}while(microtime(true)-$started<20);if($state['running'])proc_terminate($proc,9);proc_close($proc);assertSameValue(0,$state['exitcode'],'bounded child exits cleanly');$observed=json_decode(file_get_contents($out),true,flags:JSON_THROW_ON_ERROR);assertSameValue(true,isset($observed['sha'])||str_contains(strtolower($observed['retry']??''),'busy'),'cold concurrent miss succeeds or explicit retry');}
 assertSameValue($temporaryBefore,glob(sys_get_temp_dir().'/fm2-vips-*')?:[],'decoder workspaces removed after success/busy');
 $retry=$service->render($progressive,hash_file('sha256',$progressive),$root.'/race-cache');assertSameValue($result['bytes'],$retry['bytes'],'retry after contention stable');
 foreach(glob($root.'/race-cache/checklist-thumbnails/.*')?:[]as$temp)if(!in_array(basename($temp),['.','..'],true))assertSameValue(false,is_dir($temp),'no abandoned decoder workspace');
 foreach(['jpeg','png','webp']as$format){$bad=$root.'/broken.'.$format;file_put_contents($bad,'broken');try{$service->render($bad,hash_file('sha256',$bad),$root.'/cache');throw new TestFailure('malformed accepted');}catch(RuntimeException$e){assertSameValue(true,str_contains($e->getMessage(),'raster'),'malformed raster rejected');}}
 $small=$root.'/small.png';photoCapacityImage($small,2,2,'png');$raw=file_get_contents($small);$ihdr=pack('NN',8000,8001).substr($raw,24,5);$raw=substr($raw,0,16).$ihdr.pack('N',crc32('IHDR'.$ihdr)).substr($raw,33);$path=$root.'/oversize.png';file_put_contents($path,$raw);
 try{$service->render($path,hash_file('sha256',$path),$root.'/cache');throw new TestFailure('over64MP accepted');}catch(RuntimeException$e){assertSameValue(true,str_contains($e->getMessage(),'bounds'),'oversize rejected by bounds before decoder');}
 echo "PASS PHOTO-CAPACITY-001 large thumbnail, EXIF, boundaries, cache\n";
}finally{$clean($root);}
