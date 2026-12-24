<?php
declare(strict_types=1);

namespace FMonitor2\Otiz;

/** One exact payload, shared only by cases in the current display batch. */
final class OtizAdmissionTemplate
{
    private string $digest;
    private array $definitions;

    public function __construct(private readonly string $payload) {}

    /** Verify each association before decoding, including after a successful lookup. */
    public function definitions(string $expectedDigest): array
    {
        $this->digest ??= hash('sha256', $this->payload);
        if (!hash_equals($expectedDigest, $this->digest)) return [];
        if (isset($this->definitions)) return $this->definitions;

        $decoded = json_decode($this->payload, true, 512, JSON_THROW_ON_ERROR);
        $defined = [];
        foreach ($decoded['definitions'] ?? [] as $definition) {
            $defined[(int)$definition['id']] = (int)($definition['share'] ?? 0) * 100;
        }
        foreach ($decoded['sections'] ?? [] as $section) {
            foreach ($section['items'] ?? [] as $item) {
                $defined[(int)$item['id']] = (int)($item['weight'] ?? 0) * 100;
            }
        }
        return $this->definitions = $defined;
    }
}
