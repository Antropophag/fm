<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

final class RskrHistorySchemaMigration
{
    private static function schemas(): array
    {
        $column = static fn(string $name, string $type, string $extra = '', ?string $columnCollation = null): array =>
            compact('name', 'type', 'extra', 'columnCollation');
        return [
            'fm2_rskr_batches' => [
                'columns' => [
                    $column('id', 'BIGINT UNSIGNED', 'auto_increment'),
                    $column('scope_hash', 'CHAR(64)', columnCollation: 'utf8mb4_bin'),
                    $column('source_hash', 'CHAR(64)', columnCollation: 'utf8mb4_bin'),
                    $column('snapshot_at', 'VARCHAR(32)'),
                    $column('received_at', 'VARCHAR(32)'),
                    $column('actor_id', 'BIGINT UNSIGNED'),
                    $column('metadata', 'LONGTEXT'),
                ],
                'indexes' => [
                    ['name'=>'PRIMARY', 'unique'=>true, 'columns'=>['id']],
                    ['name'=>'scope_source', 'unique'=>true, 'columns'=>['scope_hash', 'source_hash']],
                ],
                'checks' => [],
            ],
            'fm2_rskr_observations' => [
                'columns' => [
                    $column('batch_id', 'BIGINT UNSIGNED'),
                    $column('plan_line', 'INT UNSIGNED'),
                    $column('work_kind', 'VARCHAR(16)'),
                    $column('object_hash', 'CHAR(64)', columnCollation: 'utf8mb4_bin'),
                    $column('status', 'VARCHAR(16)'),
                    $column('evidence', 'LONGTEXT'),
                ],
                'indexes' => [
                    ['name'=>'PRIMARY', 'unique'=>true, 'columns'=>['batch_id', 'plan_line', 'work_kind']],
                    ['name'=>'by_object', 'unique'=>false, 'columns'=>['object_hash', 'work_kind', 'status', 'batch_id']],
                ],
                'checks' => [],
            ],
        ];
    }

    private static function matches(\mysqli $db, string $table, array $schema, string $collation): bool
    {
        $expected = MariaDbInspectionPlanningSchemaFingerprint::manifest($schema, $collation);
        return MariaDbInspectionPlanningSchemaFingerprint::matches($db, $table, $expected, $collation);
    }

    public static function isCompleteCompatible(\mysqli $db, string $prefix = ''): bool
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($prefix);
        $collation = IdentityAccessDefinitionSchemaMigration::databaseCollation($db);
        foreach (self::schemas() as $name => $schema) {
            if (!self::matches($db, $prefix.$name, $schema, $collation)) return false;
        }
        return true;
    }

    public static function apply(\mysqli $db, string $prefix = ''): array
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($prefix);
        $collation = IdentityAccessDefinitionSchemaMigration::databaseCollation($db);
        $missing = [];
        // DDL commits implicitly: reject drift in either table before creating the other.
        foreach (self::schemas() as $name => $schema) {
            $table = $prefix.$name;
            if (!MariaDbSchemaInspector::tableExists($db, $table)) {
                $missing[$table] = $schema;
            } elseif (!self::matches($db, $table, $schema, $collation)) {
                return self::conflict($table);
            }
        }
        foreach ($missing as $table => $schema) {
            $db->query(InspectionPlanningDefinitionSchemaMigration::render($table, $schema, $collation));
            if (!self::matches($db, $table, $schema, $collation)) return self::conflict($table);
        }
        return ['applied'=>$missing !== [], 'schemaVersion'=>51, 'tablesCreated'=>array_keys($missing), 'tablesUpgraded'=>[]];
    }

    private static function conflict(string $table): array
    {
        return ['applied'=>false, 'schemaVersion'=>51, 'reason'=>'SCHEMA_MIGRATION_CONFLICT', 'conflictingTables'=>[$table]];
    }
}
