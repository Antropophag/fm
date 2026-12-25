<?php
declare(strict_types=1);

namespace FMonitor2\YiiRuntime\Commands;

use FMonitor2\Otiz\MariaDbOtizDisplayPreparation;
use FMonitor2\Otiz\OtizDisplayProjection;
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

        try {
            $projection = OtizDisplayProjection::configured();
            $prefix = getenv('FMONITOR_PROCESS_TABLE_PREFIX');
            if ($projection === null || !is_string($prefix) || preg_match('/^[A-Za-z0-9_]{0,25}$/D', $prefix) !== 1) {
                return ExitCode::USAGE;
            }

            // Console has no default db; reuse the common factory only for this action.
            $common = require dirname(__DIR__, 3) . '/config/yii/common.php';
            $db = $common['components']['db']();
            $count = (new MariaDbOtizDisplayPreparation($db, $prefix))->run($projection);
        } catch (\Throwable) {
            return ExitCode::UNAVAILABLE;
        }

        $this->stdout($count . "\n");
        return ExitCode::OK;
    }
}
