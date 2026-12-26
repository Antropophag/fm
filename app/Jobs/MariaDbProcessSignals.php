<?php
declare(strict_types=1);

namespace FMonitor2\Jobs;

use yii\db\Connection;
use yii\db\Query;

final class MariaDbProcessSignals
{
    public function read(Connection $db, string $prefix, string $instance): array
    {
        if ($instance === '' || !preg_match('/^[A-Za-z0-9_]*$/D', $prefix)) return ['available'=>false];
        $ids = ['worker'=>'worker:'.$instance, 'scheduler'=>'scheduler:'.$instance];
        $signals = (new Query())->select(['observed_at_utc', 'worker_id'])
            ->from($prefix.'fm2_worker_heartbeats')->where(['worker_id'=>array_values($ids)])
            ->indexBy('worker_id')->column($db);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $result = ['available'=>true];
        // Same freshness window as JobsRuntimeCommand process-health.
        foreach ($ids as $key=>$id) {
            $at = $signals[$id] ?? null;
            $instant = $at ? new \DateTimeImmutable($at) : null;
            $result[$key] = [
                'at'=>$at,
                'fresh'=>$instant && $instant <= $now && $instant >= $now->modify('-120 seconds'),
            ];
        }
        return $result;
    }
}
