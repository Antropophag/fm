<?php
declare(strict_types=1);

namespace FMonitor2\IdentityAccess;

final class YiiLocalAuthorizationFacts implements LocalAuthorizationFacts
{
    /** @var list<string>|null */
    private ?array $permissions = null;

    public function __construct(
        private readonly MariaDbYiiLocalIdentityStore $store,
        private readonly ?int $snapshotActorId = null,
    ) {}

    public function readExactGrant(int $actorUserId, string $requiredPermission): LocalAuthorizationFactsResult
    {
        try {
            if ($actorUserId === $this->snapshotActorId) {
                $this->permissions ??= $this->store->activePermissions($actorUserId);
                $granted = in_array($requiredPermission, $this->permissions, true);
            } else {
                $granted = $this->store->grants($actorUserId, $requiredPermission);
            }
            return $granted ? LocalAuthorizationFactsResult::granted() : LocalAuthorizationFactsResult::denied();
        } catch (\yii\db\Exception) {
            return LocalAuthorizationFactsResult::readFailed();
        } catch (\Throwable) {
            return LocalAuthorizationFactsResult::configurationInvalid();
        }
    }
}
