<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;
use yii\db\Connection;
final class MariaDbYiiSchemaFingerprint
{
    public static function planningReady(Connection $db, string $prefix): bool
    {
        $collation = self::collation($db);
        return self::matchesFamilies($db, self::planningFamilies($prefix, $collation), $collation);
    }

    private static function planningFamilies(string $prefix, string $collation): array
    {
        $families = [];
        foreach (InspectionPlanningObjectBoundSchemaMigration::definitions($prefix, $collation) as $name => $definition) {
            $families[$prefix . $name][] = [$definition['manifest']];
        }
        $families[$prefix . ControlListEventsSchemaMigration::TABLE][] = [ControlListEventsSchemaMigration::manifest($collation)];
        return $families;
    }

    public static function queueFamiliesReady(Connection $db, string $prefix): bool
    {
        $collation = self::collation($db);
        $families = self::planningFamilies($prefix, $collation);
        foreach (InstallationCompletionDetailsSchemaMigration::currentDefinitions($prefix, $collation) as $name => $alternatives) {
            $families[$prefix . $name][] = $alternatives;
        }
        foreach (InspectionPhotoContentIndexSchemaMigration::compatibleDefinitions($prefix, $collation) as $name => $alternatives) {
            $families[$prefix . $name][] = $alternatives;
        }
        return self::matchesFamilies($db, $families, $collation);
    }

    public static function matches(Connection $db, string $table, array $expected, string $collation): bool
    {
        return self::matchesFamilies($db, [$table => [[$expected]]], $collation);
    }

    // Each family must match one complete manifest. Never reuse metadata across reads.
    private static function matchesFamilies(Connection $db, array $families, string $collation): bool
    {
        $params = [];
        foreach (array_keys($families) as $table) $params[':t' . count($params)] = $table;
        $names = implode(',', array_keys($params));
        $properties = self::group($db, 'SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES '
            . "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($names)", $params);
        foreach ($families as $table => $_) {
            $row = $properties[$table][0] ?? null;
            if (!$row || $row['ENGINE'] !== 'InnoDB' || $row['TABLE_COLLATION'] !== $collation) return false;
        }
        $columns = self::group($db,
            'SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,IS_GENERATED,'
            . 'GENERATION_EXPRESSION,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS '
            . "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($names) ORDER BY ORDINAL_POSITION", $params);
        $indexes = self::group($db,
            'SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,COLLATION,INDEX_TYPE,IGNORED '
            . "FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($names) "
            . 'ORDER BY BINARY INDEX_NAME,SEQ_IN_INDEX', $params);
        $foreignKeys = self::group($db,
            'SELECT rc.TABLE_NAME,rc.CONSTRAINT_NAME,kcu.ORDINAL_POSITION,kcu.COLUMN_NAME,kcu.REFERENCED_TABLE_NAME,'
            . 'kcu.REFERENCED_COLUMN_NAME,rc.UPDATE_RULE,rc.DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS rc '
            . 'JOIN information_schema.KEY_COLUMN_USAGE kcu ON kcu.CONSTRAINT_SCHEMA=rc.CONSTRAINT_SCHEMA '
            . 'AND kcu.CONSTRAINT_NAME=rc.CONSTRAINT_NAME AND kcu.TABLE_NAME=rc.TABLE_NAME '
            . "WHERE rc.CONSTRAINT_SCHEMA=DATABASE() AND rc.TABLE_NAME IN ($names) "
            . 'ORDER BY BINARY rc.CONSTRAINT_NAME,kcu.ORDINAL_POSITION', $params);
        $checks = self::group($db,
            'SELECT tc.TABLE_NAME,cc.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS tc '
            . 'JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA '
            . 'AND cc.TABLE_NAME=tc.TABLE_NAME AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME '
            . "WHERE tc.CONSTRAINT_SCHEMA=DATABASE() AND tc.TABLE_NAME IN ($names) AND tc.CONSTRAINT_TYPE='CHECK'", $params);
        foreach ($families as $table => $requirements) {
            $actual = self::manifest($columns[$table] ?? [], $indexes[$table] ?? [], $foreignKeys[$table] ?? [], $checks[$table] ?? []);
            foreach ($requirements as $alternatives) {
                if (!self::matchesAny($actual, $alternatives)) return false;
            }
        }
        return true;
    }

    private static function group(Connection $db, string $sql, array $params): array
    {
        $groups = [];
        foreach ($db->createCommand($sql, $params)->queryAll() as $row) $groups[$row['TABLE_NAME']][] = $row;
        return $groups;
    }

    private static function matchesAny(array $actual, array $alternatives): bool
    {
        foreach ($alternatives as $expected) {
            if ($actual['columns'] === $expected['columns'] && $actual['indexes'] === $expected['indexes']
                && $actual['foreignKeys'] === ($expected['foreignKeys'] ?? [])
                && $actual['checks'] === self::expectedChecks($expected)) return true;
        }
        return false;
    }

    private static function manifest(array $columns, array $indexes, array $foreignKeys, array $checks): array
    {
        $columns = array_map(static fn (array $row): array => [
            'name'=>$row['COLUMN_NAME'], 'type'=>$row['COLUMN_TYPE'], 'nullable'=>$row['IS_NULLABLE'],
            'default'=>in_array($row['COLUMN_DEFAULT'], [null, 'NULL'], true) ? null : (string)$row['COLUMN_DEFAULT'],
            'extra'=>$row['EXTRA'], 'generated'=>$row['IS_GENERATED'],
            'generationExpression'=>$row['GENERATION_EXPRESSION'], 'charset'=>$row['CHARACTER_SET_NAME'],
            'collation'=>$row['COLLATION_NAME'],
        ], $columns);
        $indexes = array_map(static fn (array $row): array => [
            'name'=>$row['INDEX_NAME'], 'nonUnique'=>(int)$row['NON_UNIQUE'],
            'sequence'=>(int)$row['SEQ_IN_INDEX'], 'column'=>$row['COLUMN_NAME'],
            'subPart'=>$row['SUB_PART'] === null ? null : (int)$row['SUB_PART'],
            'collation'=>$row['COLLATION'], 'type'=>$row['INDEX_TYPE'], 'ignored'=>$row['IGNORED'],
        ], $indexes);
        $foreignKeys = array_map(static fn (array $row): array => [
            'name'=>$row['CONSTRAINT_NAME'], 'sequence'=>(int)$row['ORDINAL_POSITION'],
            'column'=>$row['COLUMN_NAME'], 'target'=>$row['REFERENCED_TABLE_NAME'],
            'targetColumn'=>$row['REFERENCED_COLUMN_NAME'], 'update'=>$row['UPDATE_RULE'],
            'delete'=>$row['DELETE_RULE'],
        ], $foreignKeys);
        $checks = array_map([self::class, 'normalizeCheck'], array_column($checks, 'CHECK_CLAUSE'));
        sort($checks, SORT_STRING);
        return compact('columns', 'indexes', 'foreignKeys', 'checks');
    }

    private static function expectedChecks(array $manifest): array
    {
        $checks = array_map([self::class, 'normalizeCheck'], $manifest['checks'] ?? []);
        sort($checks, SORT_STRING);
        return $checks;
    }

    private static function normalizeCheck(string $value): string
    {
        $value = strtolower(str_replace([" ", "\n", "\r", "\t", "\f", "\v", '`'], '', $value));
        while (strlen($value) >= 2 && $value[0] === '(' && $value[strlen($value) - 1] === ')') {
            $depth = 0;
            $whole = true;
            for ($index = 0, $length = strlen($value); $index < $length; $index++) {
                if ($value[$index] === '(') $depth++;
                elseif ($value[$index] === ')') $depth--;
                if ($depth === 0 && $index < $length - 1) { $whole = false; break; }
                if ($depth < 0) { $whole = false; break; }
            }
            if (!$whole || $depth !== 0) break;
            $value = substr($value, 1, -1);
        }
        return $value;
    }

    private static function collation(Connection $db): string
    {
        return (string)$db->createCommand('SELECT @@collation_database')->queryScalar();
    }
}
