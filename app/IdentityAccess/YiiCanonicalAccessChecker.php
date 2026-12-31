<?php
declare(strict_types=1);

namespace FMonitor2\IdentityAccess;

use yii\rbac\CheckAccessInterface;

final class YiiCanonicalAccessChecker extends \yii\base\Component implements CheckAccessInterface
{
    public MariaDbYiiLocalIdentityStore|string $store = 'localIdentity';
    private ?YiiLocalAuthorizationFacts $navigationFacts = null;

    /** Only the returned checker shares a grant read, for one menu render. */
    public function forNavigation(int $actorId): self
    {
        $checker = new self(['store' => $this->store]);
        $checker->navigationFacts = new YiiLocalAuthorizationFacts($this->identityStore(), $actorId);
        return $checker;
    }

    public function checkAccess($userId, $permissionName, $params = []): bool
    {
        if ($params !== [] || $permissionName === '') {
            throw new \yii\base\InvalidArgumentException('Unknown permission.');
        }
        $facts = $this->navigationFacts ?? new YiiLocalAuthorizationFacts($this->identityStore());
        $authorization = (new AuthorizeLocalActor($facts, static fn(): string => bin2hex(random_bytes(6))))
            ->authorizeLocalActor((int)$userId, $permissionName);
        return match ($authorization->status) {
            'AUTHORIZED' => true,
            'ACCESS_DENIED', 'AUTHENTICATION_REQUIRED' => false,
            default => throw new \RuntimeException('Authorization unavailable.'),
        };
    }

    private function identityStore(): MariaDbYiiLocalIdentityStore
    {
        return $this->store instanceof MariaDbYiiLocalIdentityStore ? $this->store : \Yii::$app->get($this->store);
    }
}
