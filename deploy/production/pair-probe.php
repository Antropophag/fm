<?php
declare(strict_types=1);

// Only streamed to disposable CLI containers. No runtime configuration or handlers.
use FMonitor2\IdentityAccess\{AuthorizeLocalActor, LocalAuthorizationFacts, LocalAuthorizationFactsResult, YiiLocalIdentity};
use FMonitor2\YiiRuntime\{ReliableSession, SearchSuggestions, TableXlsx};
use FMonitor2\InstallationProcess\JobsSchemaMigration;
use FMonitor2\Jobs\MariaDbJobQueue;
use FMonitor2\Otiz\OtizCalculationReportFilter;

require 'app/autoload.php';
$phase = $argv[1] ?? '';
if (!in_array($phase, ['seed', 'switch', 'return'], true)) exit(2);
$db = new mysqli('127.0.0.1', 'probe', 'synthetic', 'probe', 3306);
if ($phase === 'seed') {
    JobsSchemaMigration::apply($db, 'probe_');
    $db->query('CREATE TABLE exchange_v2 (phase VARCHAR(10) PRIMARY KEY, cookie BLOB, session_bytes BLOB, document MEDIUMBLOB, request_json BLOB)');
}

// Move actual session and workbook bytes between disconnected CLI filesystems.
// Only the identity facts are synthetic. No real login, mail or directory calls.
$previous = ['seed' => null, 'switch' => 'seed', 'return' => 'switch'][$phase];
$identity = new YiiLocalIdentity(17, 'Probe', 'probe@example.invalid', 'synthetic-key');
$security = new yii\base\Security();
$session = new ReliableSession(['savePath' => '/tmp', 'name' => 'FMProbe']);
$session->setUseCookies(false);
if ($previous !== null) {
    $row = $db->query("SELECT * FROM exchange_v2 WHERE phase='$previous'")->fetch_assoc();
    if ($security->validateData($row['cookie'].'x', 'probe-cookie') !== false) exit(20);
    $id = $security->validateData($row['cookie'], 'probe-cookie');
    if (!is_string($id) || !preg_match('/^[a-zA-Z0-9,-]{16,128}$/D', $id)) exit(10);
    if (file_put_contents('/tmp/sess_'.$id, $row['session_bytes']) !== strlen($row['session_bytes'])) exit(11);
    $session->setId($id);
    $session->open();
    if ($session->getId() !== $id || $session->get('phase') !== $previous || $session->get('uid') !== $identity->getId()
        || !$identity->validateAuthKey($session->get('auth')) || $identity->validateAuthKey('wrong')) exit(12);
    $document = $row['document'];
    if ($document !== TableXlsx::bytes('Probe', ['Phase'], [[$previous]])) exit(13);
    if (file_put_contents('/tmp/report.xlsx', $document) !== strlen($document)) exit(14);
    exec('unzip -tqq /tmp/report.xlsx', $ignored, $status);
    if ($status !== 0) exit(15);
    $request = json_decode($row['request_json'], true, 16, JSON_THROW_ON_ERROR);
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $http = new yii\web\Request(['enableCookieValidation' => false]);
    $http->headers->set($request['header'], $request['value']);
    $http->setQueryParams($request['query']);
    Yii::$app = (object) ['request' => $http, 'response' => new yii\web\Response(['charset' => 'UTF-8'])];
    if (!SearchSuggestions::requested() || $http->get('page') !== '1') exit(16);
    $response = SearchSuggestions::response(SearchSuggestions::objects([['registrationNumber' => $http->get('q')]]));
    if ($response->format !== 'json' || $response->data !== ['suggestions' => [['value' => 'FM17', 'label' => 'FM17']]]
        || $response->headers->get('Cache-Control') !== 'private, no-store') exit(17);
    Yii::$app = null;
} else {
    $session->open();
    $session->set('uid', $identity->getId());
    $session->set('auth', $identity->getAuthKey());
}
$facts = new class implements LocalAuthorizationFacts {
    public function readExactGrant(int $actorUserId, string $requiredPermission): LocalAuthorizationFactsResult
    {
        return $actorUserId === 17 && $requiredPermission === 'objects.read'
            ? LocalAuthorizationFactsResult::granted() : LocalAuthorizationFactsResult::denied();
    }
};
$access = new AuthorizeLocalActor($facts, static fn(): string => 'probe');
if ($access->authorizeLocalActor($session->get('uid'), 'objects.read')->status !== 'AUTHORIZED'
    || $access->authorizeLocalActor($session->get('uid'), 'access.administer')->status !== 'ACCESS_DENIED'
    || $access->authorizeLocalActor(null, 'objects.read')->status !== 'AUTHENTICATION_REQUIRED') exit(18);
$session->set('phase', $phase);
$id = $session->getId();
$session->close();
if ($phase !== 'return') {
    $cookie = $security->hashData($id, 'probe-cookie');
    $bytes = file_get_contents('/tmp/sess_'.$id);
    $document = TableXlsx::bytes('Probe', ['Phase'], [[$phase]]);
    $js = file_get_contents('app/YiiRuntime/Assets/search-suggestions.js');
    foreach (['"X-FMonitor-Search": "1"', 'data.set("page", "1")', 'payload.suggestions'] as $literal) {
        if (!str_contains($js, $literal)) exit(19);
    }
    $wire = json_encode(['header' => 'X-FMonitor-Search', 'value' => '1', 'query' => ['q' => 'FM17', 'page' => '1']], JSON_THROW_ON_ERROR);
    $stmt = $db->prepare('INSERT INTO exchange_v2 VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('sssss', $phase, $cookie, $bytes, $document, $wire);
    $stmt->execute();
}
$now = '2026-09-09T10:00:00.000000Z';
$queue = new MariaDbJobQueue($db, 'probe_', static fn(): string => $now, registry: ['probe.report' => [1]]);
$claim = ['workerId' => 'probe', 'batch' => 2];
if ($phase !== 'seed') {
    $jobs = $queue->claim($claim);
    if (count($jobs) !== 1 || $jobs[0]['jobType'] !== 'probe.report' || $jobs[0]['attempt'] !== 1) exit(3);
    $job = $jobs[0];
    $calculation = $job['payload']['calculation'];
    $report = OtizCalculationReportFilter::apply($calculation, ['onlyReserved' => '1']);
    foreach (['completed', 'Работы завершены', 'Завершён', 'Завершен', 'active'] as $label) {
        $calculation['objects'][0]['objectStatus'] = $label;
        $filtered = OtizCalculationReportFilter::apply($calculation, ['excludeCompleted' => '1']);
        if ($filtered['excludedRecipients'] !== ($label === 'active' ? 0 : 2)) exit(21);
    }
    $expected = $phase === 'switch' ? 100 : 200;
    if ($report['totalCents'] !== $expected || $report['excludedRecipients'] !== 1) exit(4);
    $queue->complete(['jobId' => $job['jobId'], 'leaseToken' => $job['leaseToken'], 'result' => ['total' => $expected]]);
    if ($queue->claim($claim) !== []) exit(5);
}
if ($phase !== 'return') {
    $calculation = [
        'objects' => [['objectId' => 1]],
        'recipients' => [
            ['objectId' => 1, 'employeeId' => 'one', 'amountCents' => $phase === 'seed' ? 100 : 200, 'reservedCents' => 10],
            ['objectId' => 1, 'employeeId' => 'two', 'amountCents' => 50, 'reservedCents' => 0],
        ],
    ];
    $queue->enqueue([
        'jobType' => 'probe.report', 'payloadVersion' => 1, 'payload' => ['calculation' => $calculation],
        'availableAtUtc' => $now, 'idempotencyKey' => $phase === 'seed'
            ? '11111111-1111-4111-8111-111111111111' : '22222222-2222-4222-8222-222222222222',
        'actor' => ['type' => 'system', 'id' => 'probe'],
    ]);
} elseif ((int) $db->query("SELECT COUNT(*) FROM probe_fm2_jobs WHERE status='completed' AND attempt=1")->fetch_row()[0] !== 2) {
    exit(6);
}
echo "probe:$phase\n";
