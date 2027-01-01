<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;

use yii\db\Connection;

/** Bounded display copies. Never used for search, export or mutation. */
final readonly class MariaDbOtizDraftDisplay
{
    private const LIMIT = 2097152;
    private const DRAFTS = 5;

    public function __construct(private string $dir, private string $key) {}

    private function path(int $id): string
    {
        return $this->dir . '/otiz-draft-v2-' . hash_hmac('sha256', "file\0$id", $this->key) . '.idx';
    }

    private function load(int $id): ?array
    {
        $path = $this->path($id);
        clearstatcache(true, $path);
        $s = @lstat($path);
        if (!$s || $s['mode'] !== 0100600 || $s['uid'] !== posix_geteuid() || $s['nlink'] !== 1
            || $s['size'] > self::LIMIT) return null;
        $bytes = @file_get_contents($path, false, null, 0, self::LIMIT + 1);
        if (!$bytes || strlen($bytes) > self::LIMIT) return null;
        $json = substr($bytes, 32);
        if (!hash_equals(hash_hmac('sha256', $json, $this->key, true), substr($bytes, 0, 32))) return null;
        $copy = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        return $copy['id'] === $id ? $copy : null;
    }

    /** Scheduler only. Keep at most five private copies and one staging file. */
    public function prepare(Connection $db, string $prefix): void
    {
        $lock = @fopen($this->dir, 'rb');
        if (!$lock) return;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) return;
            // Reuse the fixed staging path under the same lock across upgrades.
            $tmp = $this->dir . '/otiz-draft-v1.idx.building';
            if (!$this->removePrivate($tmp) || !$this->removePrivate($this->dir . '/otiz-draft-v1.idx')) return;
            $table = "`{$prefix}fm2_otiz_calculation_revisions`";
            $ids = $db->createCommand("SELECT id FROM $table WHERE status='draft' ORDER BY id DESC LIMIT " . self::DRAFTS)->queryColumn();
            $keep = [];
            foreach ($ids as $id) $keep[$this->path((int)$id)] = (int)$id;
            foreach (new \DirectoryIterator($this->dir) as $file) {
                if (preg_match('/\Aotiz-draft-v2-[a-f0-9]{64}\.idx\z/', $file->getFilename())
                    && !isset($keep[$file->getPathname()]) && !$this->removePrivate($file->getPathname())) return;
            }
            foreach ($keep as $path => $id) {
                try {
                    $this->prepareOne($db, $table, $id, $path, $tmp);
                } catch (\JsonException) {
                    $this->removePrivate($path);
                }
            }
        } finally {
            fclose($lock);
        }
    }

    private function removePrivate(string $path): bool
    {
        clearstatcache(true, $path);
        $s = @lstat($path);
        return !$s || (($s['mode'] & 0170000) === 0100000 && $s['uid'] === posix_geteuid()
            && $s['nlink'] === 1 && @unlink($path));
    }

    private function prepareOne(Connection $db, string $table, int $id, string $path, string $tmp): void
    {
        // Only sign a digest of input bytes validated in the very same row snapshot.
        $row = $db->createCommand("SELECT SHA2(projection_json,256) digest, SHA2(input_json,256) input_digest
            FROM $table WHERE id=:id AND status='draft' AND OCTET_LENGTH(projection_json) BETWEEN 1048576 AND 16777216
            AND JSON_VALID(input_json)", [':id'=>$id])->queryOne();
        if (!$row || !$row['input_digest']) {
            $this->removePrivate($path);
            return;
        }
        $old = $this->load($id);
        if ($old && $old['hash'] === $row['digest'] && $old['input'] === $row['input_digest']) return;
        unset($old);
        $raw = $db->createCommand("SELECT projection_json FROM $table WHERE id=:id AND status='draft'
            AND OCTET_LENGTH(projection_json)<=16777216", [':id'=>$id])->queryScalar();
        if (!is_string($raw) || hash('sha256', $raw) !== $row['digest']) return;
        if (!self::fitsBudget($raw)) {
            $this->removePrivate($path);
            return;
        }
        $data = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        unset($raw);
        if (!is_array($data['objects'] ?? null)) throw new \JsonException('Invalid draft objects');
        foreach ($data['objects'] as &$object) {
            if (!is_array($object)) throw new \JsonException('Invalid draft object');
            unset($object['sourceEvidence'], $object['entitlements']);
        }
        unset($object);
        $json = json_encode(['id'=>$id, 'hash'=>$row['digest'], 'input'=>$row['input_digest'], 'data'=>$data],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if (strlen($json) + 32 > self::LIMIT) {
            $this->removePrivate($path);
            return;
        }
        $bytes = hash_hmac('sha256', $json, $this->key, true) . $json;
        $file = fopen($tmp, 'xb');
        if (!$file) return;
        try {
            if (chmod($tmp, 0600) && fwrite($file, $bytes) === strlen($bytes) && fflush($file)) {
                rename($tmp, $path);
            }
        } finally {
            fclose($file);
            if (file_exists($tmp)) unlink($tmp);
        }
    }

    /** A byte limit alone does not bound PHP array overhead for dense JSON.
     * Count even punctuation inside strings: overestimation just skips a copy.
     * Keep headroom for the scheduler and subsequent encoding, including on CLI.
     */
    private static function fitsBudget(string $raw): bool
    {
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        $budget = $limit > 0 ? min($limit, 256 << 20) : 256 << 20;
        $containers = substr_count($raw, '[') + substr_count($raw, '{');
        $members = substr_count($raw, ',') + substr_count($raw, ':');
        $estimate = 640 * $containers + 160 * $members + 3 * strlen($raw);
        return memory_get_usage(true) + $estimate + (16 << 20) < $budget;
    }

    public function lookup(Connection $db, string $prefix, int $id, ?int &$sqlMs = null): ?array
    {
        $sqlMs = 0;
        $copy = $this->load($id);
        if (!$copy) return null;
        // Metadata and both digests must refer to the same committed row, not just its revision.
        $start = hrtime(true);
        try {
            // Keep the proof alias covered. Selecting metadata through that same
            // alias would fetch both off-page documents to evaluate the expression.
            $table = "`{$prefix}fm2_otiz_calculation_revisions`";
            $row = $db->createCommand("SELECT c.id,c.revision,c.status,c.report_date,c.replaces_calculation_id,
                LOWER(HEX(d.draft_proof)) proof,c.release_json reserve_release_json
                FROM $table c JOIN $table d FORCE INDEX (otiz_draft_proof) ON d.id=c.id
                WHERE c.id=:id AND c.status='draft'", [':id'=>$id])->queryOne();
        } finally {
            $sqlMs = intdiv(hrtime(true) - $start, 1000000);
        }
        if (!$row || $row['proof'] !== $copy['input'] . $copy['hash']) return null;
        $row['digest'] = $copy['hash'];
        return [$row, $copy['data']];
    }
}
