<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class FactoryNumberTargetValue
{
    public static function stopsCount(mixed $value): ?int
    {
        return ObjectDetailsFieldRegistry::validStops($value) ? (int) $value : null;
    }

    public static function stopsRequired(array $object): array
    {
        return [
            'objectId' => $object['objectId'], 'status' => 'stops_required',
            'candidates' => [], 'discrepancies' => [], 'usesUnresolvedCandidates' => false,
            'otherEntranceCandidates' => [], 'otherEntranceCount' => 0,
            'numberMissing' => self::isMissing($object['factoryNumber'] ?? null), 'numberProposal' => null,
        ];
    }

    public static function isMissing(mixed $value): bool
    {
        return $value===null||$value===0||(is_string($value)&&in_array(trim($value),['','0'],true));
    }
}
