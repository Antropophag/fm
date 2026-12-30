<?php

declare(strict_types=1);
namespace FMonitor2\Otiz;

/** Read-only view of the maintenance authority. No permission is inferred from the index. */
final class OtizHistoryLease
{
    private function __construct(public readonly OtizHistoryEpoch $epoch, private $handle) {}

    public static function requested(): bool
    {
        return getenv('FMONITOR_OTIZ_HISTORY_CONTROL') !== false;
    }

    public static function acquire(bool $publisher = false): ?self
    {
        $handle = null;
        try {
            $root = (string)getenv('FMONITOR_OTIZ_HISTORY_CONTROL');
            $source = (string)getenv('FMONITOR_OTIZ_HISTORY_SOURCE');
            if ($root==='' || $source==='' || getenv('FMONITOR_INSPECTION_WRITE_MODE')!=='atomic') return null;
            clearstatcache(true);
            $dir = @lstat($root);
            if (!$dir || realpath($root)!==$root || ($dir['mode'] & 0170022)!==0040000 || is_writable($root)) return null;
            $path = $root.'/gate.lock';
            $stat = @lstat($path);
            if (!$stat || !self::protectedFile($stat,$dir['uid']) || is_writable($path)) return null;
            $handle = @fopen($path,'rb');
            if (!$handle || !@flock($handle,LOCK_SH|LOCK_NB)) return null;
            clearstatcache(true);
            $opened = fstat($handle);
            $current = @lstat($path);
            if (!$current || $current['ino']!==$opened['ino'] || $current['dev']!==$opened['dev']
                || $stat['ino']!==$opened['ino'] || $stat['dev']!==$opened['dev']) return null;
            $file = $root.'/state.json';
            $state = @lstat($file);
            if (!$state || !self::protectedFile($state,$dir['uid']) || is_writable($file) || $state['size']>1024) return null;
            $permit = json_decode((string)@file_get_contents($file), true, 4, JSON_THROW_ON_ERROR);
            if (($permit['source']??null)!==$source || !in_array($permit['phase']??null,
                $publisher ? ['preparing','active'] : ['active'],true)) return null;
            $lease = new self(new OtizHistoryEpoch($source,$permit['generation']??''),$handle);
            $handle = null;
            return $lease;
        } catch (\Throwable) {
            return null;
        } finally {
            if (is_resource($handle)) fclose($handle);
        }
    }

    private static function protectedFile(array $stat, int $uid): bool
    {
        return $stat['uid']===$uid && $stat['nlink']===1 && ($stat['mode'] & 0170022)===0100000;
    }

    public function release(): void
    {
        if (is_resource($this->handle)) fclose($this->handle);
    }
}
