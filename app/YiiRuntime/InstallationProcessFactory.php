<?php

declare(strict_types=1);

namespace FMonitor2\YiiRuntime;

use FMonitor2\InstallationProcess\MariaDbYiiInspectionPlanning;
use FMonitor2\InstallationProcess\MariaDbAddressRegister;
use FMonitor2\InstallationProcess\MariaDbYiiObjectCard;
use FMonitor2\InstallationProcess\MariaDbYiiObjectCardProjection;
use FMonitor2\InstallationProcess\MariaDbYiiObjectQueue;
use FMonitor2\InstallationProcess\MariaDbYiiObjectQueueProjection;
use FMonitor2\InstallationProcess\MariaDbYiiOperationalDashboard;
use FMonitor2\InstallationProcess\YiiInspectionPlanning;
use FMonitor2\InstallationProcess\YiiObjectCard;
use FMonitor2\InstallationProcess\YiiObjectQueue;
use FMonitor2\InstallationProcess\YiiOperationalDashboard;
use yii\db\Connection;

final class InstallationProcessFactory
{
    public static function addressRegister(Connection $db,string $prefix,string $legacyPrefix):MariaDbAddressRegister
    {
        $projection=new MariaDbYiiObjectQueueProjection($db,$prefix);
        return new MariaDbAddressRegister($db,$prefix,$legacyPrefix,$projection,new \FMonitor2\Otiz\MariaDbPremiumInputRows($db,$prefix));
    }

    public static function dashboard(Connection $db, string $prefix, string $legacyPrefix): YiiOperationalDashboard
    {
        return new YiiOperationalDashboard(new MariaDbYiiOperationalDashboard($db, $prefix, $legacyPrefix));
    }
    public static function calendar(Connection $db, string $prefix, string $legacyPrefix): MariaDbYiiObjectQueue
    {
        return new MariaDbYiiObjectQueue($db, $prefix, $legacyPrefix, new MariaDbYiiObjectQueueProjection($db, $prefix));
    }

    public static function card(Connection $db, string $prefix, string $legacyPrefix): YiiObjectCard
    {
        $projection = new MariaDbYiiObjectCardProjection($db, $prefix, new MariaDbYiiObjectQueueProjection($db, $prefix));
        return new YiiObjectCard(new MariaDbYiiObjectCard($db, $prefix, $legacyPrefix, $projection));
    }
    public static function queue(Connection $db, string $prefix, string $legacyPrefix): YiiObjectQueue
    {
        $projection = new MariaDbYiiObjectQueueProjection($db, $prefix);
        return new YiiObjectQueue(new MariaDbYiiObjectQueue($db, $prefix, $legacyPrefix, $projection));
    }
    public static function planning(Connection $db, string $prefix, ?callable $clock = null): YiiInspectionPlanning
    {
        $clock ??= static fn (): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('Europe/Moscow'));
        return new YiiInspectionPlanning(new MariaDbYiiInspectionPlanning($db, $prefix, (string)getenv('FMONITOR_LEGACY_TABLE_PREFIX')), \Closure::fromCallable($clock));
    }
}
