#!/usr/bin/env php
<?php
declare(strict_types=1);

require dirname(__DIR__).'/app/autoload.php';

use FMonitor2\InstallationProcess\FactoryNumberAddressCorrectionPermissionProvisioning;
use FMonitor2\InstallationProcess\MariaDbEffectiveObjectDetails;
use FMonitor2\InstallationProcess\MariaDbFactoryNumberReconciliationStore;
use FMonitor2\InstallationProcess\ProductionFactoryNumberReconciliationFactory;
use FMonitor2\Runtime\RuntimeConfiguration;

function failCli(string $reason,int $code=64):never{fwrite(STDERR,$reason."\n");exit($code);}
function uuidCli():string{$h=bin2hex(random_bytes(16));return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-8'.substr($h,17,3).'-'.substr($h,20,12);}
function optionsCli(array $args):array{$out=[];foreach($args as$arg){if(!str_starts_with($arg,'--')||!str_contains($arg,'='))failCli('INVALID_ARGUMENTS');[$key,$value]=explode('=',substr($arg,2),2);if($key===''||$value===''||isset($out[$key]))failCli('INVALID_ARGUMENTS');$out[$key]=$value;}return$out;}
function jsonFileCli(string $path):array{if($path===''||$path[0]!=='/'||!is_file($path)||is_link($path))failCli('INPUT_INVALID');$size=filesize($path);if($size===false||$size<2||$size>536870912)failCli('INPUT_INVALID');$bytes=file_get_contents($path);if(!is_string($bytes))failCli('INPUT_INVALID');$value=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);if(!is_array($value))failCli('INPUT_INVALID');return$value;}

try{
    $args=$argv;array_shift($args);$command=array_shift($args)??'';$options=optionsCli($args);
    $env=getenv();if(!is_array($env))throw new RuntimeException('CONFIGURATION_INVALID');$config=RuntimeConfiguration::fromEnvironment($env);
    mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);$db=new mysqli($config->value('FMONITOR_DB_HOST'),$config->value('FMONITOR_DB_USER'),$config->value('FMONITOR_DB_PASSWORD'),$config->value('FMONITOR_DB_NAME'),(int)$config->value('FMONITOR_DB_PORT'));$db->set_charset('utf8mb4');$prefix=$config->value('FMONITOR_PROCESS_TABLE_PREFIX');$clock=static fn():string=>gmdate('Y-m-d\TH:i:s\Z');
    if($command==='provision-role'){
        if($options!==[])failCli('INVALID_ARGUMENTS');FactoryNumberAddressCorrectionPermissionProvisioning::apply($db,$prefix);$result=['status'=>'ok','operation'=>'provision-role'];
    }elseif($command==='publish'){
        if(array_keys($options)!==['input','scope']&&array_keys($options)!==['scope','input'])failCli('INVALID_ARGUMENTS');if(preg_match('/^[0-9a-f]{64}$/D',$options['scope'])!==1)failCli('INVALID_SCOPE');$input=jsonFileCli($options['input']);$store=new MariaDbFactoryNumberReconciliationStore($db,$prefix);$head=$store->head($options['scope']);$revision=$head?(int)$head['revision']:0;$run=uuidCli();$published=ProductionFactoryNumberReconciliationFactory::publisher($db,$prefix,$clock)->publish($options['scope'],$run,$revision,$input);$result=['operation'=>'publish','scope'=>$options['scope'],'runId'=>$run]+$published;
    }elseif(in_array($command,['refresh','rematch'],true)){
        foreach(array_keys($options)as$key)if(!in_array($key,['scope','orders','legacy'],true))failCli('INVALID_ARGUMENTS');
        if(!isset($options['scope'])||preg_match('/^[0-9a-f]{64}$/D',$options['scope'])!==1)failCli('INVALID_ARGUMENTS');
        $orders=null;$legacy=[];
        if(isset($options['orders'])){$document=jsonFileCli($options['orders']);$orders=$document['results']['orders']??$document['orders']??$document;if(!array_is_list($orders))failCli('ORDERS_INVALID');}
        if(isset($options['legacy'])){$document=jsonFileCli($options['legacy']);$legacy=$document['rows']??$document;if(!array_is_list($legacy))failCli('LEGACY_INVALID');}
        $run=uuidCli();$published=(new \FMonitor2\InstallationProcess\FactoryNumberSnapshotRefresh($db,$prefix,$clock))->refresh($options['scope'],$run,$orders,$legacy);
        $result=['operation'=>$command,'scope'=>$options['scope'],'runId'=>$run]+$published;
    }elseif($command==='export-targets'){
        foreach(array_keys($options)as$key)if($key!=='output')failCli('INVALID_ARGUMENTS');$table=$prefix.'fm_maintable';$ids=$db->query("SELECT id FROM `{$table}` ORDER BY id")->fetch_all(MYSQLI_NUM);$reader=MariaDbEffectiveObjectDetails::create($db,$prefix,$prefix);$targets=[];foreach($ids as[$rawId]){$id=(int)$rawId;$details=$reader->read($id);$targets[]=['objectId'=>$id,'address'=>$details['address']['value']??null,'entrance'=>$details['entrance']['value']??null,'registrationNumber'=>$details['regnumber']['value']??null,'factoryNumber'=>$details['zavnumber']['value']??null,'capacityKg'=>$details['weight']['value']??null,'speedMps'=>$details['speed']['value']??null,'floors'=>$details['floors']['value']??null,'stopsCount'=>$details['stops']['value']??null,'detailsRevision'=>$details['_revision']];}$document=['version'=>1,'exportedAt'=>$clock(),'count'=>count($targets),'targets'=>$targets];$json=json_encode($document,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        if(isset($options['output'])){$path=$options['output'];if($path===''||$path[0]!=='/'||is_dir($path)||is_link($path))failCli('OUTPUT_INVALID');$dir=dirname($path);if(!is_dir($dir))failCli('OUTPUT_INVALID');$temp=tempnam($dir,'.factory-targets-');if($temp===false)throw new RuntimeException();try{if(file_put_contents($temp,$json,LOCK_EX)!==strlen($json))throw new RuntimeException();chmod($temp,0600);if(!rename($temp,$path))throw new RuntimeException();}finally{if(is_file($temp))unlink($temp);}$result=['status'=>'ok','operation'=>'export-targets','count'=>count($targets),'output'=>$path];}else{fwrite(STDOUT,$json);$db->close();exit(0);}
    }else failCli('USAGE: fmonitor2-factory-reconciliation.php provision-role | publish --input=/absolute/input.json --scope=<sha256> | refresh --scope=<sha256> [--orders=/absolute/orders.json] [--legacy=/absolute/legacy.json] | rematch --scope=<sha256> | export-targets [--output=/absolute/file.json]');
    fwrite(STDOUT,json_encode($result,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");$db->close();exit(in_array($result['status']??null,['ok','applied','replayed'],true)?0:2);
}catch(Throwable $error){fwrite(STDERR,"FACTORY_RECONCILIATION_FAILED\n");exit(70);}
