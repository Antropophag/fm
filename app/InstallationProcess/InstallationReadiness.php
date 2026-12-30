<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

use FMonitor2\Otiz\NativePremiumNorms;

final class InstallationReadiness
{
    public const REASONS = [
        'stops_required',
        'object_evidence_invalid',
        'capacity_required',
        'cargo_lift_not_allowed',
        'premium_norm_unresolved',
        'shaft_coefficient_unresolved',
        'contract_norm_required',
    ];

    public static function reason(\mysqli $db, string $prefix, int $objectId): ?string
    {
        $row = MariaDbEffectiveObjectDetails::readinessEvidence($db, $prefix, $objectId);
        $snapshot = json_decode($row['payload_json'] ?? '', true);
        $edits = json_decode($row['values_json'] ?? '{}', true);
        $fields = is_array($snapshot['fields'] ?? null) ? $snapshot['fields'] : [];
        $registry = new ObjectDetailsFieldRegistry();
        foreach (['stops', 'weight', 'pitmaterial', 'lift_type'] as $name) {
            if (is_array($edits) && array_key_exists($name, $edits)) {
                $value = $edits[$name];
                $fields[$name] = $registry->snapshot($name, is_scalar($value) ? $value : null, false);
            }
        }

        // Edits can supply missing values, but cannot replace the imported evidence.
        $technical = self::technicalReason($fields);
        if ($technical === 'stops_required') {
            return $technical;
        }
        if (!is_array($edits) || !self::validDetails($snapshot, $row['schema_version'], $objectId)
            || !hash_equals($row['content_sha256'], hash('sha256', $row['payload_json']))) {
            return 'object_evidence_invalid';
        }
        if ($technical !== null) {
            return $technical;
        }
        return MariaDbContractNormFactory::reader($db, $prefix)->find($objectId) === null
            ? 'contract_norm_required' : null;
    }

    public static function technicalReason(array $fields): ?string
    {
        $stops = $fields['stops']['raw'] ?? null;
        if (!ObjectDetailsFieldRegistry::validStops($stops)) {
            return 'stops_required';
        }
        $capacity = $fields['weight']['raw'] ?? null;
        if ((!is_int($capacity) && !is_string($capacity))
            || filter_var($capacity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            return 'capacity_required';
        }
        $lift = $fields['lift_type'] ?? [];
        $type = $lift['display'] ?? $lift['raw'] ?? '';
        if (in_array($lift['raw'] ?? null, [2, '2'], true)
            || (is_string($type) && NativePremiumNorms::liftType(trim($type)) === 'cargo')) {
            return 'cargo_lift_not_allowed';
        }
        $norms = new NativePremiumNorms();
        if ($norms->premiumCents('passenger', (int) $stops, (int) $capacity) === null) {
            return 'premium_norm_unresolved';
        }
        $material = $fields['pitmaterial']['display'] ?? null;
        if (!is_scalar($material) || $norms->shaftBasisPoints((string) $material) === null) {
            return 'shaft_coefficient_unresolved';
        }
        return null;
    }

    public static function message(string $code): string
    {
        return match ($code) {
            'stops_required' => 'Укажите количество остановок в карточке объекта.',
            'object_evidence_invalid' => 'Не удалось проверить исходные данные объекта. Обратитесь к администратору.',
            'capacity_required' => 'Укажите грузоподъёмность лифта в килограммах в карточке объекта.',
            'cargo_lift_not_allowed' => 'Для грузового лифта нельзя выпустить распоряжение и открыть работы по программе ФКР. Проверьте тип лифта в карточке объекта.',
            'premium_norm_unresolved' => 'Для этого количества остановок и грузоподъёмности нет нормы премии пассажирского лифта. Проверьте оба значения в карточке объекта.',
            'shaft_coefficient_unresolved' => 'Не удалось определить коэффициент материала шахты. Проверьте материал шахты в карточке объекта.',
            'contract_norm_required' => 'Укажите договорный норматив монтажа в карточке объекта.',
        };
    }

    public static function validDetails(mixed $snapshot, mixed $schema, int $objectId): bool
    {
        if ($schema !== 'technical-object-detail-v1' || !is_array($snapshot)
            || ($snapshot['schemaVersion'] ?? null) !== $schema
            || ($snapshot['objectId'] ?? null) !== $objectId
            || !is_array($snapshot['fields'] ?? null)) {
            return false;
        }
        foreach ($snapshot['fields'] as $field) {
            if (!is_array($field) || (!array_key_exists('raw', $field) && !array_key_exists('display', $field))) {
                return false;
            }
        }
        return true;
    }
}
