<?php
declare(strict_types=1);
/** PHOTO-CAPACITY-001 synthetic fixtures; no archive evidence is committed or copied. */
function photoCapacityImagePixels(string $path,int $width,int $height,string $format='jpeg',int $orientation=1,bool $progressive=false):void
{
 if($format==='png'){
  $chunk=static fn($type,$data)=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
  $stream=fopen($path,'wb');fwrite($stream,"\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',$width,$height,8,6,0,0,0)));
  $deflate=deflate_init(ZLIB_ENCODING_DEFLATE);
  for($y=0;$y<$height;$y++){$top=$y<intdiv($height,2);$left=$top?"\xe6\x1e\x1e\x80":"\x1e\x1e\xe6\xff";$right=$top?"\x1e\xdc\x1e\xff":"\xdc\xdc\x1e\xff";$row="\0".str_repeat($left,intdiv($width,2)).str_repeat($right,$width-intdiv($width,2));$bytes=deflate_add($deflate,$row,$y===$height-1?ZLIB_FINISH:ZLIB_NO_FLUSH);if($bytes!=='')fwrite($stream,$chunk('IDAT',$bytes));}
  fwrite($stream,$chunk('IEND',''));fclose($stream);return;
 }
 $image=imagecreatetruecolor($width,$height);
 $colors=[[230,30,30],[30,220,30],[30,30,230],[220,220,30]];
 foreach($colors as$i=>$rgb){$x=($i%2)*intdiv($width,2);$y=intdiv($i,2)*intdiv($height,2);imagefilledrectangle($image,$x,$y,$x+intdiv($width,2)-1,$y+intdiv($height,2)-1,imagecolorallocate($image,...$rgb));}
 if($progressive&&$format==='jpeg')imageinterlace($image,true);
 $encoder='image'.$format;$encoder($image,$path);unset($image);
 if($format==='jpeg'&&$orientation!==1){$raw=file_get_contents($path);$exif="Exif\0\0II".pack('vVv',42,8,1).pack('vvVv',274,3,1,$orientation)."\0\0".pack('V',0);file_put_contents($path,substr($raw,0,2)."\xff\xe1".pack('n',strlen($exif)+2).$exif.substr($raw,2));}
}

function photoCapacityImage(string $path,int $width,int $height,string $format='jpeg',int $orientation=1,bool $progressive=false):void
{
 if($width<1||$height<1||$width*$height>64000000||!in_array($format,['jpeg','png','webp'],true))throw new RuntimeException('Invalid bounded fixture');
 $log=$path.'.generation.log';$cmd=[PHP_BINARY,'-d','memory_limit=640M',__FILE__,'generate',$path,(string)$width,(string)$height,$format,(string)$orientation,$progressive?'1':'0'];
 if(PHP_OS_FAMILY==='Linux')$cmd=array_merge(['/usr/bin/prlimit','--as=1073741824','--cpu=20','--fsize=41943040','--'],$cmd);
 $proc=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file',$log,'w'],2=>['file',$log,'a']],$pipes);if(!is_resource($proc))throw new RuntimeException('SETUP_FAILURE fixture generator');
 $deadline=microtime(true)+25;do{$state=proc_get_status($proc);if(!$state['running'])break;usleep(10000);}while(microtime(true)<$deadline);
 if($state['running']){proc_terminate($proc,9);proc_close($proc);throw new RuntimeException('SETUP_FAILURE fixture timeout');}
 proc_close($proc);if($state['exitcode']!==0)throw new RuntimeException('SETUP_FAILURE bounded fixture '.file_get_contents($log));unlink($log);
}
if(($argv[1]??null)==='generate'){photoCapacityImagePixels($argv[2],(int)$argv[3],(int)$argv[4],$argv[5],(int)$argv[6],($argv[7]??'0')==='1');exit;}
