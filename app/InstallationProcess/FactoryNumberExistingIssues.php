<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Read-only evidence for already assigned numbers. Never proposes a replacement. */
final class FactoryNumberExistingIssues
{
    public const PRIORITY = ['swap'=>0, 'entrance'=>1, 'house'=>2, 'parameters'=>3, 'missing'=>4, 'unknown'=>5];

    public static function collect(array $objects, array $results, array $sources, array $addresses): array
    {
        $owners = $byNumber = $issues = $opposites = [];
        foreach ($objects as $id => $fm) {
            if (!FactoryNumberTargetValue::isMissing($fm['factoryNumber'])) {
                $owners[trim((string)$fm['factoryNumber'])][] = $id;
            }
        }
        foreach ($sources as $sid => $source) {
            $number = $source['factoryNumber'] ?? '';
            if (isset($owners[$number])) $byNumber[$number][] = $sid;
        }
        foreach ($results as $result) {
            $check = $result['existingNumberCheck'] ?? null;
            if ($check === null || $check === 'matched') continue;
            $id = $result['objectId'];
            $fm = $objects[$id];
            $number = trim((string)$fm['factoryNumber']);
            $ids = $byNumber[$number] ?? [];
            $sid = count($ids) === 1 ? $ids[0] : null;
            $address = $sid === null ? [] : ($addresses[$sid] ?? []);
            $differences = $unknown = [];
            if ($check === 'equipment_review') {
                // The general comparison may be for another lift in this entrance.
                foreach ($result['candidates'] as $candidate) {
                    if ($candidate['surveyId'] !== $sid) continue;
                    foreach (['capacityKg','speedMps','stopsCount'] as $field) {
                        $a = $fm[$field] ?? null;
                        $b = $candidate[$field] ?? null;
                        if ($field === 'stopsCount' && $a === null) continue;
                        if (!is_numeric($a) || !is_numeric($b)) {
                            $unknown[$field] = [$a,$b];
                        } elseif ($a != $b) {
                            $differences[$field] = [$a,$b];
                        }
                    }
                }
            }
            $kind = match ($check) {
                'entrance_conflict' => 'entrance',
                'house_conflict' => 'house',
                'not_in_snapshot' => 'missing',
                'equipment_review' => $differences ? 'parameters' : 'unknown',
                default => 'unknown',
            };
            $issues[$id] = [
                'objectId'=>$id, 'fm'=>$fm, 'kind'=>$kind, 'check'=>$check,
                'sourceEntrance'=>$address['entrance'] ?? null,
                'sourceAddress'=>$address['rawAddress'] ?? null, 'differences'=>$differences, 'unknown'=>$unknown,
            ];
            // Require a single exact observation on each side, not just two mismatches at one house.
            if ($kind !== 'entrance' || $sid === null || count($owners[$number]) !== 1 || count($result['candidates']) !== 1) continue;
            $other = $result['candidates'][0];
            $otherNumber = $other['factoryNumber'] ?? '';
            if (($other['addressMatch'] ?? '') !== 'same_entrance' || ($other['houseReferenceConflict'] ?? false)
                || count($owners[$otherNumber] ?? []) !== 1 || count($byNumber[$otherNumber] ?? []) !== 1
                || ($sources[$sid]['active'] ?? null) !== true || ($sources[$sid]['orderQualified'] ?? null) !== true) continue;
            $opposites[$id] = $owners[$otherNumber][0];
        }
        foreach ($opposites as $id => $peer) {
            if ($id === $peer || ($opposites[$peer] ?? null) !== $id || $objects[$id]['houseId'] !== $objects[$peer]['houseId']) continue;
            $issues[$id]['kind'] = 'swap';
            $issues[$id]['peer'] = array_intersect_key($objects[$peer], array_flip(['objectId','registrationNumber','entrance','factoryNumber']));
        }
        return $issues;
    }
}
