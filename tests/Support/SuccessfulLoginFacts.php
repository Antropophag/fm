<?php
declare(strict_types=1);
namespace FMonitor2\Tests\Support;

/** A browser or multi-actor scenario can authenticate between two read-only checkpoints. */
final class SuccessfulLoginFacts
{
    public static function assertOnly(\PreopeningFixture|\ObjectQueueFixture $fixture, array $before, array $userIds, string $message, array $changedTables = []): void
    {
        $after = $fixture->facts();
        $table = $fixture->p.'fm2_password_events';
        $lastId = max([0, ...array_column($before[$table][1], 'id')]);
        $logins = [];
        foreach ($after[$table][1] as $index => $event) {
            if ($event['id'] <= $lastId) continue;
            assertSameValue('login_succeeded', $event['action'], $message.' login action');
            assertSameValue($event['user_id'], $event['actor_user_id'], $message.' login actor');
            $logins[(int)$event['id']] = (int)$event['user_id'];
            unset($after[$table][1][$index]);
        }
        ksort($logins, SORT_NUMERIC);
        assertSameValue($userIds, array_values($logins), $message.' successful logins');
        $after[$table][1] = array_values($after[$table][1]);
        foreach ($changedTables as $suffix) {
            unset($before[$fixture->p.$suffix], $after[$fixture->p.$suffix]);
        }
        assertSameValue($before, $after, $message);
    }
}
