<?php
declare(strict_types=1);
namespace FMonitor2\Jobs;

/** Native direct connection shared by deployment CLI compositions, not by child processes. */
final class MariaDbJobsConnection
{
    public static function open(JobsRuntimeConfiguration $config): \mysqli
    {
        return self::connect($config, $config->value('FMONITOR_DB_USER'), $config->value('FMONITOR_DB_PASSWORD'));
    }

    public static function inspectionImport(JobsRuntimeConfiguration $config): \mysqli
    {
        $user = $config->value('FMONITOR_INSPECTION_IMPORT_USER');
        if ($user === $config->value('FMONITOR_DB_USER')) {
            throw new \InvalidArgumentException('Distinct import account required.');
        }
        return self::connect($config, $user, $config->secretFileValue('FMONITOR_INSPECTION_IMPORT_PASSWORD_FILE'));
    }

    private static function connect(JobsRuntimeConfiguration $config, string $user, string $password): \mysqli
    {
        mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);$db=mysqli_init();
        try{
            $db->options(MYSQLI_OPT_CONNECT_TIMEOUT,3);$db->options(MYSQLI_OPT_READ_TIMEOUT,5);
            @$db->real_connect($config->value('FMONITOR_DB_HOST'),$user,$password,$config->value('FMONITOR_DB_NAME'),$config->port());
            $db->set_charset('utf8mb4');return $db;
        }catch(\Throwable){try{$db->close();}catch(\Throwable){}throw new \RuntimeException('JOBS_UNAVAILABLE');}
    }
}
