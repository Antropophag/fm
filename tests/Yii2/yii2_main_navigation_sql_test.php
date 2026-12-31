<?php
declare(strict_types=1);

use FMonitor2\IdentityAccess\MariaDbYiiLocalIdentityStore;
use FMonitor2\IdentityAccess\YiiCanonicalAccessChecker;
use FMonitor2\YiiRuntime\MainNavigation;
use yii\rbac\CheckAccessInterface;

define('YII_ENABLE_ERROR_HANDLER', false);
require dirname(__DIR__) . '/bootstrap.php';
require __DIR__ . '/ObjectQueueFixture.php';

$root = dirname(__DIR__, 2);
$fixture = new ObjectQueueFixture($root);
try {
    $db = $fixture->connection();
    $p = $fixture->p;
    $app = new yii\web\Application([
        'id' => 'navigation-sql', 'basePath' => $root,
        'components' => [
            'request' => ['scriptUrl' => '/index.php', 'scriptFile' => __FILE__],
            'localIdentity' => [
                'class' => MariaDbYiiLocalIdentityStore::class, 'db' => $db,
                'tablePrefix' => $p, 'identityKey' => str_repeat('fixture-', 4),
            ],
            'canonicalAccess' => ['class' => YiiCanonicalAccessChecker::class],
        ],
    ]);
    $access = $app->canonicalAccess;
    // The interface-only path checks every link against the original single-grant SQL.
    $direct = new class($access) implements CheckAccessInterface {
        public function __construct(private CheckAccessInterface $access) {}
        public function checkAccess($userId, $permissionName, $params = []): bool
        {
            return $this->access->checkAccess($userId, $permissionName, $params);
        }
    };
    $selects = static fn(): int => (int)$db->createCommand("SHOW SESSION STATUS LIKE 'Com_select'")->queryOne()['Value'];
    $compare = static function (int $id, string $scenario) use ($app, $access, $direct, $selects): void {
        $identity = (object)['id' => $id];
        $app->set('canonicalAccess', $direct);
        $before = $selects();
        $expected = MainNavigation::render($identity, 'objects');
        $individual = $selects() - $before;
        $app->set('canonicalAccess', $access);
        $before = $selects();
        $actual = MainNavigation::render($identity, 'objects');
        $batch = $selects() - $before;
        assertSameValue($expected, $actual, "$scenario: identical links, order and current section");
        assertSameValue(true, $individual > 1, "$scenario: independent grant checks exercised");
        assertSameValue(1, $batch, "$scenario: one SELECT per menu, not $individual individual checks");
        echo "$scenario: $individual -> $batch SELECTs\n";
    };

    $sql = $fixture->db;
    $sql->query("INSERT INTO {$p}fm2_pilot_role_permissions(role_id,permission) VALUES
        (9201,'erp.factory_number.reconcile'),(9201,'construction_control.read'),(9201,'otiz.manage'),
        (9210,'management.read'),(9210,'erp.factory_number.reconcile'),(9210,'OBJECTS.READ'),(9212,'objects.read')");
    $compare(9101, 'administrator');
    $compare(9401, 'manager, wrong-case objects grant');
    $compare(9403, 'combined roles, inactive OTIZ role');

    $scoped = $access->forNavigation(9101);
    assertSameValue(true, $scoped->checkAccess(9101, 'access.administer'), 'snapshot actor is an administrator');
    assertSameValue(false, $scoped->checkAccess(9401, 'access.administer'), 'no grant reuse for another actor');
    try {
        $scoped->checkAccess(9101, 'unknown.permission');
        throw new TestFailure('unknown permission must not return an authorization decision');
    } catch (RuntimeException $error) {
        assertSameValue('Authorization unavailable.', $error->getMessage(), 'closed canonical vocabulary');
    }

    $sql->query("DELETE FROM {$p}fm2_pilot_role_permissions WHERE role_id=9201 AND permission='access.administer'");
    assertSameValue(false, $access->checkAccess(9101, 'access.administer'), 'direct authorization sees revocation immediately');
    $compare(9101, 'admin revoked');
    $fixture->http->auth->setRoleStatus(0);
    $compare(9101, 'disabled role');
    $fixture->http->auth->setRoleStatus(1);
    $fixture->http->auth->setUserState(1, 'blocked');
    $compare(9101, 'blocked actor');
    $fixture->http->auth->setUserState(0, 'active');
    $compare(9101, 'disabled actor');
    $compare(99999, 'absent actor');

    $sql->query("RENAME TABLE {$p}fm2_pilot_role_permissions TO {$p}missing_permissions");
    try {
        MainNavigation::render((object)['id' => 9403]);
        throw new TestFailure('failed grant read must not render a menu');
    } catch (RuntimeException $error) {
        assertSameValue('Authorization unavailable.', $error->getMessage(), 'read failure remains unavailable');
    }
    echo "PASS Yii main navigation SQL\n";
} finally {
    Yii::$app = null;
    $db?->close();
    $fixture->close();
}
