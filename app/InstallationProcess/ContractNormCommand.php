<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;
final class ContractNormCommand
{
 private const FIELDS=['requestId','objectId','actorId','expectedRevision','days','contractNumber','sourceSha256','sourceRow'];
 public static function normalize(array$i):?array{foreach(self::FIELDS as$f)if(!array_key_exists($f,$i))return null;if(array_diff(array_keys($i),self::FIELDS)!==[])return null;if(!is_string($i['requestId'])||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/DiD',$i['requestId'])!==1)return null;foreach(['objectId','actorId']as$f)if(!is_int($i[$f])||$i[$f]<1)return null;if(!is_int($i['expectedRevision'])||$i['expectedRevision']<0||!is_int($i['days'])||$i['days']<1||$i['days']>36600)return null;foreach(['contractNumber','sourceRow']as$f)if(!is_string($i[$f])||trim($i[$f])===''||mb_strlen(trim($i[$f]))>255)return null;if(!is_string($i['sourceSha256'])||preg_match('/^[a-f0-9]{64}$/D',$i['sourceSha256'])!==1)return null;return['requestId'=>strtolower($i['requestId']),'objectId'=>$i['objectId'],'actorId'=>$i['actorId'],'expectedRevision'=>$i['expectedRevision'],'days'=>$i['days'],'contractNumber'=>trim($i['contractNumber']),'sourceSha256'=>$i['sourceSha256'],'sourceRow'=>trim($i['sourceRow'])];}
 public static function fingerprint(array$c):string{$x=[];foreach(self::FIELDS as$f)$x[$f]=$c[$f];return hash('sha256',json_encode($x,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));}
}
