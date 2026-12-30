<?php
declare(strict_types=1);
namespace FMonitor2\Tests\Support;

use FMonitor2\InstallationProcess as I;

/** Explicit technical data for isolated order/opening fixtures predating object details. */
final class ObjectStopsFixture
{
    public static function seed(\mysqli $db, string $prefix, int $id = 4512): void
    {
        I\ObjectDetailSnapshotSchemaMigration::apply($db, $prefix);
        I\ObjectDetailsEditingSchemaMigration::apply($db, $prefix);
        $payload = json_encode(['schemaVersion'=>'technical-object-detail-v1', 'objectId'=>$id,
            'fields'=>[
                'floors'=>['raw'=>'9','display'=>'9'],
                'stops'=>['raw'=>'9','display'=>'9'],
                'weight'=>['raw'=>'630','display'=>'630'],
                'pitmaterial'=>['raw'=>'41','display'=>'Железобетон'],
                'lift_type'=>['raw'=>'1','display'=>'Пассажирский'],
            ]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $db->prepare("INSERT INTO `{$prefix}fm2_pilot_object_details`
            (object_id,schema_version,content_sha256,payload_json,captured_at)
            VALUES (?,'technical-object-detail-v1',?,?,'2026-08-20T09:00:00Z')")
            ->execute([$id, hash('sha256', $payload), $payload]);
    }

    public static function norm(\mysqli $db, string $prefix, int $objectId = 4512): void
    {
        // Pre-local-identity schemas have no actor registry or permissions to grant.
        ContractNormFixture::legacyFact($db, $prefix, $objectId);
    }
}
