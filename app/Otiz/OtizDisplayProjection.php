<?php
declare(strict_types=1);

namespace FMonitor2\Otiz;

/** One replaceable display index, never an authority for commands. */
final class OtizDisplayProjection
{
    private readonly string $filename;
    // Sorted fixed-width records: decimal object ID, raw MAC, padded JSON.
    private const RECORD = 384;
    private const ID = 20;
    private const MAC = 32;
    private const DIGEST = '/\A[0-9a-f]{64}\z/';
    private const FIELDS = ['decision', 'sourceRevision', 'incidentId', 'observedAt', 'generation', 'reasonCode'];

    private function __construct(private readonly string $dir, private readonly string $key, public readonly ?OtizHistoryEpoch $epoch)
    {
        $this->filename = $epoch ? '/otiz-display-v3.idx' : '/otiz-display-v2.idx';
    }

    public static function configured(?OtizHistoryEpoch $epoch = null): ?self
    {
        try {
            $baseline = rtrim((string)getenv('FMONITOR_OTIZ_DISPLAY_DIR'), '/');
            $dir = $epoch ? rtrim((string)getenv('FMONITOR_OTIZ_HISTORY_DIR'), '/') : $baseline;
            if ($epoch && $dir === $baseline) return null;
            $key = (string)getenv('FMONITOR_OTIZ_DISPLAY_KEY');
            if (!str_starts_with($dir, '/') || !preg_match('/\A[0-9a-fA-F]{64}\z/', $key)) return null;
            $projection = new self($dir, hex2bin($key), $epoch);
            $projection->directory();
            return $projection;
        } catch (\Throwable) {
            return null;
        }
    }

    public function draft(): MariaDbOtizDraftDisplay
    {
        $this->directory();
        $key = hash_hmac('sha256', "FMonitor2/OtizDraft/v1\0" . ($this->epoch?->domain() ?? ''), $this->key, true);
        return new MariaDbOtizDraftDisplay($this->dir . '/otiz-draft-v1.idx', $key);
    }

    private function directory(): array
    {
        clearstatcache(true);
        $stat = @lstat($this->dir);
        if (!$stat || $stat['mode'] !== 0040700 || $stat['uid'] !== posix_geteuid()
            || @realpath($this->dir) !== $this->dir) throw new \RuntimeException();
        foreach ([dirname(__DIR__, 2) . '/public', $_SERVER['DOCUMENT_ROOT'] ?? ''] as $root) {
            if ($root === '') continue;
            $web = @realpath($root);
            if ($web === false || str_starts_with($this->dir . '/', rtrim($web, '/') . '/')) throw new \RuntimeException();
        }
        return [$stat['dev'], $stat['ino']];
    }

    private function file(): string
    {
        $path = $this->dir . $this->filename;
        if (!is_link($path) && !file_exists($path)) return $path;
        $stat = @lstat($path);
        if (!$stat || $stat['mode'] !== 0100600 || $stat['uid'] !== posix_geteuid()
            || $stat['nlink'] !== 1) throw new \RuntimeException();
        return $path;
    }

    private function signature(string $id, string $json): string
    {
        $domain = $this->epoch?->domain() ?? "FMonitor2/OtizDisplayProjection/v2\0";
        return hash_hmac('sha256', $domain . $id . $json, $this->key, true);
    }

    /** One open inode per request. Unverified IDs only guide the search, never a decision. */
    public function read(array $ids, ?OtizDisplayMetrics $metrics = null): array
    {
        $stream = null;
        try {
            $this->directory();
            $stream = @fopen($this->file(), 'rb');
            if (!$stream) return [];
            $size = fstat($stream)['size'];
            if ($size % self::RECORD !== 0) return [];
            $count = intdiv($size, self::RECORD);
            $index = [];
            $next = null;
            foreach ($ids as $id) {
                if (!is_int($id) || $id <= 0) continue;
                $wanted = sprintf('%020d', $id);
                $lo = 0;
                $hi = $count;
                // Adjacent objects often share a calculation. Try the next record in
                // the stream first; a gap or reversed order resumes binary search.
                while ($lo < $hi) {
                    if ($next !== null && $next < $count) {
                        $mid = $next;
                    } else {
                        $mid = $lo + intdiv($hi - $lo, 2);
                        if (fseek($stream, $mid * self::RECORD) !== 0) return [];
                    }
                    $next = null;
                    $record = fread($stream, self::RECORD);
                    if (strlen($record) !== self::RECORD) return [];
                    $cmp = strcmp(substr($record, 0, self::ID), $wanted);
                    if ($cmp < 0) { $lo = $mid + 1; continue; }
                    if ($cmp > 0) { $hi = $mid; continue; }
                    $json = substr($record, self::ID + self::MAC);
                    $mac = substr($record, self::ID, self::MAC);
                    if (!hash_equals($this->signature($wanted, $json), $mac)) return [];
                    $index[$id] = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
                    $next = $mid + 1;
                    break;
                }
            }
            $this->validate($index);
            if ($metrics !== null) $metrics->indexReadable = true;
            return $index;
        } catch (\Throwable) {
            return [];
        } finally {
            if (is_resource($stream)) fclose($stream);
        }
    }

    private function record(int $id, array $entry): string
    {
        $this->validate([$id=>$entry]);
        $label = sprintf('%020d', $id);
        $json = str_pad(json_encode($entry, JSON_THROW_ON_ERROR), self::RECORD - self::ID - self::MAC);
        $record = $label . $this->signature($label, $json) . $json;
        if (strlen($record)!==self::RECORD) throw new \RuntimeException();
        return $record;
    }

    /** Offline activation: compare every signed record, in order, and require exact EOF. */
    public function matches(\Closure $expected): bool
    {
        $lock = $stream = null;
        try {
            $directory = $this->directory();
            $lock = @fopen($this->dir,'rb');
            if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) return false;
            $stat = fstat($lock);
            if ([$stat['dev'],$stat['ino']]!==$directory) return false;
            $stream = @fopen($this->file(),'rb');
            if (!$stream) return false;
            $opened = fstat($stream);
            foreach ($expected() as $id=>$entry) {
                $bytes = fread($stream,self::RECORD);
                if (!is_string($bytes) || !hash_equals($this->record($id,$entry),$bytes)) return false;
            }
            $current = lstat($this->file());
            return ftell($stream)===$opened['size'] && fread($stream,1)==='' && feof($stream)
                && $directory===$this->directory() && $opened['ino']===$current['ino'] && $opened['dev']===$current['dev'];
        } catch (\Throwable) {
            return false;
        } finally {
            if (is_resource($stream)) fclose($stream);
            if (is_resource($lock)) fclose($lock);
        }
    }

    public function publish(\Closure $prepare): int
    {
        $lock = $tmp = $stream = null;
        try {
            // Lock the dedicated directory: the index inode changes at every rename.
            $directory = $this->directory();
            $lock = @fopen($this->dir, 'rb');
            if (!$lock || !@flock($lock, LOCK_EX | LOCK_NB)) throw new \RuntimeException();
            $locked = fstat($lock);
            if (!$locked || [$locked['dev'], $locked['ino']] !== $directory) throw new \RuntimeException();
            // A killed scheduler cannot run finally. Under the exclusive directory
            // lock there can be only one abandoned build, never a backlog of files.
            $staging = $this->dir . $this->filename . '.building';
            $stale = @lstat($staging);
            if ($stale && (($stale['mode'] & 0170000) !== 0100000 || $stale['uid'] !== posix_geteuid()
                || $stale['nlink'] !== 1 || !@unlink($staging))) throw new \RuntimeException();
            $stream = @fopen($staging, 'xb');
            if (!$stream) throw new \RuntimeException();
            $tmp = $staging;
            if (!@chmod($tmp, 0600)) throw new \RuntimeException();
            $last = $count = 0;
            foreach ($prepare() as $id => $entry) {
                if (!is_int($id) || $id <= $last) throw new \RuntimeException();
                $last = $id;
                if (fwrite($stream, $this->record($id,$entry)) !== self::RECORD) throw new \RuntimeException();
                ++$count;
            }
            if (!fflush($stream) || !fclose($stream) || $this->directory() !== $directory
                || !@rename($tmp, $this->file())) throw new \RuntimeException();
            $tmp = null;
            return $count;
        } catch (\Throwable) {
            throw new \RuntimeException('OTIZ_DISPLAY_PUBLICATION_FAILED');
        } finally {
            if (is_resource($stream)) fclose($stream);
            if (is_string($tmp)) @unlink($tmp);
            if (is_resource($lock)) fclose($lock);
        }
    }

    private function validate(array $index): void
    {
        foreach ($index as $id => $entry) {
            $fields = $this->epoch && ($entry['paid'] ?? false) === true
                ? ['key', 'result', 'paid'] : ['key', 'result'];
            if (!is_int($id) || $id <= 0 || array_keys($entry) !== $fields
                || !preg_match(self::DIGEST, $entry['key'])) throw new \RuntimeException();
            $r = $entry['result'];
            if (array_keys($r) !== self::FIELDS || !preg_match(self::DIGEST, $r['sourceRevision'])
                || $r['incidentId'] !== null || $r['generation'] !== 0
                || !in_array([$r['decision'], $r['reasonCode']], [['allow', null], ['blocked', 'COMPOSITION_MISMATCH']], true)
                || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d\.\d{6}Z\z/', $r['observedAt'], $date)
                || !checkdate((int)$date[2], (int)$date[3], (int)$date[1])) throw new \RuntimeException();
        }
    }
}
