<?php

declare(strict_types=1);
namespace FMonitor2\YiiRuntime\Commands;

use FMonitor2\InstallationProcess\{InspectionHistoryAccountSchemaMigration as Accounts,InspectionHistoryControl,
    InspectionHistoryMaintenanceSchemaMigration as Maintenance,InspectionHistoryVersionSchemaMigration as History};
use FMonitor2\Otiz\MariaDbOtizDisplayPreparation;
use yii\console\{Controller,ExitCode};

/** Deployment container only: never expose the administrative mount or DB credentials to the runtime. */
final class InspectionHistoryController extends Controller
{
    public function actionManage(string $action, string $ticket, string $argument = ''): int
    {
        if (PHP_SAPI!=='cli' || !preg_match('/\A[A-Za-z0-9._#:-]{1,100}\z/',$ticket)) return ExitCode::USAGE;
        $db = $reader = null;
        try {
            $required = static function(string $name):string {
                $value=getenv($name);
                if (!is_string($value) || $value==='') throw new \InvalidArgumentException();
                return $value;
            };
            $common = require dirname(__DIR__,3).'/config/yii/common.php';
            $reader = $common['components']['db']();
            $prefix=getenv('FMONITOR_PROCESS_TABLE_PREFIX');
            $legacy=getenv('FMONITOR_LEGACY_TABLE_PREFIX');
            if (!is_string($prefix) || !is_string($legacy) || $reader->username!=='root') return ExitCode::USAGE;
            $names=['runtime'=>$required('FMONITOR_INSPECTION_RUNTIME_USER'),'import'=>$required('FMONITOR_INSPECTION_IMPORT_USER'),
                'owner'=>$required('FMONITOR_INSPECTION_OWNER')];
            $control=new InspectionHistoryControl($required('FMONITOR_INSPECTION_AUTHORITY'),
                $required('FMONITOR_OTIZ_HISTORY_SOURCE'),$required('FMONITOR_INSPECTION_OPERATOR'));
            $db=new \mysqli($required('FMONITOR_DB_HOST'),$reader->username,$reader->password,
                $required('FMONITOR_DB_NAME'),(int)$required('FMONITOR_DB_PORT'));
            $db->set_charset('utf8mb4');
            $maintenance=new Maintenance($db,$prefix,$legacy,$names,$required('FMONITOR_INSPECTION_REPAIR_USER'),$control);
            if ($action==='initialize') {
                $control->initialize();
            } elseif ($action==='expand') {
                if (isset(History::apply($db,$prefix)['reason'])) throw new \RuntimeException();
            } elseif (in_array($action,['install','check-direct','convert'],true)) {
                if ($action!=='install' && (getenv('FMONITOR_INSPECTION_WRITE_MODE')!=='direct' || $argument!=='')) return ExitCode::USAGE;
                $passwords=[];
                foreach (['runtime','import','repair'] as $profile) {
                    $path=$required('FMONITOR_INSPECTION_'.strtoupper($profile).'_PASSWORD_FILE');
                    if (!str_starts_with($path,'/') || !is_file($path) || is_link($path) || filesize($path)>4096) return ExitCode::USAGE;
                    $passwords[$profile]=rtrim((string)file_get_contents($path),"\r\n");
                }
                if ($action!=='install') {
                    if (in_array($reader->password,$passwords,true)) throw new \RuntimeException();
                    $maintenance->direct($action,$ticket,$passwords);
                } elseif (count(array_unique($passwords))!==3 || !Accounts::install($db,$prefix,$legacy,$names,$passwords)
                    || !Accounts::installRepair($db,$required('FMONITOR_INSPECTION_REPAIR_USER'),$passwords['repair'])) throw new \RuntimeException();
            } else {
                $generation=$maintenance->run($action,$ticket,$action==='activate'?$argument:null,
                    verification:$action==='activate'?new MariaDbOtizDisplayPreparation($reader,$prefix):null,
                    permission:$action==='repair'?$argument:null,
                    directRollback:$action==='rollback' && getenv('FMONITOR_INSPECTION_WRITE_MODE')==='direct');
                if ($action==='prepare') $this->stdout($generation."\n");
            }
            return ExitCode::OK;
        } catch (\InvalidArgumentException) {
            return ExitCode::USAGE;
        } catch (\Throwable) {
            $this->stderr("OTIZ_HISTORY_MAINTENANCE_FAILED\n");
            return ExitCode::UNAVAILABLE;
        } finally {
            $reader?->close();
            $db?->close();
        }
    }
}
