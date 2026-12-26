<?php
declare(strict_types=1);

// The current objects route uses v2. Exercise the retained register view without adding a route.
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
require $root.'/vendor/yiisoft/yii2/Yii.php';
$app = new yii\web\Application([
    'id' => 'register-test', 'basePath' => $root.'/app/YiiRuntime',
    'runtimePath' => sys_get_temp_dir(),
    'components' => [
        'request' => ['scriptUrl' => '/index.php', 'cookieValidationKey' => 'fixture'],
        'canonicalAccess' => new class implements yii\rbac\CheckAccessInterface {
            public function checkAccess($userId, $permissionName, $params = []): bool { return false; }
        },
    ],
]);
$identity = new class {
    public int $id = 1;
    public string $displayName = 'Тест';
    public string $email = 'test@example.invalid';
    public function getId(): int { return $this->id; }
};
$identity->id = (int)$argv[1];
$row = [
    'object_id' => 7412, 'regnumber' => 'РЕЕСТР-7412', 'state' => 'ready', 'snapshot_id' => 402,
    'address' => 'Москва, улица Строителей, дом 15, корпус 3, подъезд 11, секция 4',
    'fund_cents' => 123456789012, 'paid_cents' => 120000, 'accrued_cents' => 160000,
    'remaining_fund_cents' => 123456669012, 'deadline_penalty_cents' => 0, 'discipline_cents' => 0,
    'penalties_cents' => 0, 'premium_cents' => 0, 'display_progress_bp' => 5000,
    'kss_bp' => 10000, 'shaft_bp' => 10000, 'progress_fact_date' => '2026-09-10',
];
echo $app->view->renderFile($root.'/app/YiiRuntime/Views/otiz.php', [
    'title' => 'Экономика объектов', 'mode' => 'objects', 'identity' => $identity,
    'snapshots' => [], 'hasError' => false, 'csrf' => 'test', 'date' => '2026-09-10',
    'register' => [
        'query' => ['q' => '', 'state' => '', 'sort' => 'regnumber', 'pageSize' => 25],
        'summary' => ['fund' => $row['fund_cents'], 'earned' => 160000, 'paid' => 120000, 'penalties' => 0],
        'rows' => [$row], 'total' => 1, 'page' => 1, 'pages' => 1, 'pageSize' => 25,
    ],
]);
