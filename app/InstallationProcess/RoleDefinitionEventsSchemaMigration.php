<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

final class RoleDefinitionEventsSchemaMigration
{
    private const TABLE = 'fm2_pilot_role_definition_events';

    private static function schema(): array
    {
        $column = static fn(string $name, string $type, string $extra = '', ?string $columnCollation = null): array =>
            compact('name', 'type', 'extra', 'columnCollation');
        return [
            'columns' => [
                $column('id', 'BIGINT UNSIGNED', 'auto_increment'),
                $column('role_id', 'BIGINT UNSIGNED'),
                $column('actor_user_id', 'BIGINT UNSIGNED'),
                $column('action', 'VARCHAR(20)'),
                $column('occurred_at', 'VARCHAR(40)'),
                $column('before_json', 'LONGTEXT'),
                $column('after_json', 'LONGTEXT'),
            ],
            'indexes' => [
                ['name'=>'PRIMARY', 'unique'=>true, 'columns'=>['id']],
                ['name'=>'by_role', 'unique'=>false, 'columns'=>['role_id', 'id']],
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
            return ['applied'=>false, 'schemaVersion'=>53, 'reason'=>'SCHEMA_MIGRATION_CONFLICT', 'conflictingTables'=>[$table]];
        }
        return ['applied'=>$missing, 'schemaVersion'=>53, 'tablesCreated'=>$missing ? [$table] : [], 'tablesUpgraded'=>[]];
    }
}
