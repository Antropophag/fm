<?php
declare(strict_types=1);

namespace FMonitor2\YiiRuntime\Commands;

use FMonitor2\Otiz\MariaDbOtizDisplayPreparation;
use FMonitor2\Otiz\OtizDisplayProjection;
use FMonitor2\Otiz\OtizHistoryLease;
use yii\console\Controller;
use yii\console\ExitCode;

final class OtizDisplayController extends Controller
{
    /**
     * Подготовить локальный индекс для отображения допуска ОТиЗ.
     */
    public function actionPrepare(): int
    {
        if (PHP_SAPI !== 'cli' || func_num_args() !== 0) return ExitCode::USAGE;

        $lease = null;
        try {
            if (OtizHistoryLease::requested()) {
                $lease = OtizHistoryLease::acquire(true);
                if (!$lease) return ExitCode::UNAVAILABLE;
            }
            $projection = OtizDisplayProjection::configured($lease?->epoch);
            $prefix = getenv('FMONITOR_PROCESS_TABLE_PREFIX');
            if ($projection === null || !is_string($prefix) || preg_match('/^[A-Za-z0-9_]{0,25}$/D', $prefix) !== 1) {
                return ExitCode::USAGE;
            }

            // Console has no default db; reuse the common factory only for this action.
            $common = require dirname(__DIR__, 3) . '/config/yii/common.php';
            $db = $common['components']['db']();
            $preparation = new MariaDbOtizDisplayPreparation($db, $prefix);
            $start = hrtime(true);
            $count = $preparation->run($projection);
            if (getenv('FMONITOR_OTIZ_DISPLAY_REPORT') === '1') {
                try {
                    $projection->draft()->prepare($db, $prefix);
                } catch (\Throwable) {
                    // A missing draft copy only costs a full read, not the admission index.
                }
            }
        } catch (\Throwable) {
            return ExitCode::UNAVAILABLE;
        } finally {
            $lease?->release();
        }

        // The scheduler discards stdout/stderr. Never forward arbitrary console output.
        if (getenv('FMONITOR_OTIZ_DISPLAY_REPORT') === '1') {
            $ms = intdiv(hrtime(true) - $start, 1_000_000);
            @file_put_contents('php://fd/3', $preparation->processed()." $count $ms\n");
        }
        $this->stdout($count . "\n");
        return ExitCode::OK;
    }
}
