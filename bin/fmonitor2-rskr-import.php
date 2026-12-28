<?php
declare(strict_types=1);

use FMonitor2\InstallationProcess\MariaDbRskrHistoryStore;
use FMonitor2\InstallationProcess\RskrHistoryApplication;
use FMonitor2\Runtime\RuntimeConfiguration;

require dirname(__DIR__).'/app/autoload.php';

// Только доверенный оператор консоли. Область и пользователь не берутся из stdin.
if (PHP_SAPI !== 'cli' || getenv('FMONITOR_RSKR_ENABLED') !== '1' || getenv('FMONITOR_RSKR_IMPORT_ENABLED') !== '1') {
    exit(77);
}
try {
    $actor = filter_var(getenv('FMONITOR_RSKR_OPERATOR_ID'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $contract = trim((string)getenv('FMONITOR_RSKR_CONTRACT'));
    $year = (string)getenv('FMONITOR_RSKR_YEAR');
    if (!$actor || $contract === '' || $year === '') exit(77);
    $config = RuntimeConfiguration::fromEnvironment(getenv());
    $bytes = stream_get_contents(STDIN, 32 * 1024 * 1024 + 1);
    if (!$bytes || strlen($bytes) > 32 * 1024 * 1024) exit(65);
    $input = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
    unset($bytes);
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli($config->value('FMONITOR_DB_HOST'), $config->value('FMONITOR_DB_USER'),
        $config->value('FMONITOR_DB_PASSWORD'), $config->value('FMONITOR_DB_NAME'), (int)$config->value('FMONITOR_DB_PORT'));
    $db->set_charset('utf8mb4');
    $store = new MariaDbRskrHistoryStore($db, $config->value('FMONITOR_PROCESS_TABLE_PREFIX'), $actor, $contract, $year);
    $app = new RskrHistoryApplication($store);
    $result = $app->record($input);
    echo json_encode($result, JSON_THROW_ON_ERROR), "\n";
    exit(in_array($result['status'], ['applied','replayed'], true) ? 0 : 1);
} catch (Throwable) {
    fwrite(STDERR, "RSKR_IMPORT_FAILED\n");
    exit(70);
}
