<?php

declare(strict_types=1);

namespace FMonitor2\InspectionEvidence;

use yii\rbac\CheckAccessInterface;

final class ActivityJournalAccess
{
    public static function allows(CheckAccessInterface $access, int $actorId): bool
    {
        return $actorId > 0 && ($access->checkAccess($actorId, 'access.administer') || $access->checkAccess($actorId, 'management.read'));
    }
}
