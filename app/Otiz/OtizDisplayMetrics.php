<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;

/** One aggregate per display read, never object IDs, decisions or evidence. */
final class OtizDisplayMetrics
{
    public bool $indexReadable = false;
    public int $native = 0;
    public int $missing = 0;
    public int $unverified = 0;
    public int $changed = 0;
    public int $hits = 0;
    public int $verifyNs = 0;
    public int $recomputeNs = 0;
    private readonly int $start;

    public function __construct()
    {
        $this->start = hrtime(true);
    }

    public function log(int $requested): void
    {
        $misses = $this->missing + $this->unverified + $this->changed;
        $fields = [
            'requested'=>$requested, 'external'=>$requested - $this->native,
            'skipped'=>$this->native - $this->hits - $misses,
            'index_readable'=>(int)$this->indexReadable, 'hits'=>$this->hits, 'misses'=>$misses,
            'missing'=>$this->missing, 'unverified'=>$this->unverified, 'changed'=>$this->changed,
            'verify_ms'=>intdiv($this->verifyNs, 1_000_000),
            'recompute_ms'=>intdiv($this->recomputeNs, 1_000_000),
            'total_ms'=>intdiv(hrtime(true) - $this->start, 1_000_000),
        ];
        $line = 'OTIZ_DISPLAY_READ';
        foreach ($fields as $name=>$value) $line .= " $name=$value";
        @error_log($line);
    }
}
