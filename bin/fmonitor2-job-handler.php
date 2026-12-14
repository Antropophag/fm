<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/autoload.php';
use FMonitor2\Jobs\{JobHandlerClaim,JobHandlerRuntime,JobsRuntimeConfiguration};
try{$input=stream_get_contents(STDIN,65536);if(!is_string($input)||strlen($input)>65535)throw new InvalidArgumentException();$job=JobHandlerClaim::decode($input);if($job['jobType']==='erp.factory-number.reconcile'&&ini_set('memory_limit','768M')===false)throw new RuntimeException('MEMORY_LIMIT_UNAVAILABLE');$config=JobsRuntimeConfiguration::fromEnvironment();if($job['jobType']==='erp.equipment-facts.sync'){$config->erpEquipmentFacts();$config->erpEquipmentFactsHmacKey();}$result=JobHandlerRuntime::handle($job,$config);echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),"\n";$exit=0;}
catch(InvalidArgumentException|JsonException){echo "{\"ok\":false,\"error\":\"CONFIGURATION_INVALID\"}\n";$exit=64;}
catch(Throwable){echo "{\"status\":\"retryable\",\"failureCode\":\"JOB_HANDLER_FAILED\"}\n";$exit=0;}
exit($exit);
