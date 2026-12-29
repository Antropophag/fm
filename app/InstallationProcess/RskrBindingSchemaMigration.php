<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

final class RskrBindingSchemaMigration
{
    private const TABLE = 'fm2_rskr_binding_events';

    private static function schema(): array
    {
        $column = static fn(string $name, string $type, string $extra = '', ?string $columnCollation = null): array =>
            compact('name', 'type', 'extra', 'columnCollation');
        return [
            'columns' => [
                $column('id', 'BIGINT UNSIGNED', 'auto_increment'),
                $column('scope_hash', 'CHAR(64)', columnCollation: 'utf8mb4_bin'),
                $column('object_id', 'BIGINT UNSIGNED'),
                $column('object_hash', 'CHAR(64)', columnCollation: 'utf8mb4_bin'),
                $column('revision', 'INT UNSIGNED'),
                $column('decision', 'VARCHAR(16)'),
                $column('actor_id', 'BIGINT UNSIGNED'),
                $column('batch_id', 'BIGINT UNSIGNED'),
                $column('occurred_at', 'VARCHAR(32)'),
                $column('evidence', 'LONGTEXT'),
            ],
            'indexes' => [
                ['name'=>'PRIMARY', 'unique'=>true, 'columns'=>['id']],
                ['name'=>'scope_object_revision', 'unique'=>true, 'columns'=>['scope_hash', 'object_id', 'revision']],
                ['name'=>'by_object', 'unique'=>false, 'columns'=>['scope_hash', 'object_hash', 'id']],
            ],
            'checks' => [],
        ];
    }

    public static function isCompleteCompatible(\mysqli $db, string $prefix = ''): bool
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($prefix);
        $collation = IdentityAccessDefinitionSchemaMigration::databaseCollation($db);
        $expected = MariaDbInspectionPlanningSchemaFingerprint::manifest(self::schema(), $collation);
        return MariaDbInspectionPlanningSchemaFingerprint::matches($db, $prefix.self::TABLE, $expected, $collation);
    }

    public static function apply(\mysqli $db, string $prefix = ''): array
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($prefix);
        $table = $prefix.self::TABLE;
        $missing = !MariaDbSchemaInspector::tableExists($db, $table);
        if ($missing) {
            $collation = IdentityAccessDefinitionSchemaMigration::databaseCollation($db);
            $db->query(InspectionPlanningDefinitionSchemaMigration::render($table, self::schema(), $collation));
        }
        if (!self::isCompleteCompatible($db, $prefix)) {
            return ['applied'=>false, 'schemaVersion'=>52, 'reason'=>'SCHEMA_MIGRATION_CONFLICT', 'conflictingTables'=>[$table]];
        }
        return ['applied'=>$missing, 'schemaVersion'=>52, 'tablesCreated'=>$missing ? [$table] : [], 'tablesUpgraded'=>[]];
    }
}
