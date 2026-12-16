<?php
declare(strict_types=1);
namespace FMonitor2\YiiRuntime\Commands;
use FMonitor2\InstallationProcess\{ContractNormApplication,ContractNormImportApplication};
use yii\console\Controller;
final class ContractNormController extends Controller
{
 public ?string $file=null;
 public ?int $actor=null;
 public int $apply=0;
 public function options($actionID):array{return array_merge(parent::options($actionID),['file','actor','apply']);}
 public function actionImport():int
 {
  if(!is_string($this->file)||$this->file===''||($this->apply===1&&(!$this->actor||$this->actor<1))||!in_array($this->apply,[0,1],true))return$this->finish(['status'=>'rejected'],64);$actor=$this->actor??0;
  try{$raw=file_get_contents($this->file);if($raw===false)throw new \RuntimeException();$input=json_decode($raw,true,flags:JSON_THROW_ON_ERROR);if(!is_array($input))throw new \RuntimeException();$db=new \mysqli((string)getenv('FMONITOR_DB_HOST'),(string)getenv('FMONITOR_DB_USER'),(string)getenv('FMONITOR_DB_PASSWORD'),(string)getenv('FMONITOR_DB_NAME'),(int)(getenv('FMONITOR_DB_PORT')?:3306));$db->set_charset('utf8mb4');$result=(new ContractNormImportApplication(new ContractNormApplication($db,(string)getenv('FMONITOR_PROCESS_TABLE_PREFIX'))))->run($input,$actor,$this->apply===1);$db->close();return$this->finish($result,in_array($result['status'],['preview','applied','replayed'],true)?0:1);}catch(\Throwable){return$this->finish(['status'=>'rejected'],65);}
 }
 private function finish(array$r,int$c):int{echo json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),"\n";return$c;}
}
