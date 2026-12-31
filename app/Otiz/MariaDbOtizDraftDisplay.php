<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;

use yii\db\Connection;

/** A single bounded display copy. Never used for search, export or mutation. */
final readonly class MariaDbOtizDraftDisplay
{
    private const LIMIT = 2097152;

    public function __construct(private string $path, private string $key) {}

    private function load(): ?array
    {
        clearstatcache(true, $this->path);
        $s = @lstat($this->path);
        if (!$s || $s['mode'] !== 0100600 || $s['uid'] !== posix_geteuid() || $s['nlink'] !== 1
            || $s['size'] > self::LIMIT) return null;
        $bytes = @file_get_contents($this->path, false, null, 0, self::LIMIT + 1);
        if (!$bytes || strlen($bytes) > self::LIMIT) return null;
        $json = substr($bytes, 32);
        if (!hash_equals(hash_hmac('sha256', $json, $this->key, true), substr($bytes, 0, 32))) return null;
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /** Scheduler only. Avoid fetching an unchanged multi-megabyte projection. */
    public function prepare(Connection $db, string $prefix): void
    {
        $lock = @fopen(dirname($this->path), 'rb');
        if (!$lock) return;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) return;
            $tmp = $this->path . '.building';
            // A killed publisher cannot run finally. Remove its private staging file
            // even if the draft has since been accepted or the old copy is current.
            if (!$this->removePrivate($tmp)) return;
            $this->prepareLocked($db, $prefix, $tmp);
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

    private function prepareLocked(Connection $db, string $prefix, string $tmp): void
    {
        $table = "`{$prefix}fm2_otiz_calculation_revisions`";
        $row = $db->createCommand("SELECT id, OCTET_LENGTH(projection_json) bytes, SHA2(projection_json,256) digest
            FROM $table WHERE status='draft' ORDER BY id DESC LIMIT 1")->queryOne();
        if (!$row || $row['bytes'] < 1048576 || $row['bytes'] > 16777216) {
            $this->removePrivate($this->path);
            return;
        }
        $id = (int)$row['id'];
        $old = $this->load();
        if ($old && $old['id'] === $id && $old['hash'] === $row['digest']) return;
        $raw = $db->createCommand("SELECT projection_json FROM $table WHERE id=:id AND status='draft'
            AND OCTET_LENGTH(projection_json)<=16777216", [':id'=>$id])->queryScalar();
        if (!is_string($raw) || hash('sha256', $raw) !== $row['digest']) return;
        $data = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($data['objects'] ?? null)) return;
        foreach ($data['objects'] as &$object) {
            unset($object['sourceEvidence'], $object['entitlements']);
        }
        unset($object);
        $json = json_encode(['id'=>$id, 'hash'=>$row['digest'], 'data'=>$data],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if (strlen($json) + 32 > self::LIMIT) return;
        $bytes = hash_hmac('sha256', $json, $this->key, true) . $json;
        $file = fopen($tmp, 'xb');
        if (!$file) return;
        try {
            if (chmod($tmp, 0600) && fwrite($file, $bytes) === strlen($bytes) && fflush($file)) {
                rename($tmp, $this->path);
            }
        } finally {
            fclose($file);
            if (file_exists($tmp)) unlink($tmp);
        }
    }

    public function lookup(Connection $db, string $prefix, int $id): ?array
    {
        $copy = $this->load();
        if (!$copy || $copy['id'] !== $id) return null;
        // Metadata and digest must refer to the same committed row, not just its revision.
        $row = $db->createCommand("SELECT id,revision,status,report_date,replaces_calculation_id,
            SHA2(projection_json,256) digest,JSON_VALID(input_json) input_valid,release_json reserve_release_json
            FROM `{$prefix}fm2_otiz_calculation_revisions` WHERE id=:id AND status='draft'", [':id'=>$id])->queryOne();
        if (!$row || !$row['input_valid'] || $row['digest'] !== $copy['hash']) return null;
        return [$row, $copy['data']];
    }
}
