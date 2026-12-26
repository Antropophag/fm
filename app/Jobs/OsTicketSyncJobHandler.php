<?php
declare(strict_types=1);

namespace FMonitor2\Jobs;

use FMonitor2\EquipmentReclamation\OsTicketSync;

final class OsTicketSyncJobHandler
{
    public static function handle(JobsRuntimeConfiguration $config): array
    {
        if (!$config->osTicketEnabled()) {
            return ['status'=>'completed', 'result'=>['outcome'=>'disabled']];
        }
        try {
            $username = $config->value('FMONITOR_OSTICKET_USERNAME');
            $password = $config->value('FMONITOR_OSTICKET_PASSWORD');
        } catch (\InvalidArgumentException) {
            return ['status'=>'permanent', 'failureCode'=>'CONFIGURATION_INVALID'];
        }

        $db = null;
        try {
            $db = MariaDbJobsConnection::open($config);
            $result = (new OsTicketSync($db, $config->prefix(), $username, $password))->run();
            return match ($result['status']) {
                'ok' => ['status'=>'completed', 'result'=>['outcome'=>'ok', 'count'=>JobValues::number($result['count'], 0)]],
                'paused' => ['status'=>'completed', 'result'=>['outcome'=>'paused']],
                'busy' => ['status'=>'retryable', 'failureCode'=>'OSTICKET_SYNC_BUSY'],
            };
        } catch (\Throwable $error) {
            if ($error instanceof \DomainException && $error->getMessage() === 'OSTICKET_AUTH_FAILED') {
                return ['status'=>'permanent', 'failureCode'=>'OSTICKET_AUTH_FAILED'];
            }
            return ['status'=>'retryable', 'failureCode'=>'OSTICKET_SYNC_FAILED'];
        } finally {
            $db?->close();
        }
    }
}
