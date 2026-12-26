<?php
declare(strict_types=1);
namespace FMonitor2\Jobs;
use FMonitor2\InstallationProcess\JobsSchemaMigration;

/** Deployment CLI composition. HTTP callers cannot provide an authority override. */
final class JobsRuntimeCommand
{
    public static function execute(array $arguments): array
    {
        if(PHP_SAPI!=='cli')throw new \InvalidArgumentException('Jobs deployment commands require CLI.');
        $request=JobsRuntimeRequest::parse($arguments);$config=JobsRuntimeConfiguration::fromEnvironment();
        $instance=in_array($request->mode,['worker','scheduler','health','process-health'],true)?$config->instance():null;
        $roles = JobsWorkerRoles::fromEnvironment();
        $claimRole = $request->mode === 'worker' ? $roles->claimRole() : 'all';
        $mailOnly = $roles->isMail() && in_array($request->mode, ['worker','process-health'], true);
        if ($mailOnly) {
            SmtpConfiguration::fromEnvironment(getenv());
        } elseif ($instance !== null) {
            $config->erpEquipmentFacts();
            $config->erpEquipmentFactsHmacKey();
        }
        $smtpConfigured=SmtpConfiguration::isConfigured(getenv());
        if($smtpConfigured&&($request->mode==='scheduler'||($request->mode==='health'&&$config->optionalValue('FMONITOR_RUNTIME_ENV')==='production')))SmtpConfiguration::fromEnvironment(getenv());
        $db=MariaDbJobsConnection::open($config);
        try{
            $prefix = $config->prefix();
            // Container probes only need fresh heartbeats. Startup and full health still verify the schema.
            $processOnly = $request->mode === 'process-health';
            if (!$processOnly && !JobsSchemaMigration::isReady($db, $prefix)) {
                throw new \RuntimeException('JOBS_UNAVAILABLE');
            }
            $session=new MariaDbJobsSession($db,$prefix);$clock=$session->now(...);
            if ($processOnly || $request->mode === 'health') {
                $health = new MariaDbJobsHealth($db, $prefix, $clock, [
                    'workerHeartbeatId'=>$roles->workerId($instance), 'schedulerHeartbeatId'=>'scheduler:'.$instance,
                    'workerFreshSeconds'=>120, 'schedulerFreshSeconds'=>120, 'readyMaxAgeSeconds'=>300,
                ], $roles->mailId($instance));
                $result = $processOnly ? $health->readProcess() : $health->read();
                return [$result['ok'] ? 0 : 70, $result];
            }
            $queue=new MariaDbJobQueue($db,$prefix,null,null,['installer-utilization.capture'=>[1],'workforce.sync'=>[1],'outbox.dispatch'=>[1],'bitrix.order-document-links.sync'=>[1],'weekly-fkr-report.generate'=>[1],'erp.equipment-facts.sync'=>[1],'erp.factory-number.reconcile'=>[1],
                MariaDbLegacyChecklistScheduler::JOB_TYPE=>[1],MariaDbOsTicketScheduler::JOB_TYPE=>[1]], $claimRole);
            $operator=new MariaDbOperatorJobs($db,$prefix,static fn(string $authority): bool=>$authority==='deployment-operator');
            $options=$request->options;
            switch($request->mode){
                case 'schedule-once':$result=(new MariaDbWorkforceScheduler($db,$prefix))->tick($options['now-utc']);(new MariaDbInstallerUtilizationScheduler($db,$prefix))->tick($options['now-utc']);return[0,$result];
                case 'list-failed':return [0,$operator->listFailed(['authority'=>'deployment-operator','page'=>$options['page'],'limit'=>$options['limit']])];
                case 'retry':
                    $result=$operator->retry(['authority'=>'deployment-operator','jobId'=>$options['job-id'],'operationId'=>$options['operation-id'],'nowUtc'=>$options['now-utc']]);
                    return [match($result['status']){'created'=>0,'busy'=>75,'forbidden'=>77,default=>65},$result];
                case 'scheduler':
                    $result=(new JobsSchedulerProcess(new MariaDbWorkforceScheduler($db,$prefix),
                        $smtpConfigured?new OutboxDispatchScheduler(new MariaDbOutbox($db,$prefix),$queue):null,
                        new MariaDbOrderDocumentLinksScheduler($db,$prefix),
                        new MariaDbWorkerHeartbeat($db,$prefix),$clock,'scheduler:'.$instance,
                        $smtpConfigured?new MariaDbWeeklyFkrScheduler($db,$prefix):null,new MariaDbEquipmentFactsScheduler($db,$prefix),new MariaDbInstallerUtilizationScheduler($db,$prefix),$config->erpFactoryNumberScopeKey()===null?null:new MariaDbFactoryNumberDailyScheduler($db,$prefix,$config->erpFactoryNumberScopeKey()),
                        $config->legacyChecklistSyncEnabled()?new MariaDbLegacyChecklistScheduler($db,$prefix):null,
                        OtizDisplayScheduler::fromEnvironment(dirname(__DIR__,2).'/bin/yii'),
                        $config->osTicketEnabled()?new MariaDbOsTicketScheduler($db,$prefix):null))->run();
                    return [$result['exitCode'],$result];
                case 'worker':
                    $command=static fn(array $job): array=>[PHP_BINARY,dirname(__DIR__,2).'/bin/fmonitor2-job-handler.php'];
                    $registry=['installer-utilization.capture'=>[1=>$command],'workforce.sync'=>[1=>$command],'outbox.dispatch'=>[1=>$command],'bitrix.order-document-links.sync'=>[1=>$command],'weekly-fkr-report.generate'=>[1=>$command],'erp.equipment-facts.sync'=>[1=>$command],'erp.factory-number.reconcile'=>[1=>$command],
                        MariaDbLegacyChecklistScheduler::JOB_TYPE=>[1=>$command],MariaDbOsTicketScheduler::JOB_TYPE=>[1=>$command]];
                    $result=(new JobWorkerProcess($queue,new MariaDbWorkerHeartbeat($db,$prefix),$registry,$clock,
                        $roles->isMail() ? $roles->mailId($instance) : $roles->workerId($instance),1,1_000_000,55))->run();return [$result['exitCode'],$result];
            }
            throw new \LogicException('Unsupported Jobs operation.');
        }finally{$db->close();}
    }
}
