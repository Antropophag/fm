<?php

declare(strict_types=1);

namespace FMonitor2\InspectionEvidence;

final class ActivityJournalPhotoContent
{
    public function __construct(private string $root) {}

    public function available(?array $photo): bool
    {
        return $photo !== null && $this->path($photo) !== null;
    }

    public function read(array $photo, bool $thumbnail): array
    {
        $path = $this->path($photo);
        if ($path === null) throw new \OutOfBoundsException();
        if ($thumbnail) return (new InspectionPhotoThumbnail())->render($path, (string)$photo['sha256'], $this->root.'/derived');
        $bytes = file_get_contents($path);
        if (!is_string($bytes) || strlen($bytes) !== (int)$photo['byte_size']) throw new \RuntimeException('Photo unavailable.');
        return ['bytes'=>$bytes, 'mime'=>$photo['mime_type']];
    }

    private function path(array $photo): ?string
    {
        if ($this->root === '' || preg_match('/^[a-f0-9]{64}\.bin$/D', (string)$photo['storage_name']) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', (string)$photo['sha256']) !== 1
            || !in_array($photo['mime_type'], ['image/jpeg','image/png','image/webp'], true)) return null;
        $directory = realpath($this->root.'/checklist');
        if ($directory === false) return null;
        $path = $directory.'/'.$photo['storage_name'];
        if (is_link($path) || !is_file($path) || !is_readable($path) || filesize($path) !== (int)$photo['byte_size']) return null;
        return $path;
    }
}
