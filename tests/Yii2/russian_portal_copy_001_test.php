<?php
/** RUSSIAN-PORTAL-COPY-001: render the real public views, without a database. */
declare(strict_types=1);
define('YII_ENABLE_ERROR_HANDLER', false);
require dirname(__DIR__, 2) . '/vendor/autoload.php';
require dirname(__DIR__, 2) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/bootstrap.php';

$root = dirname(__DIR__, 2);
$app = new yii\web\Application([
    'id' => 'russian-copy-test', 'basePath' => $root,
    'components' => [
        // This unit oracle renders copy; the browser suite qualifies external UI assets.
        'assetManager' => ['bundles' => [FMonitor2\YiiRuntime\Assets\PreopeningAssetBundle::class => ['class' => yii\web\AssetBundle::class]]],
        'request' => ['cookieValidationKey' => 'fixture', 'scriptFile' => __FILE__, 'scriptUrl' => '/index.php', 'enableCsrfValidation' => false],
        'canonicalAccess' => new class extends yii\base\Component implements yii\rbac\CheckAccessInterface {
            public function checkAccess($id, $permission, $params = []): bool { return false; }
        },
    ],
]);
$app->request->setUrl('/pilot/objects/4512');
$app->request->setPathInfo('pilot/objects/4512');
$identity = new class {
    public int $id = 73;
    public string $displayName = 'Тестовый инженер';
    public string $email = 'fixture@example.test';
    public function getId(): int { return 73; }
};
$render = static fn(string $name, array $data): string => $app->view->renderFile($root . '/app/YiiRuntime/Views/' . $name . '.php', $data);
$dom = static function (string $html): DOMXPath {
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?>' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return new DOMXPath($document);
};
$fields = [
    'year' => '2026', 'regnumber' => '33330', 'unom' => '12345',
    'sourceArea' => 'Восточный', 'sourceDistrict' => 'Богородское',
    'address' => 'Москва, ул. Игральная, д. 10', 'entrance' => '6',
    'floors' => '9', 'weight' => '400', 'speed' => '44',
    'pittype' => '40', 'pitmaterial' => '41',
    'cabinDoor' => 'Автоматические', 'shaftDoor' => 'Автоматические',
    'frequencyDoor' => true, 'frequencyMain' => false,
    'designPeriodRaw' => 'Сентябрь 2026 г. — 20 января 2027 г.', 'installationDays' => 45,
    'equipmentRequestDate' => '2026-12-01', 'plannedStartDate' => '2027-01-21', 'plannedFinishDate' => '2027-03-06',
    'lift_type' => 'Пассажирский', 'futureInternalField' => 'Тестовое значение',
];
$payload = array_map(static fn(mixed $value): array => ['raw' => $value, 'display' => $value], $fields);
$cardData = [
    'identity' => $identity, 'csrf' => 'fixture', 'id' => 4512,
    'address' => $fields['address'], 'entrance' => '6', 'registrationNumber' => '33330',
    'factoryNumber' => null, 'status' => 'Требуется распоряжение',
    'objectDetailsStatus' => 'available', 'objectDetails' => ['fields' => $payload],
    'plannedStartDate' => null, 'plannedFinishDate' => null, 'eligibleEngineers' => [],
    'opened' => false, 'confirmedOriginal' => null, 'order' => null,
    'currentEngineerAssignment' => null, 'initialTab' => 'readiness',
    'canSelect' => false, 'canAssignEngineer' => false, 'canReadDeadlineCertificate' => false,
    'completion' => ['pto_act' => null, 'declaration' => null],
    'equipmentFacts' => ['readinessDate' => null, 'firstShipmentDate' => null, 'fullShipmentDate' => null, 'status' => 'unavailable'],
    'technicalDocuments' => ['status' => 'empty'], 'events' => [],
];
$html = $render('object-card', $cardData);
$xpath = $dom($html);
assertSameValue(false, str_contains($html, 'Дополнительная характеристика'), 'No anonymous rows');
$labels = [];
foreach ($xpath->query('//*[contains(@class,"fm2-passport-technical")]//dt') as $node) $labels[] = trim($node->textContent);
foreach (['Год замены', 'Регистрационный номер', 'Уникальный номер здания (UNOM)', 'Округ', 'Район', 'Адрес', 'Подъезд', 'Двери кабины', 'Двери шахты'] as $label) {
    assertSameValue(true, in_array($label, $labels, true), 'Russian passport label: ' . $label);
}
assertSameValue(0, preg_match('/[A-Za-z]/', str_replace('UNOM', '', implode(' ', $labels))), 'No internal key becomes a passport label, including future fields');
foreach (['2026', '33330', '12345', '6', '1,0', 'Глухая', 'Железобетон'] as $value) {
    assertSameValue(true, $xpath->query('//dd[normalize-space()="' . $value . '"]')->length > 0, 'Passport value preserved: ' . $value);
}
$passportValue = static function (string $html, string $label) use ($dom): string {
    $nodes = $dom($html)->query('//*[contains(@class,"fm2-passport-technical")]//div[dt[normalize-space()="' . $label . '"]]/dd');
    assertSameValue(1, $nodes->length, 'One meaningful passport field: ' . $label);
    return trim($nodes->item(0)->textContent);
};
foreach ([
    'Частотный преобразователь привода дверей' => 'Да',
    'Частотный преобразователь главного привода' => 'Нет',
    'Период проектирования' => $fields['designPeriodRaw'],
    'Длительность монтажа, дней' => '45',
    'Дата подачи заявки на оборудование' => '01.12.2026',
    'Плановое начало работ' => '21.01.2027',
    'Плановое завершение работ' => '06.03.2027',
    'Этажность' => '9', 'Количество остановок' => 'Не указано',
] as $label => $expected) assertSameValue($expected, $passportValue($html, $label), 'Passport value: ' . $label);
assertSameValue(false, str_contains($html, 'Тестовое значение'), 'Unsupported metadata is not an anonymous public field');
$withStops = $cardData;
$withStops['objectDetails']['fields']['stops'] = ['raw' => 8, 'display' => '8'];
$stopsHtml = $render('object-card', $withStops);
assertSameValue('8', $passportValue($stopsHtml, 'Количество остановок'), 'Explicit stops stay distinct from floors');
assertSameValue('9', $passportValue($stopsHtml, 'Этажность'), 'Floors remain independent');
$withStops['objectDetails']['fields']['stops'] = ['raw' => null, 'display' => null];
assertSameValue('Не указано', $passportValue($render('object-card', $withStops), 'Количество остановок'), 'Null stops never fall back to floors');
foreach (['email', 'password', 'initial'] as $stage) {
    $page = $render('login', ['stage' => $stage, 'email' => 'fixture@shlz.ru', 'error' => '', 'path' => '/pilot/login']);
    assertSameValue(0, preg_match('/\bemail\b/i', $dom($page)->query('//main')->item(0)->textContent), 'Login copy: ' . $stage);
    assertSameValue(true, str_contains($page, 'name="email"'), 'Email form protocol unchanged');
}
foreach ([false, true] as $done) {
    $page = $render('forgot-password', ['email' => '', 'requestId' => 'fixture', 'done' => $done]);
    assertSameValue(0, preg_match('/\bemail\b/i', $dom($page)->query('//main')->item(0)->textContent), 'Password recovery copy');
}
foreach (['public/help/index.html', 'public/help/user-guide.md'] as $path) {
    assertSameValue(0, preg_match('/\bemail\b/i', strip_tags(file_get_contents($root . '/' . $path))), 'Help terminology: ' . $path);
}
echo "PASS: Russian passport, numeric values, unknown fields, login, recovery and help\n";
