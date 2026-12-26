<?php
declare(strict_types=1);

namespace FMonitor2\Jobs;

/** @internal Current Moscow hour only: missed source changes are read by the handler. */
trait MariaDbHourlySyncSchedule
{
    private ?array $confirmed = null;

    public function __construct(private readonly \mysqli $db, private readonly string $prefix)
    {
        JobValues::text($prefix, '/^[A-Za-z0-9_]{0,25}$/D');
    }

    public function tick(string $nowUtc): array
    {
        JobValues::date($nowUtc);
        $local = (new \DateTimeImmutable($nowUtc))->setTimezone(new \DateTimeZone('Europe/Moscow'));
        $slot = $local->format('Y-m-d\TH');
        if (($this->confirmed['slot'] ?? null) === $slot) {
            return $this->confirmed;
        }
        $hour = $local->setTime((int)$local->format('H'), 0);
        $due = $hour->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        $key = self::SCHEDULE.'/'.$slot;
        $session = new MariaDbJobsSession($this->db, $this->prefix, static fn(): string => $nowUtc);

        $result = $session->transaction(function () use ($session, $slot, $due, $key, $nowUtc): array {
            $table = $session->table('fm2_scheduler_slots');
            $latest = $session->rows("SELECT * FROM {$table} WHERE schedule_key LIKE ? ORDER BY due_at_utc DESC LIMIT 1 FOR UPDATE", [self::SCHEDULE.'/%'])[0] ?? null;
            $existing = $session->rows("SELECT * FROM {$table} WHERE schedule_key=? FOR UPDATE", [$key])[0] ?? null;
            if ($existing !== null || ($latest !== null && $latest['due_at_utc'] > $due)) {
                return $this->stored($existing ?? $latest);
            }

            $skipped = $latest === null ? 0 : max(0, intdiv(
                (new \DateTimeImmutable($due))->getTimestamp() - (new \DateTimeImmutable($latest['due_at_utc']))->getTimestamp(),
                3600,
            ) - 1);
            $enqueue = (new MariaDbJobEnqueue($session, [self::JOB_TYPE=>[1]]))->command([
                'jobType'=>self::JOB_TYPE,
                'payloadVersion'=>1,
                'payload'=>['scheduleSlot'=>$slot],
                'availableAtUtc'=>$due,
                'idempotencyKey'=>$this->identity($slot),
                'actor'=>['type'=>'system', 'id'=>self::SCHEDULE],
            ]);
            $job = $enqueue();
            if ($job['status'] === 'conflict') {
                throw new \RuntimeException('SCHEDULER_JOB_CONFLICT');
            }

            // The unique queue identity also serializes instances making the first slot.
            $existing = $session->rows("SELECT * FROM {$table} WHERE schedule_key=? FOR UPDATE", [$key])[0] ?? null;
            if ($existing !== null) {
                if ((int)$existing['job_id'] !== $job['jobId']) {
                    throw new \RuntimeException('SCHEDULER_JOB_CONFLICT');
                }
                return $this->stored($existing);
            }

            $session->execute(
                "INSERT INTO {$table}(schedule_key,due_at_utc,enqueued_at_utc,skipped_slots,job_id) VALUES(?,?,?,?,?)",
                [$key, $due, $nowUtc, $skipped, $job['jobId']],
            );

            return ['slot'=>$slot, 'dueAt'=>$due, 'created'=>true, 'jobId'=>$job['jobId'], 'skippedSlots'=>$skipped];
        });

        // Only remember an exact match after commit: a rewind can return a later slot.
        if ($result['slot'] === $slot) {
            $this->confirmed = array_replace($result, ['created'=>false]);
        }
        return $result;
    }

    private function stored(array $row): array
    {
        return [
            'slot'=>substr($row['schedule_key'], strlen(self::SCHEDULE)+1),
            'dueAt'=>$row['due_at_utc'],
            'created'=>false,
            'jobId'=>(int)$row['job_id'],
            'skippedSlots'=>(int)$row['skipped_slots'],
        ];
    }

    private function identity(string $slot): string
    {
        $hex = substr(hash('sha256', self::SCHEDULE."\0".$slot), 0, 32);
        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-4'.substr($hex, 13, 3)
            .'-'.dechex((hexdec($hex[16]) & 3) | 8).substr($hex, 17, 3).'-'.substr($hex, 20);
    }
}
