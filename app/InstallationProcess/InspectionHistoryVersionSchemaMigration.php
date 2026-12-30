<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

/** Optional expansion after compatible readers have shipped. Not a startup migration. */
final class InspectionHistoryVersionSchemaMigration
{
    private const REVISIONS = 'fm2_checklist_revisions';
    private const GENERATION = 'fm2_checklist_generation';
    private const CONFLICT = ['applied'=>false, 'reason'=>'SCHEMA_MIGRATION_CONFLICT'];

    /** @return array{applied:bool,reason?:string} */
    public static function apply(\mysqli $db, string $prefix = ''): array
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($prefix);
        // MariaDB DDL implicitly commits; never borrow a caller's transaction.
        if ((int)$db->query('SELECT @@in_transaction OR NOT @@autocommit')->fetch_column() !== 0) {
            return ['applied'=>false, 'reason'=>'MIGRATION_TRANSACTION_ACTIVE'];
        }
        $lock = MariaDbMigrationLock::acquire($db, $prefix);
        if ($lock === null) return ['applied'=>false, 'reason'=>'MIGRATION_LOCK_UNAVAILABLE'];
        try {
            return self::expand($db, $prefix);
        } finally {
            MariaDbMigrationLock::release($db, $lock);
        }
    }

    /** Read-only check of the expanded form, including an empty pre-activation marker. */
    public static function isCompleteCompatible(\mysqli $db, string $prefix = ''): bool
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($prefix);
        $marker = $prefix.self::GENERATION;
        return InspectionPhotoContentIndexSchemaMigration::isCompleteCompatible($db,$prefix)
            && in_array('history_version',array_column(MariaDbSchemaInspector::columns($db,$prefix.self::REVISIONS),'COLUMN_NAME'),true)
            && MariaDbSchemaInspector::tableExists($db,$marker)
            && self::validMarker($db,$marker,IdentityAccessDefinitionSchemaMigration::databaseCollation($db),true);
    }

    private static function expand(\mysqli $db, string $prefix): array
    {
        if (!InspectionPhotoContentIndexSchemaMigration::isCompleteCompatible($db, $prefix)) {
            return self::CONFLICT;
        }
        $collation = IdentityAccessDefinitionSchemaMigration::databaseCollation($db);
        $revisions = $prefix.self::REVISIONS;
        $marker = $prefix.self::GENERATION;
        $columns = MariaDbSchemaInspector::columns($db, $revisions);
        $hasVersion = in_array('history_version', array_column($columns, 'COLUMN_NAME'), true);
        $hasMarker = MariaDbSchemaInspector::tableExists($db, $marker);
        if ($hasMarker && !self::validMarker($db, $marker, $collation, $hasVersion)) {
            return self::CONFLICT;
        }
        if (!$hasVersion) {
            $db->query("ALTER TABLE `$revisions` ADD COLUMN history_version BIGINT UNSIGNED NULL");
        }
        // No row and no counter backfill: only a fenced rebuild may establish trust.
        if (!$hasMarker) {
            $db->query("CREATE TABLE `$marker` (singleton TINYINT UNSIGNED NOT NULL,"
                ."generation BINARY(16) NOT NULL, PRIMARY KEY(singleton))"
                .InspectionEvidenceDefinitionSchemaMigration::tail($collation));
        }
        if (!InspectionPhotoContentIndexSchemaMigration::isCompleteCompatible($db, $prefix)
            || !self::validMarker($db, $marker, $collation, $hasVersion && $hasMarker)) {
            throw new \RuntimeException('Inspection history schema expansion could not be verified.');
        }
        return ['applied'=>!$hasVersion || !$hasMarker];
    }

    private static function validMarker(\mysqli $db, string $table, string $collation, bool $allowInitialized): bool
    {
        $manifest = [
            'columns'=>[
                InspectionEvidenceDefinitionSchemaMigration::column('singleton', 'tinyint(3) unsigned', 'NO'),
                InspectionEvidenceDefinitionSchemaMigration::column('generation', 'binary(16)', 'NO'),
            ],
            'indexes'=>[InspectionEvidenceDefinitionSchemaMigration::index('PRIMARY', 0, 1, 'singleton')],
        ];
        if (!MariaDbExactSchemaFingerprint::matches($db, $table, $manifest, $collation)) return false;
        $rows = $db->query("SELECT singleton FROM `$table` LIMIT 2")->fetch_all();
        return $rows === [] || ($allowInitialized && count($rows) === 1 && (int)$rows[0][0] === 1);
    }
}
