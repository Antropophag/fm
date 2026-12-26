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
        $roles = JobsWorkerRoles::fromEnvironment();
        $ids = ['worker'=>$roles->workerId($instance), 'scheduler'=>'scheduler:'.$instance];
        if ($roles->split) $ids['mail'] = $roles->mailId($instance);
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
        // The integration status page has a single worker indicator. Report the limiting heartbeat.
        if ($roles->split) {
            $mail = $result['mail'];
            if (!$mail['fresh'] || ($result['worker']['fresh'] && $mail['at'] < $result['worker']['at'])) {
                $result['worker'] = $mail;
            }
            unset($result['mail']);
        }
        return $result;
    }
}
