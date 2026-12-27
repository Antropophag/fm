<?php
declare(strict_types=1);
namespace FMonitor2\Jobs;
use FMonitor2\IdentityAccess\MariaDbWeeklyFkrRecipientDirectory;
use FMonitor2\InstallationProcess\MariaDbWeeklyFkrReportSource;
use FMonitor2\YiiRuntime\WorkforceSyncConsole;
use FMonitor2\YiiRuntime\Commands\BitrixOrderDocumentLinksSyncController;

final class JobHandlerRuntime
{
    public static function handle(array $job, ?JobsRuntimeConfiguration $config, ?callable $documentSync=null,?callable $emailSender=null): array
    {
        if($job['jobType']==='erp.factory-number.reconcile'){
            try{$result=\FMonitor2\YiiRuntime\Commands\FactoryNumberDailyController::runJob($job,$config);}
            catch(\Throwable){return['status'=>'retryable','failureCode'=>'ERP_FACTORY_NUMBER_RECONCILIATION_FAILED'];}
            if(in_array($result['status']??null,['published','replayed','unchanged'],true))return['status'=>'completed','result'=>['outcome'=>$result['status'],'revision'=>(int)($result['revision']??0),'assigned'=>(int)($result['assigned']??0),'notified'=>(int)($result['notified']??0)]];
            if(($result['status']??null)==='invalid')return['status'=>'permanent','failureCode'=>'CONFIGURATION_INVALID'];
            return['status'=>'retryable','failureCode'=>'ERP_FACTORY_NUMBER_RECONCILIATION_FAILED'];
        }
        if ($job['jobType'] === MariaDbOsTicketScheduler::JOB_TYPE) return OsTicketSyncJobHandler::handle($config);
        if ($job['jobType'] === MariaDbLegacyChecklistScheduler::JOB_TYPE) return LegacyChecklistSyncJobHandler::handle($config);
        if($job['jobType']==='installer-utilization.capture')return InstallerUtilizationCaptureJobHandler::handle($job,$config,$documentSync);
        if ($job['jobType'] === 'erp.equipment-facts.sync') {
            try { $result=$documentSync===null?\FMonitor2\YiiRuntime\Commands\ErpEquipmentFactsSyncController::runJob($config):$documentSync(); }
            catch (\Throwable) { return ['status'=>'retryable','failureCode'=>'ERP_EQUIPMENT_FACTS_SYNC_FAILED']; }
            if (($result['status']??null)==='completed' && is_string($result['runId']??null) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',$result['runId'])===1 && is_int($result['matched']??null) && $result['matched']>=0) return ['status'=>'completed','result'=>['runId'=>$result['runId'],'matched'=>$result['matched']]];
            if (($result['status']??null)==='failed' && is_string($result['runId']??null) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',$result['runId'])===1 && in_array($result['reason']??null,['SOURCE_UNAVAILABLE','SOURCE_INVALID'],true)) return ['status'=>'retryable','failureCode'=>'ERP_EQUIPMENT_FACTS_SYNC_FAILED','result'=>['runId'=>$result['runId'],'reason'=>$result['reason']]];
            return ['status'=>'retryable','failureCode'=>'ERP_EQUIPMENT_FACTS_SYNC_FAILED'];
        }
        if ($job['jobType'] === 'outbox.dispatch') return self::deliverOutbox($job, $config,$emailSender);
        if ($job['jobType'] === 'weekly-fkr-report.generate') return self::generateWeekly($job, $config);
        if ($job['jobType'] === 'bitrix.order-document-links.sync') {
            try { $result=$documentSync===null?BitrixOrderDocumentLinksSyncController::runJob($config):$documentSync(); }
            catch (\Throwable) { return ['status'=>'retryable','failureCode'=>'BITRIX_ORDER_DOCUMENT_LINKS_SYNC_FAILED']; }
            if (($result['status'] ?? null) === 'published') {
                $summary = ['published'=>(int)($result['count'] ?? 0)];
                foreach (['received','inserted','updated','deleted','unchanged','fetchMs','publishMs'] as $key) {
                    if (isset($result['metrics'][$key])) $summary[$key] = (int)$result['metrics'][$key];
                }
                return ['status'=>'completed','result'=>$summary];
            }
            return ['status'=>'retryable','failureCode'=>'BITRIX_ORDER_DOCUMENT_LINKS_SYNC_FAILED'];
        }
        $result=WorkforceSyncConsole::runJob($job,$config);
        if ($result['status']==='completed') return ['status'=>'completed','result'=>['delivered'=>(int)$result['delivered']]];
        $code=(string)($result['failureCode']??'WORKFORCE_SYNC_FAILED');
        return ['status'=>'retryable','failureCode'=>preg_match('/^[A-Z][A-Z0-9_]{0,63}$/D',$code)===1?$code:'WORKFORCE_SYNC_FAILED'];
    }

    public static function mapEmailTransportOutcome(array $result): array
    {
        return match($result['status']??null){
            'delivered'=>['status'=>'delivered','providerReference'=>$result['providerReference']??null],
            'permanent'=>['status'=>'permanent','failureCode'=>$result['failureCode']??'TRANSPORT_REJECTED'],
            'transient'=>['status'=>'retryable','failureCode'=>$result['failureCode']??'TRANSPORT_UNAVAILABLE'],
            'unknown'=>['status'=>'permanent','failureCode'=>'UNKNOWN_DELIVERY'],
            default=>['status'=>'ambiguous_retryable','failureCode'=>'TRANSPORT_RESULT_INVALID'],
        };
    }

    private static function generateWeekly(array $job,JobsRuntimeConfiguration $config): array
    {
        $db=MariaDbJobsConnection::open($config);
        try {
            $prefix=$config->prefix();
            $directory=new MariaDbWeeklyFkrRecipientDirectory($db,$prefix);
            $source=new MariaDbWeeklyFkrReportSource($db,$prefix,$config->value('FMONITOR_LEGACY_TABLE_PREFIX'));
            $builder=new WeeklyFkrReportBuilder($directory,$source,new MariaDbWeeklyFkrOpeningEligibility($db,$prefix));
            $renderer=new WeeklyFkrReportRenderer();$outbox=new MariaDbOutbox($db,$prefix);$created=0;
            foreach ($directory->eligibleIdentities() as $identity) {
                $report=$builder->build($identity,$job['payload']['generatedAtUtc'],$config->value('FMONITOR_PUBLIC_BASE_URL'));
                $message=$renderer->render($report);$db->begin_transaction();
                try {
                    $result=$outbox->append([
                        'eventId'=>'weekly-fkr-report/v1/'.$job['payload']['reportWeek'].'/'.$identity,
                        'channel'=>'email','template'=>'weekly-fkr-report','version'=>1,
                        'data'=>['recipientIdentity'=>$identity]+$message,
                    ]);
                    $db->commit();if($result['status']==='created')$created++;
                } catch (\Throwable $error) { $db->rollback();throw $error; }
            }
            return ['status'=>'completed','result'=>['intentsCreated'=>$created]];
        } catch (\Throwable) { return ['status'=>'retryable','failureCode'=>'WEEKLY_FKR_REPORT_FAILED']; }
        finally { $db->close(); }
    }

    private static function deliverOutbox(array $job,JobsRuntimeConfiguration $config,?callable $emailSender): array
    {
        try { $smtp=SmtpConfiguration::fromEnvironment(getenv()); }
        catch (\RuntimeException) { return ['status'=>'permanent','failureCode'=>'OUTBOX_TRANSPORT_UNCONFIGURED']; }
        $db=MariaDbJobsConnection::open($config);
        try {
            $directory=new MariaDbWeeklyFkrRecipientDirectory($db,$config->prefix());
            $transport=new SmtpTransport($smtp,$directory->recipient(...),$emailSender);
            $handler=new OutboxDeliveryHandler(new MariaDbOutbox($db,$config->prefix()),static function(array $intent) use ($transport,$config): array {
                if($intent['channel']==='email'&&$intent['template']==='password-recovery'&&$intent['version']===1&&isset($intent['data']['requestId'])){
                    $connection=new \yii\db\Connection(['dsn'=>'mysql:host='.$config->value('FMONITOR_DB_HOST').';port='.$config->port().';dbname='.$config->value('FMONITOR_DB_NAME'),'username'=>$config->value('FMONITOR_DB_USER'),'password'=>$config->value('FMONITOR_DB_PASSWORD'),'charset'=>'utf8mb4']);
                    $owner=new \FMonitor2\IdentityAccess\YiiUserAccess(['db'=>$connection,'tablePrefix'=>$config->prefix()]);
                    return self::mapEmailTransportOutcome($owner->deliverPasswordReset((string)$intent['data']['requestId'],$transport->sendTo(...)));
                }
                if($intent['channel']==='email'&&$intent['template']==='factory-reconciliation-problems'&&$intent['version']===1){
                    $data=$intent['data'];$email=$data['recipientEmail']??null;
                    if(!is_string($email)||filter_var($email,FILTER_VALIDATE_EMAIL)===false)return['status'=>'permanent','failureCode'=>'RECIPIENT_INVALID'];
                    return self::mapEmailTransportOutcome($transport->sendTo(['to'=>$email,'subject'=>$data['subject']??'','html'=>$data['html']??'','text'=>$data['text']??'']));
                }
                if ($intent['channel']!=='email'||$intent['template']!=='weekly-fkr-report') return ['status'=>'permanent','failureCode'=>'TRANSPORT_REJECTED'];
                return self::mapEmailTransportOutcome($transport->send($intent['data']));
            },(new MariaDbJobsSession($db,$config->prefix()))->now(...));
            $result=$handler->handle($job);
            if ($result['status']==='delivered') {
                $delivery = ['outcome'=>'delivered','providerReference'=>$result['providerReference']??null];
                // A replay can complete without invoking SMTP.
                if ($transport->smtpHandoffMs() !== null) $delivery['smtpHandoffMs'] = $transport->smtpHandoffMs();
                return ['status'=>'completed','result'=>$delivery];
            }
            return ['status'=>$result['status']==='permanent'?'permanent':'retryable','failureCode'=>$result['failureCode']??'TRANSPORT_UNAVAILABLE'];
        } catch (\Throwable) { return ['status'=>'retryable','failureCode'=>'TRANSPORT_UNAVAILABLE']; }
        finally { $db->close(); }
    }
}
