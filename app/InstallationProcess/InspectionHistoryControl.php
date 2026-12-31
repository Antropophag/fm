<?php

declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Controller-only filesystem, outside the restored state and index volumes.
 * Runtime processes see the gate directory through a read-only mount only.
 */
final readonly class InspectionHistoryControl
{
    public function __construct(private string $root, public string $source, private string $actor)
    {
        if (!str_starts_with($root,'/') || !preg_match('/\A[a-zA-Z0-9._-]{1,80}\z/',$source)
            || !preg_match('/\A[a-zA-Z0-9._@%:-]{1,160}\z/',$actor)) throw new \InvalidArgumentException();
    }

    /** Fresh protected storage only. Never recreate the lock as a recovery shortcut. */
    public function initialize(): void
    {
        if (!@mkdir($this->root,0700)) throw new \RuntimeException('OTIZ_CONTROL_EXISTS');
        $this->checkRoot();
        if (!mkdir($this->root.'/gate',0750)) throw new \RuntimeException('OTIZ_GATE_UNAVAILABLE');
        foreach (['controller.lock','audit.jsonl','gate/gate.lock'] as $name) {
            $path=$this->root.'/'.$name;
            $file=fopen($path,'xb');
            if (!$file || !chmod($path,$name==='gate/gate.lock'?0440:0600) || !fsync($file)) throw new \RuntimeException();
            fclose($file);
        }
        $this->save('off',bin2hex(random_bytes(16)));
        $this->sync($this->root);
        $this->sync(dirname($this->root));
    }

    private function checkRoot(): void
    {
        clearstatcache(true);
        $stat=@lstat($this->root);
        if (!$stat || $stat['mode']!==0040700 || $stat['uid']!==posix_geteuid() || realpath($this->root)!==$this->root) {
            throw new \RuntimeException('OTIZ_CONTROL_UNTRUSTED');
        }
    }

    private function open(string $name, string $mode)
    {
        $path=$this->root.'/'.$name;
        clearstatcache(true);
        $stat=@lstat($path);
        if (!$stat || $stat['nlink']!==1 || $stat['uid']!==posix_geteuid() || realpath($path)!==$path
            || ($stat['mode'] & 0170022)!==0100000) throw new \RuntimeException('OTIZ_CONTROL_UNTRUSTED');
        $file=fopen($path,$mode);
        if (!$file) throw new \RuntimeException('OTIZ_CONTROL_UNAVAILABLE');
        return $file;
    }

    private function sync(string $dir): void
    {
        $handle=fopen($dir,'rb');
        try { if (!fsync($handle)) throw new \RuntimeException('OTIZ_CONTROL_SYNC'); }
        finally { fclose($handle); }
    }

    private function save(string $phase, string $generation): void
    {
        $dir=$this->root.'/gate';
        $path=$dir.'/.state-'.bin2hex(random_bytes(12));
        $record=json_encode(['source'=>$this->source,'generation'=>$generation,'phase'=>$phase],JSON_THROW_ON_ERROR)."\n";
        $handle=fopen($path,'xb');
        try {
            if (!chmod($path,0440) || fwrite($handle,$record)!==strlen($record) || !fsync($handle)) throw new \RuntimeException('OTIZ_CONTROL_SYNC');
        } finally { fclose($handle); }
        if (!rename($path,$dir.'/state.json')) throw new \RuntimeException('OTIZ_CONTROL_REPLACE');
        $this->sync($dir);
    }

    private function audit(string $action, string $reason, string $generation, string $outcome): void
    {
        $line=json_encode(['utc'=>gmdate(DATE_ATOM),'actor'=>$this->actor,'source'=>$this->source,
            'action'=>$action,'reason'=>$reason,'generation'=>$generation,'outcome'=>$outcome],JSON_THROW_ON_ERROR)."\n";
        $handle=$this->open('audit.jsonl','ab');
        try {
            if (fwrite($handle,$line)!==strlen($line) || !fsync($handle)) throw new \RuntimeException('OTIZ_AUDIT_FAILED');
        } finally { fclose($handle); }
    }

    /** Only the privileged maintenance seam supplies effects. No generic enable or set-state operation. */
    public function transition(string $action, string $reason, ?string $expected, int $timeoutMs, \Closure $effect): string
    {
        $phase=match ($action) {
            'suspend','recover','restore','resume','rollback','convert'=>'off', 'repair'=>'maintenance',
            'prepare'=>'preparing', 'activate'=>'active', default=>throw new \InvalidArgumentException(),
        };
        if (!preg_match('/\A[A-Za-z0-9._#:-]{1,100}\z/',$reason) || $timeoutMs<0 || $timeoutMs>600000) throw new \InvalidArgumentException();
        $this->checkRoot();
        $serial=$this->open('controller.lock','rb');
        $gate=null;
        try {
            if (!flock($serial,LOCK_EX|LOCK_NB)) throw new \RuntimeException('OTIZ_CONTROL_BUSY');
            $gate=$this->open('gate/gate.lock','rb');
            $activate=$action==='activate';
            if ($activate) {
                $current=$this->open('gate/state.json','rb');
                try { $permit=json_decode(stream_get_contents($current,1024),true,4,JSON_THROW_ON_ERROR); }
                finally { fclose($current); }
                if (!is_string($expected) || !preg_match('/\A[0-9a-f]{32}\z/',$expected)
                    || $permit!==['source'=>$this->source,'generation'=>$expected,'phase'=>'preparing']) {
                    throw new \RuntimeException('OTIZ_STALE_ACTIVATION');
                }
            }
            $generation=$activate ? $expected : bin2hex(random_bytes(16));
            $this->audit($action,$reason,$generation,'started');
            // Close admission before draining, so a continual stream of new
            // readers cannot starve the controller. Even timeout leaves it off.
            $this->save('off',$generation);
            try {
                $deadline=hrtime(true)+$timeoutMs*1000000;
                while (!flock($gate,LOCK_EX|LOCK_NB)) {
                    if (hrtime(true)>=$deadline) throw new \RuntimeException('OTIZ_DRAIN_TIMEOUT');
                    usleep(20000);
                }
                $effect($generation,$deadline);
                $this->audit($action,$reason,$generation,'verified');
                $this->save($phase,$generation);
                $this->audit($action,$reason,$generation,'completed');
            } catch (\Throwable $error) {
                $this->save('off',$generation);
                $this->audit($action,$reason,$generation,'failed');
                throw $error;
            }
            return $generation;
        } finally {
            if (is_resource($gate)) fclose($gate);
            fclose($serial);
        }
    }
}
