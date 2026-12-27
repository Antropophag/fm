<?php
declare(strict_types=1);
namespace FMonitor2\YiiRuntime\Commands;

use FMonitor2\InstallationProcess\{FactoryNumberDailyApplication,FactoryNumberLinkCommand,FactoryNumberMatchInvalidation,FactoryNumberReconciliationNotificationApplication,FactoryNumberRuntimeSchemaMigration,MariaDbFactoryNumberLegacyHouseSource,MariaDbFactoryNumberProjection,MariaDbFactoryNumberReconciliationStore,MariaDbFactoryNumberTargets,MariaDbSqlServerEquipmentFactsTransport,NativeErpFactoryNumberCatalogSource,ProductionFactoryNumberLinkFactory};
use FMonitor2\Jobs\{JobsRuntimeConfiguration,MariaDbFactoryNumberIntegrationRefresh,MariaDbJobsConnection,MariaDbJobsSession,MariaDbOutbox};

/** CLI/Jobs composition. SQL Server is read-only; all mutations use owned local application seams. */
final class FactoryNumberDailyController
{
    public static function runJob(array$job,JobsRuntimeConfiguration$config,?callable$catalogReader=null):array
    {
        $payload=$job['payload']??null;if(!is_array($payload)||!is_string($job['jobIdentity']??null))return['status'=>'invalid'];$scope=$config->erpFactoryNumberScopeKey();if($scope===null||($payload['scopeKey']??null)!==$scope)return['status'=>'invalid'];
        $db=MariaDbJobsConnection::open($config);$clock=static fn()=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
        try{
            FactoryNumberRuntimeSchemaMigration::assertCompatible($db,$config->prefix());$kind=$payload['kind']??null;
            if ($kind === 'daily') {
                $source = $catalogReader ?? static function () use ($config, $clock, $db): array {
                    $erp = $config->erpEquipmentFacts();
                    $numbers = MariaDbFactoryNumberTargets::create($db, $config->prefix())->linkedNumbers();
                    return (new NativeErpFactoryNumberCatalogSource(
                        new MariaDbSqlServerEquipmentFactsTransport($erp), $clock, 150000, $erp->timeoutSeconds
                    ))->fetch($numbers);
                };
                $dictionaryEvidence = $config->erpFactoryNumberDictionaryEvidence();
                $legacyHouseSource = self::legacyHouseSource($config);
            }
            else{$source=static fn()=>throw new \LogicException('LOCAL_REMATCH_HAS_NO_ERP_SOURCE');$dictionaryEvidence=null;$legacyHouseSource=null;}
            $command=['scopeKey'=>$scope,'runId'=>$job['jobIdentity'],'attemptId'=>self::uuid(hash('sha256',$job['jobIdentity']."\0".(string)($job['attempt']??0))),'kind'=>$kind,'requestedRevision'=>$payload['requestedRevision']??null];$result=FactoryNumberDailyApplication::production($db,$config->prefix(),$source,$clock,$dictionaryEvidence,$legacyHouseSource)->execute($command);
            if(!in_array($result['status']??null,['published','replayed','unchanged'],true)){self::notifyFailure($db,$config,$clock,$scope,(string)($result['failureCode']??'RECONCILIATION_FAILED'));return$result+['assigned'=>0,'notified'=>0];}
            $work=(new MariaDbFactoryNumberProjection(new MariaDbFactoryNumberReconciliationStore($db,$config->prefix())))->dailyWork($scope);if(($work['status']??null)!=='ok')return$result+['assigned'=>0,'notified'=>0];
            $assigned=0;$assignmentFailures=0;
            {$link=ProductionFactoryNumberLinkFactory::forDailyJob($db,$config->prefix(),$clock);foreach($work['rows']as$row){if(($row['status']??null)!=='qualified_unique'||!($row['numberMissing']??true))continue;$object=(int)($row['objectId']??0);$details=(int)($row['fm']['detailsRevision']??-1);if($object<1||$details<0)continue;$request=self::uuid(hash('sha256',implode("\0",[$scope,(string)$work['revision'],(string)$object,(string)$details,'auto_fill_empty'])));$out=$link->execute(new FactoryNumberLinkCommand($request,$scope,(int)$work['revision'],$object,$details));if(($out['status']??null)==='applied')$assigned++;elseif(!in_array($out['status']??null,['replayed','skipped','conflict'],true))$assignmentFailures++;}}
            // Read committed link events even when this recovery attempt assigned zero rows.
            // If assignment N committed before this post-step failed, retry enqueues it; if
            // later rows committed too, their newer event produces one new coalesced pair.
            $refresh=(new MariaDbFactoryNumberIntegrationRefresh($db,$config->prefix()))->enqueue((string)$work['runId']);
            if($assignmentFailures>0)throw new \RuntimeException('FACTORY_NUMBER_ASSIGNMENT_PERSISTENCE_UNAVAILABLE');
            if($assigned>0){$db->begin_transaction();try{FactoryNumberMatchInvalidation::afterObjectChange($db,$config->prefix());$db->commit();}catch(\Throwable$error){$db->rollback();throw$error;}}
            $problems=self::problems($work['rows'],$scope,$config->optionalValue('FMONITOR_PUBLIC_BASE_URL'));$notified=self::notifyComplete($db,$config,$clock,$scope,$problems);return$result+['assigned'=>$assigned,'assignmentFailures'=>0,'integrationRefreshJobs'=>(int)$refresh['created'],'integrationRefreshEventId'=>$refresh['latestEventId'],'notified'=>$notified,'problemRows'=>$problems];
        }finally{$db->close();}
    }
    public static function legacyHouseSource(JobsRuntimeConfiguration$config):?callable
    {
        if(!$config->legacyChecklistSyncEnabled())return null;$settings=$config->legacyChecklistSource();
        return static function()use($settings):array{$db=new \mysqli($settings['host'],$settings['user'],$settings['password'],$settings['database'],$settings['port']);try{$db->set_charset('utf8mb4');return(new MariaDbFactoryNumberLegacyHouseSource($db,$settings['prefix'],200000))->read();}finally{$db->close();}};
    }
    private static function problems(array$rows,string$scope,?string$base):array
    {
        $out=[];foreach($rows as$row){if(($row['status']??null)==='qualified_unique'||!($row['numberMissing']??true))continue;$problem=['kind'=>self::kind((string)($row['status']??'unknown')),'objectId'=>(int)$row['objectId'],'reasonCode'=>(string)($row['reasonCode']??$row['status']??'unknown')];if(is_array($row['fm']??null)){$fm=$row['fm'];$problem['address']=(string)($fm['readableAddress']??$fm['address']??'');$problem['entrance']=(string)($fm['entrance']??'');$problem['registrationNumber']=(string)($fm['registrationNumber']??'');if(is_string($base)&&filter_var($base,FILTER_VALIDATE_URL)!==false&&str_starts_with($base,'https://'))$problem['summaryUrl']=rtrim($base,'/').'/pilot/admin/factory-number-reconciliation?'.http_build_query(['scope'=>$scope,'q'=>$problem['registrationNumber']!==''?$problem['registrationNumber']:$problem['address']],'','&',PHP_QUERY_RFC3986).'#object-'.(int)$row['objectId'];}$problem['candidates']=array_map(static fn(array$c):array=>['surveyId'=>$c['surveyId']??null,'orderId'=>$c['orderId']??null,'unitId'=>$c['unitId']??null,'factoryNumber'=>$c['factoryNumber']??null,'address'=>$c['rawAddress']??null],$row['candidates']??[]);usort($problem['candidates'],static fn($a,$b)=>[$a['surveyId'],$a['unitId']]<=>[$b['surveyId'],$b['unitId']]);$diff=[];foreach($row['discrepancies']??[]as$d)if(is_array($d))$diff[]=['field'=>$d['field']??null,'state'=>$d['state']??null,'fm'=>$d['fm']??null,'source'=>$d['source']??null];if($diff!==[])$problem['discrepancies']=$diff;$out[]=$problem;}usort($out,static fn($a,$b)=>$a['objectId']<=>$b['objectId']);return$out;
    }
    private static function notifyComplete(\mysqli$db,JobsRuntimeConfiguration$config,callable$clock,string$scope,array$problems):int
    {
        $email=$config->erpFactoryNumberOwnerEmail();if($email===null)return 0;$db->begin_transaction();try{$app=new FactoryNumberReconciliationNotificationApplication($db,$config->prefix(),new MariaDbOutbox($db,$config->prefix(),$clock),\Closure::fromCallable($clock));$r=$app->publish($scope,'complete',$problems,null,$email);$db->commit();return(int)($r['notified']??0);}catch(\Throwable$error){$db->rollback();throw$error;}
    }
    private static function notifyFailure(\mysqli$db,JobsRuntimeConfiguration$config,callable$clock,string$scope,string$code):void
    {
        $email=$config->erpFactoryNumberOwnerEmail();if($email===null)return;try{$db->begin_transaction();$app=new FactoryNumberReconciliationNotificationApplication($db,$config->prefix(),new MariaDbOutbox($db,$config->prefix(),$clock),\Closure::fromCallable($clock));$app->publish($scope,'failure',[],['kind'=>'source-failure','sourceKey'=>'erp-factory-source','failureCode'=>self::kind($code)],$email);$db->commit();}catch(\Throwable){$db->rollback();}
    }
    private static function kind(string$v):string{$v=strtolower(str_replace('_','-',$v));return preg_match('/^[a-z][a-z0-9.-]{0,63}$/D',$v)===1?$v:'unknown';}
    private static function uuid(string$h):string{$h[12]='4';$h[16]=dechex((hexdec($h[16])&3)|8);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20,12);}
}
