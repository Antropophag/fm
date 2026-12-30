<?php
declare(strict_types=1);

namespace FMonitor2\Jobs;

use FMonitor2\InspectionEvidence\MariaDbLegacyChecklistSync;

final class LegacyChecklistSyncJobHandler
{
    public static function handle(JobsRuntimeConfiguration $config): array
    {
        if (!$config->legacyChecklistSyncEnabled()) {
            return ['status'=>'completed', 'result'=>['outcome'=>'disabled']];
        }

        $native = $legacy = null;
        try {
            $source = $config->legacyChecklistSource();
            $native = \FMonitor2\InspectionEvidence\MariaDbInspectionAppend::enabled()
                ? MariaDbJobsConnection::inspectionImport($config)
                : MariaDbJobsConnection::open($config);
            $legacy = mysqli_init();
            $legacy->options(MYSQLI_OPT_CONNECT_TIMEOUT, 3);
            $legacy->options(MYSQLI_OPT_READ_TIMEOUT, 15);
            @$legacy->real_connect($source['host'], $source['user'], $source['password'], $source['database'], $source['port']);
            $legacy->set_charset('utf8mb4');
            $prefix = $config->prefix();
            $now = (new MariaDbJobsSession($native, $prefix))->now();
            $mirrorPrefix = $config->optionalValue('FMONITOR_LEGACY_TABLE_PREFIX') ?? '';
            $result = (new MariaDbLegacyChecklistSync($native, $legacy, $prefix, $source['prefix'], $mirrorPrefix))->sync($now);
            if ($result['outcome'] === 'busy') {
                return ['status'=>'retryable', 'failureCode'=>'LEGACY_CHECKLIST_SYNC_BUSY'];
            }

            return ['status'=>'completed', 'result'=>$result];
        } catch (\InvalidArgumentException) {
            return ['status'=>'permanent', 'failureCode'=>'CONFIGURATION_INVALID'];
        } catch (\Throwable) {
            return ['status'=>'retryable', 'failureCode'=>'LEGACY_CHECKLIST_SYNC_FAILED'];
        } finally {
            foreach ([$legacy, $native] as $connection) {
                if ($connection instanceof \mysqli) {
                    try {
                        $connection->close();
                    } catch (\Throwable) {
                    }
                }
            }
        }
    }
}
