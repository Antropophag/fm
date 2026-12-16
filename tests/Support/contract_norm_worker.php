<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
$db=new mysqli(getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1',getenv('FMONITOR_TEST_DB_ADMIN_USER')?:'root',getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local',$argv[1],(int)(getenv('FMONITOR_TEST_DB_PORT')?:23306));$db->set_charset('utf8mb4');
$command=json_decode($argv[3],true,flags:JSON_THROW_ON_ERROR);echo 'READY '.$db->thread_id."\n";flush();
$r=(new FMonitor2\InstallationProcess\ContractNormApplication($db,$argv[2],static fn()=>'2026-12-16T08:00:00Z'))->record($command);echo 'RESULT '.json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";$db->close();
