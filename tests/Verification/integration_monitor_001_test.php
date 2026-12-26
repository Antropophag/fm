<?php
declare(strict_types=1);
use FMonitor2\YiiRuntime\IntegrationMonitor;
require dirname(__DIR__).'/bootstrap.php';

// Discover boundaries independently of the UI registry, including integrations without a scheduler.
function monitorSignals(string $path,string $code):array
{
    $signals=[];
    if (str_ends_with($path,'.php') && preg_match('~\b(?:curl_(?:init|exec|multi_exec)|stream_socket_client|p?fsockopen|sqlsrv_connect|odbc_connect|SoapClient|GuzzleHttp|HttpClient)\b|\bnew\s+\\\\?PDO\s*\(|\b(?:fopen|file_get_contents)\s*\(\s*(?:\$url|[\x22\x27]https?://)~i',$code)) {
        $signals[]=basename($path,'.php');
    }
    preg_match_all('~[\x22\x27]([a-z][a-z0-9._-]*\.(?:sync|reconcile|dispatch|import|export))[\x22\x27]~',$code,$jobs);
    preg_match_all('~\bFMONITOR_([A-Z0-9_]+)_(?:HOST|URL|ENDPOINT|DSN|TOKEN|USERNAME|ENABLED|API_KEY)\b~',$code,$env);
    if (str_starts_with($path,'app/Jobs/')) {
        preg_match_all('~(?:JOB_TYPE\s*=|\[.jobType.\]\s*===?)\s*[\x22\x27]([a-z][a-z0-9._-]+)[\x22\x27]~',$code,$declared);
        $signals=[...$signals,...$declared[1]];
    }
    return array_unique([...$signals,...$jobs[1],...$env[1]]);
}
$owners=[];
foreach(IntegrationMonitor::SOURCES as $key=>[$tab,$title,$boundaries]) {
    assertSameValue(true,$tab!=='' && $title!=='' && $boundaries!==[],'monitor metadata '.$key);
    foreach($boundaries as $signal) {
        assertSameValue(false,isset($owners[$signal]),'ambiguous integration '.$signal);
        $owners[$signal]=$key;
    }
}
// Infrastructure, cutover and the pre-existing local checklist copy (tracked in Jobs), not new remote providers.
$internal=['installer-utilization.capture','weekly-fkr-report.generate','assignment_order.original.storage.reconcile','DEMO_DB','fmonitor2-pilot-demo','DB','TRUSTED_REQUEST','PUBLIC_BASE','DEMO','DEMO_TRUSTED_REQUEST','SOURCE','OTIZ_DISPLAY','LEGACY_CHECKLIST_SYNC','legacy.checklist.sync'];
$missing=static fn($path,$code)=>array_values(array_diff(monitorSignals($path,$code),array_keys($owners),$internal));
assertSameValue(['FutureClient','future.sync','FUTURE'],$missing('FutureClient.php', 'curl_init(); "future.sync"; FMONITOR_FUTURE_HOST;'),'a new provider must fail until monitored');
$root=dirname(__DIR__,2);
$files=['.env.example','deploy/production/compose.yaml','deploy/runtime/compose.yaml'];
foreach(['app','bin'] as $dir) foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir)) as $file) {
    if($file->getExtension()==='php') $files[]=substr($file->getPathname(),strlen($root)+1);
}
$errors=[];
foreach($files as $file) foreach($missing($file,file_get_contents($root.'/'.$file)) as $signal) $errors[]="$file: $signal";
assertSameValue([],$errors,'Добавьте мониторинг новой интеграции в IntegrationMonitor, раздел «Интеграции» и HTTP-проверку');
echo "PASS integration monitoring coverage\n";
