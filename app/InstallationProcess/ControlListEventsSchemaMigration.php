<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

final class ControlListEventsSchemaMigration
{
    public const TABLE = 'fm2_control_list_events';

    private static function schema(): array
    {
        $column = static fn(string $name, string $type, string $extra = '', ?string $columnCollation = null): array =>
            compact('name', 'type', 'extra', 'columnCollation');
        return [
            'columns' => [
                $column('id', 'BIGINT UNSIGNED', 'auto_increment'),
                $column('installation_case_id', 'BIGINT UNSIGNED'),
                $column('user_id', 'BIGINT UNSIGNED'),
                $column('event_version', 'INT UNSIGNED'),
                $column('added', 'TINYINT(4)'),
                $column('request_identity', 'VARCHAR(64)', columnCollation: 'utf8mb4_bin'),
                $column('request_fingerprint', 'CHAR(64)', columnCollation: 'utf8mb4_bin'),
                $column('occurred_at', 'VARCHAR(40)'),
            ],
            'indexes' => [
                ['name'=>'PRIMARY', 'unique'=>true, 'columns'=>['id']],
                ['name'=>'request_identity', 'unique'=>true, 'columns'=>['request_identity']],
                ['name'=>'case_user_version', 'unique'=>true, 'columns'=>['installation_case_id', 'user_id', 'event_version']],
            ],
            'checks' => [],
        ];
    }

    public static function manifest(string $collation): array
    {
        return MariaDbInspectionPlanningSchemaFingerprint::manifest(self::schema(), $collation);
    }

    public static function isCompleteCompatible(\mysqli $db, string $prefix = ''): bool
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($prefix);
        $collation = IdentityAccessDefinitionSchemaMigration::databaseCollation($db);
        return MariaDbInspectionPlanningSchemaFingerprint::matches(
            $db, $prefix.self::TABLE, self::manifest($collation), $collation,
        );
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
            return ['applied'=>false, 'schemaVersion'=>50, 'reason'=>'SCHEMA_MIGRATION_CONFLICT', 'conflictingTables'=>[$table]];
        }
        return ['applied'=>$missing, 'schemaVersion'=>50, 'tablesCreated'=>$missing ? [$table] : [], 'tablesUpgraded'=>[]];
    }
}
