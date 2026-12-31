<?php

declare(strict_types=1);
namespace FMonitor2\Otiz;

/** Identity, not permission. Only a fenced reader or publisher may use this format. */
final readonly class OtizHistoryEpoch
{
    public function __construct(public string $source, public string $generation)
    {
        if (!preg_match('/\A[a-zA-Z0-9._-]{1,80}\z/', $source) || !preg_match('/\A[0-9a-f]{32}\z/', $generation)) {
            throw new \InvalidArgumentException('OTIZ_HISTORY_INVALID_EPOCH');
        }
    }

    public function domain(): string
    {
        return "FMonitor2/OtizDisplayProjection/v3\0$this->source\0$this->generation\0";
    }
}
