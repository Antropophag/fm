<?php
declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

final class ImportedObjectSnapshot
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    public static function encode(int $id, array $fields, mixed $contractNumber, bool $newObject, ?string $storedHash): string
    {
        $material = ['schemaVersion' => 'technical-object-detail-v1', 'objectId' => $id, 'fields' => $fields];
        if (!$newObject) {
            // Replaying an older snapshot must not backfill or change its original hash.
            $legacy = json_encode($material, self::JSON);
            if ($contractNumber === null || $storedHash === hash('sha256', $legacy)) {
                return $legacy;
            }
        }
        try {
            $material['contract'] = ['number' => ObjectContractNumber::normalize($contractNumber)];
        } catch (\InvalidArgumentException $error) {
            throw new \DomainException('SNAPSHOT_OBJECT_INVALID', previous: $error);
        }
        return json_encode($material, self::JSON);
    }
}
