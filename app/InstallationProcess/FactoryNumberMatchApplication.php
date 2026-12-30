<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

/**
 * Side-effect-free advisory matching over caller supplied snapshots.
 */
final class FactoryNumberMatchApplication
{
    public const MATCHING_RULES_VERSION='factory-number-match-runtime-v8';
    public const SYNTAX_RULES_VERSION='factory-local-address-syntax-v1';
    private array $syntaxCache;
    private array $newSyntaxCache=[];
    public function __construct(array $syntaxCache=[],private string $syntaxRulesVersion=self::SYNTAX_RULES_VERSION)
    {
        if(preg_match('/^[A-Za-z0-9_.-]{1,64}$/D',$syntaxRulesVersion)!==1)throw new \InvalidArgumentException('INVALID_SYNTAX_RULES_VERSION');
        $this->syntaxCache=$syntaxCache;
    }
    public function syntaxCache():array{return$this->syntaxCache;}
    public function newSyntaxCache():array{return$this->newSyntaxCache;}
    public function syntaxRulesVersion():string{return$this->syntaxRulesVersion;}
    public function preview(array $input): array
    {
        if (!$this->validInputShape($input)) {
            return $this->invalidResult($input);
        }
        $source = is_array($input['source'] ?? null) ? $input['source'] : [];
        $targets = is_array($input['targets'] ?? null) ? $input['targets'] : [];
        $dictionary = is_array($input['dictionary'] ?? null) ? $input['dictionary'] : [];
        $rows = is_array($source['rows'] ?? null) ? $source['rows'] : [];
        $houses = is_array($targets['houses'] ?? null) ? $targets['houses'] : [];
        $objects = is_array($targets['objects'] ?? null) ? $targets['objects'] : [];

        [$rows, $conflictingSurvey] = $this->deduplicateRows($rows);
        $duplicateUnitObservation = $this->hasDuplicateUnitObservation($rows);
        $ready = $this->envelopeReady($input, $source, $targets, $dictionary)
            && !$conflictingSurvey && !$duplicateUnitObservation
            && $this->uniqueBy($houses, 'id')
            && $this->uniqueBy($objects, 'objectId');

        $houseIndexes = $this->houseIndexes($houses);
        $housesByFias=[];foreach($houses as$h)if(is_string($h['fiasId']??null))$housesByFias[strtolower($h['fiasId'])][]=$h;
        $ambiguousHouseMatches = [];
        $sourceRows = [];
        foreach ($rows as $index => $row) {
            $raw = (string) ($row['rawAddress'] ?? '');
            $blank = preg_match('/^\s*$/uD', $raw) === 1;
            $geography = $blank ? 'unknown' : FactoryNumberMoscowScope::classify($raw);
            $parsed = $blank || $geography === 'outside_moscow' ? null : $this->parseSyntax($raw);
            $correctionMethod = null;
            $staleCorrection = false;
            $surveyId = (string) ($row['surveyId'] ?? '');
            if (isset($input['corrections'][$surveyId]) && is_array($input['corrections'][$surveyId])) {
                $evidence = $input['corrections'][$surveyId];
                $correctedHouse = null;
                foreach ($houses as $house) if (($house['id'] ?? null) === ($evidence['houseId'] ?? null)) $correctedHouse = $house;
                $validEvidence = $correctedHouse !== null
                    && hash_equals(hash('sha256', (string) ($row['rawAddress'] ?? '')), (string) ($evidence['sourceAddressSha256'] ?? ''))
                    && ($evidence['catalogRevision'] ?? null) === ($targets['catalogRevision'] ?? null)
                    && in_array($evidence['method'] ?? null, ['manual_address', 'confirmed_alias'], true)
                    && in_array($evidence['entranceKind'] ?? null, ['entrance', 'lift'], true)
                    && is_string($evidence['entrance'] ?? null) && $evidence['entrance'] !== '';
                if ($validEvidence) {
                    $parsed = [
                        'region' => $correctedHouse['region'], 'city' => $correctedHouse['city'],
                        'street' => $correctedHouse['street'], 'streetType' => $correctedHouse['streetType'] ?? 'ул',
                        'house' => $correctedHouse['house'], 'houseType' => $correctedHouse['houseType'] ?? 'д',
                        'corpus' => $correctedHouse['corpus'], 'building' => $correctedHouse['building'],
                        'entrance' => $evidence['entrance'], 'entranceKind' => $evidence['entranceKind'], 'complete' => true,
                    ];
                    $correctionMethod = $evidence['method'];
                } else {
                    $staleCorrection = true;
                }
            }
            $erpHouse=null;$houseConflict=false;
            if($correctionMethod===null&&!$staleCorrection&&$geography!=='outside_moscow'){
                $erpHouse=$this->erpHouseEvidence($row,$source,$housesByFias);
                if($erpHouse!==null&&$parsed!==null){
                    $textHouses=$this->matchingHouses($parsed,$houseIndexes['exact']);
                    if(count($textHouses)===1&&strtolower($textHouses[0]['fiasId'])!==strtolower($erpHouse['fiasId'])){$erpHouse=null;$houseConflict=true;}
                    elseif($erpHouse!==null)foreach(['house','corpus','building']as$field)if(($parsed[$field]??null)!==null&&($erpHouse[$field]??null)!==null&&$this->addressKey($field,$parsed[$field])!==$this->addressKey($field,$erpHouse[$field]))$houseConflict=true;
                }
                if($erpHouse!==null){
                    $unit=$parsed??$this->unitFromRaw((string)($row['rawAddress']??''));
                    $parsed=array_replace($erpHouse,['entrance'=>$unit['entrance']??null,'entranceKind'=>$unit['entranceKind']??null,'equipmentUncertain'=>$unit['equipmentUncertain']??false,'complete'=>true]);
                    $correctionMethod='erp_order_delivery_house';
                }
            }
            $matchingHouses = $staleCorrection || $parsed === null ? [] : ($erpHouse!==null?[$erpHouse]:$this->matchingHouses($parsed, $houseIndexes['exact']));
            // An empty string has nothing to parse. A correction or delivery house can still recover it.
            $addressStatus = $blank || $geography === 'outside_moscow' ? 'no_target' : 'unparsed';
            $houseId = null;
            $method = null;
            if ($staleCorrection) {
                $addressStatus = 'stale_correction';
            } elseif ($parsed !== null && !$parsed['complete']) {
                $addressStatus = 'address_review_required';
            } elseif ($parsed !== null && count($matchingHouses) > 1) {
                $addressStatus = 'ambiguous_house';
                $ambiguousHouseMatches[$index] = array_unique(array_column($matchingHouses, 'id'));
            } elseif ($parsed !== null && count($matchingHouses) === 1) {
                $addressStatus = $parsed['entranceKind'] === 'entrance' ? 'matched' : 'address_review_required';
                $houseId = $matchingHouses[0]['id'];
                $method = $parsed['entranceKind'] === 'entrance' ? ($correctionMethod ?? 'local_exact') : $correctionMethod;
            } elseif ($parsed !== null) {
                $addressStatus = $this->hasBaseHouseMatch($parsed, $houseIndexes['base']) ? 'address_review_required' : 'no_target';
            }
            if($houseConflict)$addressStatus='address_review_required';
            $sourceRows[$index] = [
                'surveyId' => $row['surveyId'] ?? null,
                'addressStatus' => $addressStatus,
                'houseReferenceConflict' => $houseConflict,
                'scopeStatus' => $correctionMethod !== null ? 'moscow' : $geography,
                'houseId' => $houseId,
                'entrance' => $parsed['entrance'] ?? null,
                'entranceKind' => $parsed['entranceKind'] ?? null,
                'method' => $method,
                'rawAddress' => $row['rawAddress'] ?? null,
                'components' => $parsed === null ? [] : array_intersect_key($parsed, array_flip([
                    'region', 'city', 'street', 'streetType', 'house', 'houseType', 'corpus', 'building',
                ])),
            ];
            if ($houseId !== null && $parsed['entranceKind'] === 'entrance' && !($parsed['equipmentUncertain'] ?? false)) {
                $entranceKey = $this->entranceKey($parsed['entrance']);
                if ($entranceKey !== null) {
                    $sourceRows[$index]['entranceKey'] = $entranceKey;
                }
            }
        }

        $unitNumbers = [];
        $numberUnits = [];
        $linked = [];
        $targetCounts = $orderCounts = $addressConflicts = [];
        foreach ($objects as $objectIndex => $object) {
            $key = $this->entranceKey($object['entrance']);
            $house = serialize($object['houseId']);
            if ($key !== null) $targetCounts[$house][$key] = 1 + ($targetCounts[$house][$key] ?? 0);
            $stops = FactoryNumberTargetValue::stopsCount($object['stopsCount']);
            if ($object['stopsCount'] !== $stops) {
                $objects[$objectIndex]['stopsCount'] = $stops;
            }
            if (!FactoryNumberTargetValue::isMissing($object['factoryNumber'])) {
                $linked[trim((string) $object['factoryNumber'])] = [];
            }
        }
        foreach ($rows as $rowIndex => $row) {
            $unit = $row['unitId'] ?? null;
            $number = $row['factoryNumber'] ?? null;
            if (is_string($number) && isset($linked[$number])) {
                $linked[$number][] = $rowIndex;
            }
            if (is_string($unit) && $unit !== '' && is_string($number) && $number !== '' && $number !== '0') {
                $unitNumbers[$unit][$number] = true;
                $numberUnits[$number][$unit] = true;
            }
        }

        $withdrawnSurveys=[];foreach($rows as$r)if(($r['active']??null)===false)$withdrawnSurveys[(string)($r['surveyId']??'')]=true;
        $rowsByHouse = [];
        $rowsByEntrance = [];
        $unknownByHouse = [];
        $identityConflictByHouse = [];
        $broadUnknownCandidates = [];
        foreach ($sourceRows as $rowIndex => $sourceRow) {
            $row = $rows[$rowIndex];
            $qualified = $row['active'] === true && $row['orderQualified'] === true;
            $conflict = $qualified && FactoryNumberAssignmentEvidence::addressConflict($row);
            // A disputed order can also belong to the delivery entrance. Veto that
            // group without transferring the survey or turning it into another order.
            if ($conflict && is_string($row['orderAddress'] ?? null)) {
                $delivery = $this->parseSyntax($row['orderAddress']);
                if ($delivery !== null) {
                    $deliveryKey = $delivery['entranceKind'] === 'entrance' ? $this->entranceKey($delivery['entrance']) : null;
                    foreach ($this->matchingHouses($delivery, $houseIndexes['exact']) as $house) {
                        $addressConflicts[serialize($house['id'])][$deliveryKey ?? '*'] = true;
                    }
                }
            }
            $houseIds = $sourceRow['houseId'] !== null ? [$sourceRow['houseId']] : ($ambiguousHouseMatches[$rowIndex] ?? []);
            if ($houseIds === []) {
                if ($row['active'] !== false && $sourceRow['addressStatus'] !== 'no_target') {
                    $broadUnknownCandidates[] = $this->candidate($row, $source, $dictionary);
                }
                continue;
            }
            $unit = $row['unitId'] ?? null;
            $number = $row['factoryNumber'] ?? null;
            foreach ($houseIds as $houseId) {
                // Preserve strict house identity even for numeric strings used as PHP array keys.
                $houseKey = serialize($houseId);
                $rowsByHouse[$houseKey][] = $rowIndex;
                if (isset($sourceRow['entranceKey'])) {
                    $key = $sourceRow['entranceKey'];
                    $rowsByEntrance[$houseKey][$key][] = $rowIndex;
                    if ($qualified) {
                        if ($conflict) {
                            $addressConflicts[$houseKey][$key] = true;
                        }
                        if ($sourceRow['addressStatus'] === 'matched' && !$sourceRow['houseReferenceConflict']) {
                            $orderCounts[$houseKey][$key] = 1 + ($orderCounts[$houseKey][$key] ?? 0);
                        }
                    }
                } else {
                    $unknownByHouse[$houseKey][] = $rowIndex;
                }
                // The identity guard is house-wide, even when the conflicting rows are not materialized.
                if ((is_string($unit) && count($unitNumbers[$unit] ?? []) > 1)
                    || (is_string($number) && count($numberUnits[$number] ?? []) > 1)) {
                    $identityConflictByHouse[$houseKey] = true;
                }
            }
        }
        usort($broadUnknownCandidates, static fn (array $a, array $b): int => [(string) $a['unitId'], (string) $a['surveyId']] <=> [(string) $b['unitId'], (string) $b['surveyId']]);

        $matrix = [];
        $sourceDegree = [];
        $possibleOwnerWithoutStops = [];
        foreach ($objects as $objectIndex => $object) {
            $houseKey = serialize($object['houseId']);
            $entranceKey = $this->entranceKey($object['entrance']);
            $rowIndexes = $entranceKey === null
                ? ($rowsByHouse[$houseKey] ?? [])
                : array_merge($rowsByEntrance[$houseKey][$entranceKey] ?? [], $unknownByHouse[$houseKey] ?? []);
            foreach ($rowIndexes as $rowIndex) {
                $sourceRow = $sourceRows[$rowIndex];
                $exact = $entranceKey !== null && isset($sourceRow['entranceKey']);
                $candidate = $this->candidate($rows[$rowIndex], $source, $dictionary);
                $candidate['addressMatch'] = $exact ? 'same_entrance' : 'entrance_unknown';
                $candidate['rawAddress'] = $sourceRow['rawAddress'];
                $candidate['entrance'] = $sourceRow['entrance'];
                $candidate['entranceKind'] = $sourceRow['entranceKind'];
                $candidate['houseReferenceConflict'] = $sourceRow['houseReferenceConflict'];
                $edge = match (true) {
                    $candidate['_active'] === false => 'contradicted',
                    !$exact || $candidate['houseReferenceConflict'] => 'possible_unknown',
                    default => $this->equipmentEdge($object, $candidate),
                };
                // A lift without stops cannot receive a proposal, but can still own the ERP row.
                if ($edge !== 'contradicted') {
                    $sourceDegree[$rowIndex] = ($sourceDegree[$rowIndex] ?? 0) + 1;
                    if ($object['stopsCount'] === null) $possibleOwnerWithoutStops[$rowIndex] = true;
                }
                if ($object['stopsCount'] !== null) {
                    $matrix[$objectIndex][$rowIndex] = ['candidate' => $candidate, 'edge' => $edge];
                }
            }
        }

        $results = [];
        foreach ($objects as $objectIndex => $object) {
            if ($object['stopsCount'] === null) {
                $results[] = FactoryNumberTargetValue::stopsRequired($object);
                continue;
            }
            $entries = $matrix[$objectIndex] ?? [];
            $selectedIndex = null;
            $candidates = array_column($entries, 'candidate');
            usort($candidates, static fn (array $a, array $b): int => [(string) $a['unitId'], (string) $a['surveyId']] <=> [(string) $b['unitId'], (string) $b['surveyId']]);
            $houseKey = serialize($object['houseId']);
            $otherEntranceCount = count($rowsByHouse[$houseKey] ?? []) - count($entries);
            $result = [
                'objectId' => $object['objectId'],
                'status' => $otherEntranceCount > 0 ? 'entrance_conflict' : 'no_candidate',
                'candidates' => $candidates, 'discrepancies' => [],
                'otherEntranceCandidates' => [], 'otherEntranceCount' => $otherEntranceCount,
            ];
            if ($otherEntranceCount > 0) {
                $result['entranceKey'] = $this->entranceKey($object['entrance']);
            }
            if (isset($identityConflictByHouse[$houseKey])) {
                $result['status'] = 'source_identity_conflict';
            } elseif ($entries !== []) {
                $possible = array_filter($entries, static fn (array $entry): bool => $entry['edge'] !== 'contradicted');
                $proven = array_filter($entries, static fn (array $entry): bool => $entry['edge'] === 'proven');
                if (count($possible) === 1 && count($proven) === 1) {
                    $rowIndex = array_key_first($proven);
                    if (($sourceDegree[$rowIndex] ?? 0) === 1) {
                        $selectedIndex = $rowIndex;
                    }
                }
                $solePossibleIndex = count($possible) === 1 ? array_key_first($possible) : null;
                if ($selectedIndex === null && (count($possible) > 1
                    || ($solePossibleIndex !== null && ($sourceDegree[$solePossibleIndex] ?? 0) > 1))) {
                    $result['status'] = 'ambiguous_equipment';
                    $result['reasonCode'] = $this->hasUnknownCandidate($candidates) ? 'unresolved_competitor' : 'indistinguishable_equipment';
                    goto result_ready;
                }
                // Exact rows precede unknown rows in the index lookup; fallback is diagnostic only.
                $chosenIndex = $selectedIndex ?? $solePossibleIndex ?? array_key_first($entries);
                $candidate = $entries[$chosenIndex]['candidate'];
                $result['discrepancies'] = $this->discrepancies($object, $candidate);
                $result['status'] = $this->singleStatus($candidate, $result['discrepancies']);
                if ($selectedIndex !== null && $result['status'] === 'qualified_unique') {
                    $result['qualifiedUnitId'] = $candidate['unitId'];
                } elseif ($selectedIndex === null && $result['status'] === 'qualified_unique') {
                    $result['status'] = 'parameter_conflict';
                }
                if ($result['status'] === 'qualified_unique' && (!$ready || !$this->targetCanQualify($targets, $dictionary, $input))) {
                    $result['status'] = 'source_not_ready';
                }
            }
            result_ready:
            $result['usesUnresolvedCandidates']=count(array_filter($entries,static fn(array$entry):bool=>$entry['edge']==='possible_unknown'))>0;
            foreach ($result['candidates'] as &$publicCandidate) {
                unset($publicCandidate['_active'], $publicCandidate['_orderQualified']);
            }
            unset($publicCandidate);
            $result['numberMissing']=FactoryNumberTargetValue::isMissing($object['factoryNumber']??null);
            $result['numberProposal']=null;
            $key = $this->entranceKey($object['entrance']);
            $groupReason = match (true) {
                $key === null => 'entrance_unknown',
                isset($addressConflicts[$houseKey][$key]) || isset($addressConflicts[$houseKey]['*']) => 'order_address_conflict',
                ($targetCounts[$houseKey][$key] ?? 0) !== ($orderCounts[$houseKey][$key] ?? 0) => 'entrance_count_mismatch',
                default => null,
            };
            if(!$result['numberMissing']){
                $result['status']='target_already_filled';
                // Verify the exact stored number, independently of candidates for the entrance.
                $indices = $linked[trim((string) $object['factoryNumber'])];
                $index = count($indices) === 1 ? $indices[0] : null;
                $result['existingNumberCheck'] = match (true) {
                    !$ready => 'source_not_ready',
                    !$indices => 'not_in_snapshot',
                    $index === null => 'ambiguous_number',
                    $sourceRows[$index]['houseReferenceConflict'] => 'address_reference_conflict',
                    $sourceRows[$index]['houseId'] === null || $object['houseId'] === null => 'house_unknown',
                    $sourceRows[$index]['houseId'] !== $object['houseId'] => 'house_conflict',
                    !isset($sourceRows[$index]['entranceKey']) || $this->entranceKey($object['entrance']) === null => 'entrance_unknown',
                    !isset($entries[$index]) => 'entrance_conflict',
                    !$rows[$index]['active'] || !$rows[$index]['orderQualified'] => 'order_not_qualified',
                    $entries[$index]['edge'] !== 'proven' || isset($identityConflictByHouse[$houseKey]) => 'equipment_review',
                    $groupReason !== null => $groupReason,
                    $selectedIndex !== $index => 'ambiguous_equipment',
                    default => FactoryNumberAssignmentEvidence::dateReason($object, $rows[$index]) ?? 'matched',
                };
                unset($result['qualifiedUnitId']);
            }elseif(count($result['candidates'])===1 && !isset($possibleOwnerWithoutStops[array_key_first($entries)])){
                $proposal=$result['candidates'][0];
                if(!isset($withdrawnSurveys[(string)$proposal['surveyId']])&&!($proposal['houseReferenceConflict']??false)&&($proposal['addressMatch']??null)==='same_entrance'&&is_string($proposal['factoryNumber'])&&preg_match('/^[0-9]+\.[0-9]{2}$/D',$proposal['factoryNumber'])){
                    $result['numberProposal']=['factoryNumber'=>$proposal['factoryNumber'],'surveyId'=>$proposal['surveyId'],'status'=>'review'];
                }
            }
            if(count(array_filter($result['candidates'],static fn($c)=>$c['houseReferenceConflict']??false))>0){$result['status']='address_reference_conflict';unset($result['qualifiedUnitId']);$result['numberProposal']=null;}
            // Do not filter the candidate matrix by dates, occupancy or group size:
            // removing a possible competitor could make a different pair appear unique.
            if ($result['numberMissing'] && $result['numberProposal'] !== null
                && ($groupReason !== null || isset($linked[$result['numberProposal']['factoryNumber']])
                    || FactoryNumberAssignmentEvidence::dateReason($object, $rows[array_key_first($entries)]) !== null)) {
                $result['numberProposal'] = null;
            }
            if ($result['numberMissing'] && $result['status'] === 'qualified_unique') {
                $chosen = $rows[$selectedIndex];
                $reason = $groupReason ?? FactoryNumberAssignmentEvidence::dateReason($object, $chosen);
                if (isset($linked[$chosen['factoryNumber']])) $reason = 'number_in_use';
                if ($reason !== null) {
                    $result['status'] = $reason;
                    $result['numberProposal'] = null;
                    unset($result['qualifiedUnitId']);
                }
            }
            $results[] = $result;
        }

        usort($sourceRows, fn (array $a, array $b): int => (string) $a['surveyId'] <=> (string) $b['surveyId']);
        usort($results, static function (array $a, array $b): int {
            $ordinary = static fn (array $x): int => $x['status'] === 'qualified_unique' ? 1 : 0;
            return [$ordinary($a), $a['objectId']] <=> [$ordinary($b), $b['objectId']];
        });

        foreach ($broadUnknownCandidates as &$publicUnknown) unset($publicUnknown['_active'], $publicUnknown['_orderQualified']);
        unset($publicUnknown);
        return [
            'sourceStatus' => $ready ? 'ready' : 'source_not_ready',
            'inputVersions' => [
                'snapshotId' => $source['snapshotId'] ?? null,
                'scopeVersion' => $source['scopeVersion'] ?? null,
                'catalogRevision' => $targets['catalogRevision'] ?? null,
                'dictionaryRevision' => $dictionary['revision'] ?? null,
                'policyVersion' => $input['policyVersion'] ?? null,
            ],
            'sourceRows' => $sourceRows,
            'objects' => $results,
            'unresolvedCandidates' => $broadUnknownCandidates,
            'paidRequests' => 0,
        ];
    }

    private function envelopeReady(array $input, array $source, array $targets, array $dictionary): bool
    {
        foreach ([[$source, 'snapshotId'], [$source, 'scopeVersion'], [$targets, 'catalogRevision'], [$dictionary, 'revision']] as [$owner, $key]) {
            if (!is_string($owner[$key] ?? null) || $owner[$key] === '') {
                return false;
            }
        }
        if (($input['policyVersion'] ?? null) !== 2 || ($source['complete'] ?? null) !== true
            || ($source['qualified'] ?? null) !== true || ($targets['complete'] ?? null) !== true
            || ($dictionary['qualified'] ?? null) !== true) {
            return false;
        }
        $now = $this->instant($input['now'] ?? null);
        $observed = $this->instant($source['observedAt'] ?? null);
        return $now !== null && $observed !== null && $observed <= $now && ($now - $observed) <= 86400;
    }

    private function validInputShape(array $input): bool
    {
        foreach (['source', 'targets', 'dictionary', 'corrections'] as $key) {
            if (!array_key_exists($key, $input) || !is_array($input[$key])) {
                return false;
            }
        }
        $source = $input['source'];
        $targets = $input['targets'];
        $dictionary = $input['dictionary'];
        foreach ([[$source, 'rows'], [$targets, 'houses'], [$targets, 'objects']] as [$owner, $key]) {
            if (!isset($owner[$key]) || !is_array($owner[$key]) || !array_is_list($owner[$key])) {
                return false;
            }
            foreach ($owner[$key] as $entry) {
                if (!is_array($entry)) {
                    return false;
                }
            }
        }
        foreach (['capacity', 'speed', 'stops'] as $key) {
            if (!isset($dictionary[$key]) || !is_array($dictionary[$key])) {
                return false;
            }
        }
        foreach ($targets['houses'] as $house) {
            foreach (['id', 'fiasId', 'provenance', 'region', 'city', 'street', 'house', 'corpus', 'building'] as $key) {
                if (!array_key_exists($key, $house) || !$this->scalarOrNull($house[$key])) {
                    return false;
                }
            }
            foreach (['streetType', 'houseType', 'area', 'settlement'] as $key) {
                if (array_key_exists($key, $house) && !$this->scalarOrNull($house[$key])) {
                    return false;
                }
            }
        }
        foreach ($targets['objects'] as $object) {
            foreach (['objectId', 'houseId', 'program', 'entrance', 'capacityKg', 'speedMps', 'stopsCount', 'factoryNumber'] as $key) {
                if (!array_key_exists($key, $object) || !$this->scalarOrNull($object[$key])) {
                    return false;
                }
            }
        }
        foreach ($source['rows'] as $row) {
            foreach (['surveyId', 'rawAddress', 'active', 'orderQualified'] as $key) {
                if (!array_key_exists($key, $row) || !$this->scalarOrNull($row[$key])) {
                    return false;
                }
            }
            foreach (['orderId', 'unitId', 'factoryNumber', 'capacityRef', 'speedRef', 'stopsRef'] as $key) {
                if (array_key_exists($key, $row) && !$this->scalarOrNull($row[$key])) {
                    return false;
                }
            }
        }
        return true;
    }

    private function scalarOrNull(mixed $value): bool
    {
        return $value === null || is_scalar($value);
    }

    private function invalidResult(array $input): array
    {
        $source = is_array($input['source'] ?? null) ? $input['source'] : [];
        $targets = is_array($input['targets'] ?? null) ? $input['targets'] : [];
        $dictionary = is_array($input['dictionary'] ?? null) ? $input['dictionary'] : [];
        return [
            'sourceStatus' => 'source_not_ready',
            'inputVersions' => [
                'snapshotId' => is_scalar($source['snapshotId'] ?? null) ? $source['snapshotId'] : null,
                'scopeVersion' => is_scalar($source['scopeVersion'] ?? null) ? $source['scopeVersion'] : null,
                'catalogRevision' => is_scalar($targets['catalogRevision'] ?? null) ? $targets['catalogRevision'] : null,
                'dictionaryRevision' => is_scalar($dictionary['revision'] ?? null) ? $dictionary['revision'] : null,
                'policyVersion' => is_scalar($input['policyVersion'] ?? null) ? $input['policyVersion'] : null,
            ],
            'sourceRows' => [],
            'objects' => [],
            'paidRequests' => 0,
        ];
    }

    private function hasDuplicateUnitObservation(array $rows): bool
    {
        $surveysByUnit = [];
        foreach ($rows as $row) {
            $unit = $row['unitId'] ?? null;
            $survey = $row['surveyId'] ?? null;
            if (!is_string($unit) || $unit === '' || !is_string($survey) || $survey === '') {
                continue;
            }
            $surveysByUnit[$unit][$survey] = true;
            if (count($surveysByUnit[$unit]) > 1) {
                return true;
            }
        }
        return false;
    }

    private function instant(mixed $value): ?float
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z$/D', $value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat(str_contains($value,'.')?'!Y-m-d\TH:i:s.u\Z':'!Y-m-d\TH:i:s\Z', $value, new \DateTimeZone('UTC'));
        $errors = \DateTimeImmutable::getLastErrors();
        return $date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) ? (float)$date->format('U.u') : null;
    }

    private function uniqueBy(array $rows, string $key): bool
    {
        $seen = [];
        foreach ($rows as $row) {
            $value = is_array($row) ? $row[$key] ?? null : null;
            if ($value === null || isset($seen[(string) $value])) {
                return false;
            }
            $seen[(string) $value] = true;
        }
        return true;
    }

    private function deduplicateRows(array $rows): array
    {
        $exact = [];
        $surveyPayload = [];
        $result = [];
        $conflict = false;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                $conflict = true;
                continue;
            }
            $encoded = serialize($row);$digest=hash('sha256',$encoded,true);
            foreach($exact[$digest]??[]as$known)if($known===$row)continue 2;
            $exact[$digest][]=$row;
            $survey = (string) ($row['surveyId'] ?? '');
            $surveyDigest=hash('sha256',$survey,true);
            if ($survey === '') {
                $conflict = true;
            }
            foreach($surveyPayload[$surveyDigest]??[]as$known)if($known['survey']===$survey&&$known['row']!==$row)$conflict=true;
            $surveyPayload[$surveyDigest][]=['survey'=>$survey,'row'=>$row];
            $result[] = $row;
        }
        return [$result, $conflict];
    }

    private function erpHouseEvidence(array $row,array $source,array $housesByFias):?array
    {
        $e=$row['houseEvidence']??null;
        if(!is_array($e)||($e['kind']??null)!=='erp_order_delivery_house_v1'||!FactoryNumberSnapshotPreparation::uuid($e['houseFiasId']??null)
            ||($e['snapshotId']??null)!==($source['snapshotId']??null)||($e['factoryNumber']??null)!==($row['factoryNumber']??null)
            ||($e['rawAddressSha256']??null)!==hash('sha256',(string)($row['rawAddress']??''))||!is_array($e['orders']??null)||$e['orders']===[])return null;
        foreach($e['orders']as$order)if(!is_array($order)||!FactoryNumberSnapshotPreparation::sourceId($order['orderId']??null)
            ||strtolower((string)($order['houseFiasId']??''))!==strtolower($e['houseFiasId'])||!is_string($order['payloadSha256']??null)||preg_match('/^[0-9a-f]{64}$/D',$order['payloadSha256'])!==1)return null;
        $houses=$housesByFias[strtolower($e['houseFiasId'])]??[];
        return count($houses)===1&&!empty($houses[0]['provenance'])?$houses[0]:null;
    }

    private function unitFromRaw(string $raw):array
    {
        preg_match_all('/(?:^|[,;]\s*|\s+)(?:подъезд|п-д|под\.?|п\.?|лифт|лф|л\.?)\s*(?:№\s*)?[0-9]/ui',$raw,$markers);
        if(count($markers[0])!==1||!preg_match('/(?:^|[,;]\s*|\s+)(подъезд|п-д|под\.?|п\.?|лифт|лф|л\.?)\s*(?:№\s*)?([0-9]+(?:[.,][0-9]+)?[а-яё]?)\s*$/ui',$raw,$unit))return ['entrance'=>null,'entranceKind'=>null,'equipmentUncertain'=>true];
        $matches=[$unit];
        $m=$matches[0];$kind=preg_match('/^(?:лифт|лф|л\.?)$/ui',$m[1])?'lift':'entrance';
        if($kind==='entrance'&&preg_match('/^[0-9]+[а-яё]?$/ui',$m[2])!==1)return ['entrance'=>null,'entranceKind'=>null,'equipmentUncertain'=>true];
        return ['entrance'=>$this->fold($m[2]),'entranceKind'=>$kind,'equipmentUncertain'=>preg_match('/секц/ui',$raw)===1];
    }

    private function parseAddress(string $raw): ?array
    {
        $text = trim($raw);
        if ($text === '') {
            return null;
        }
        $text=preg_replace('/\s+(?=(?:корпус|корп\.?|к\.?|строение|стр\.?|с\.?|подъезд|п-д|лифт|лф|л\.?)\s*\d)/ui', ', ', $text);
        $parts = array_map('trim', explode(',', $text));
        $partCount = count($parts);
        if ($partCount >= 2 && preg_match('/^(?:лифт|лф|л\.?)\s*(?:№\s*)?([0-9]+)$/ui', $parts[$partCount - 2], $liftPrefix)
            && preg_match('/^[0-9]+[а-яё]?$/ui', $parts[$partCount - 1])) {
            $parts[$partCount - 2] = $parts[$partCount - 2] . ',' . $parts[$partCount - 1];
            array_pop($parts);
        }
        $parsed = ['region' => null, 'city' => null, 'street' => null, 'streetType' => null,
            'house' => null, 'houseType' => null, 'corpus' => null, 'building' => null,
            'entrance' => null, 'entranceKind' => null, 'complete' => false];
        $streetTypes = [
            'ул' => 'ул', 'улица' => 'ул', 'просп' => 'проспект', 'пр-кт' => 'проспект', 'проспект' => 'проспект',
            'ш' => 'шоссе', 'шоссе' => 'шоссе', 'пер' => 'переулок', 'переулок' => 'переулок',
            'проезд' => 'проезд', 'пр-д' => 'проезд', 'наб' => 'набережная', 'набережная' => 'набережная',
            'пл' => 'площадь', 'площадь' => 'площадь', 'аллея' => 'аллея', 'тупик' => 'тупик',
            'линия' => 'линия', 'бул' => 'бульвар', 'б-р' => 'бульвар', 'бульвар' => 'бульвар',
        ];
        foreach ($parts as $part) {
            $folded = $this->fold($part);
            if ($folded === '' || preg_match('/^\d{6}$/D', $folded)
                || in_array($folded, ['россия', 'российская федерация', 'рф'], true)) {
                continue;
            }
            // Municipal districts do not change a fully specified street/house within Moscow.
            if (preg_match('/^(?:вн\.\s*тер\.\s*г\.\s*муниципальный округ|внутригородское муниципальное образование)\s+[\p{L} .-]+$/ui', $part)) {
                continue;
            }
            if($this->fold((string)$parsed['city'])==='москва'&&preg_match('/^(?:район|р-н)\s+[\p{L} .-]+$/ui',$part))continue;
            if (preg_match('/^(.+?)\s+обл\.?$/ui', $part, $match)) {
                if ($parsed['region'] !== null) {
                    return null;
                }
                $parsed['region'] = 'обл:' . $this->fold($match[1]);
                continue;
            }
            if (preg_match('/^(?:(?:г|город)\.\s*|г\s+|город\s+)(.+)$/ui', $part, $match)
                || preg_match('/^(.+?)\s+г\.?$/ui', $part, $match)) {
                if ($parsed['city'] !== null) {
                    return null;
                }
                $parsed['city'] = trim($match[1]);
                continue;
            }
            if (preg_match('/^(?:д\.?|дом|владение|вл\.?)\s*([\p{L}\p{N}]+(?:[\/-][\p{L}\p{N}]+)*)$/ui', $part, $match)) {
                if ($parsed['house'] !== null) {
                    return null;
                }
                $parsed['house'] = $this->fold($match[1]);
                $parsed['houseType'] = preg_match('/^(?:владение|вл)/ui', $part) ? 'владение' : 'д';
                continue;
            }
            if (preg_match('/^(?:корпус|корп\.?|к\.?)\s*([\p{L}\p{N}\/-]+)$/ui', $part, $match)) {
                if ($parsed['corpus'] !== null) {
                    return null;
                }
                $parsed['corpus'] = $this->fold($match[1]);
                continue;
            }
            if (preg_match('/^(?:строение|стр\.?|с\.?)\s*([\p{L}\p{N}\/-]+)$/ui', $part, $match)) {
                if ($parsed['building'] !== null) {
                    return null;
                }
                $parsed['building'] = $this->fold($match[1]);
                continue;
            }
            if (preg_match('/^(?:подъезд|п-д|под\.?|п\.?)\s*(?:№\s*)?([0-9]+[а-яё]?)$/ui', $part, $match)) {
                if ($parsed['entrance'] !== null) {
                    return null;
                }
                $parsed['entrance'] = $this->fold($match[1]);
                $parsed['entranceKind'] = 'entrance';
                continue;
            }
            if (preg_match('/^(?:лифт|лф|л\.?)\s*(?:№\s*)?([0-9]+(?:[.,][0-9]+)?[а-яё]?)$/ui', $part, $match)) {
                if ($parsed['entrance'] !== null) {
                    return null;
                }
                $parsed['entrance'] = $this->fold($match[1]);
                $parsed['entranceKind'] = 'lift';
                continue;
            }
            if(preg_match('/^(?:секция|секц\.?)\s*\d+(?:[-,]\d+)*$/ui',$part)){
                $parsed['equipmentUncertain']=true;
                continue;
            }
            $streetMatched = false;
            foreach ($streetTypes as $marker => $canonical) {
                $quoted = preg_quote($marker, '/');
                if (preg_match('/^(?:' . $quoted . '\.\s*|' . $quoted . '\s+)(.+)$/ui', $part, $match)
                    || preg_match('/^(.+?)\s+' . $quoted . '\.?$/ui', $part, $match)) {
                    if ($parsed['street'] !== null || trim($match[1]) === '') {
                        return null;
                    }
                    $parsed['street'] = trim($match[1]);
                    $parsed['streetType'] = $canonical;
                    $streetMatched = true;
                    break;
                }
            }
            if ($streetMatched) {
                continue;
            }
            if ($parsed['city'] === null && $parsed['street'] === null && preg_match('/^[\p{L} .-]+$/u', $part)) {
                $parsed['city'] = trim($part);
                continue;
            }
            return null;
        }
        foreach (['city', 'street', 'streetType', 'house', 'houseType'] as $required) {
            if ($parsed[$required] === null) {
                return null;
            }
        }
        if ($parsed['region'] !== null && $this->fold($parsed['city']) === 'москва') {
            return null;
        }
        if ($parsed['region'] === null) {
            $parsed['region'] = $this->fold($parsed['city']) === 'москва' ? '77' : 'city:' . $this->fold($parsed['city']);
        }
        $parsed['complete'] = true;
        return $parsed;
    }
    private function parseSyntax(string$raw):?array
    {
        $key=hash('sha256',$this->syntaxRulesVersion."\0".$raw);if(array_key_exists($key,$this->syntaxCache)){$value=$this->syntaxCache[$key];if($value!==null&&!is_array($value))throw new \InvalidArgumentException('INVALID_SYNTAX_CACHE');return$value;}
        $value=$this->parseAddress($raw);$this->syntaxCache[$key]=$value;$this->newSyntaxCache[$key]=['rawAddressSha256'=>hash('sha256',$raw),'parsed'=>$value];return$value;
    }

    private function addressKey(string $field, mixed $value): string
    {
        $key=$this->fold((string)($value??''));
        if($field==='region'&&in_array($key,['77','москва','г москва','г. москва','город москва'],true))return '77';
        if($field==='street'){
            $key=str_replace('ё','е',$key);
            $key=preg_replace('/\s+/u',' ',$key);
            if(preg_match('/^(.+?)\s+(\d+-(?:я|й|е))$/u',$key,$m))$key=$m[2].' '.$m[1];
            if(preg_match('/^(.+?)\s+(академика|маршала|адмирала|генерала|космонавта)$/u',$key,$m))$key=$m[2].' '.$m[1];
            $aliases=['б.'=>'больш','бол.'=>'больш','большая'=>'больш','большой'=>'больш','большое'=>'больш','м.'=>'мал','мал.'=>'мал','малая'=>'мал','малый'=>'мал','малое'=>'мал','ср.'=>'средн','средняя'=>'средн','средний'=>'средн','стар.'=>'стар','старая'=>'стар','старый'=>'стар','нов.'=>'нов','новая'=>'нов','новый'=>'нов'];
            $parts=explode(' ',$key);$parts=array_map(static fn($v)=>$aliases[$v]??$v,$parts);
            if(in_array($parts[count($parts)-1],array_values($aliases),true))array_unshift($parts,array_pop($parts));
            $key=implode(' ',$parts);
        }
        if($field==='houseType'&&in_array($key,['дом','д.','д'],true))return 'д';
        if($field==='streetType')return match(rtrim($key,'.')){
            'улица','ул'=>'ул','пр-кт','просп','проспект'=>'проспект',
            'пер','переулок'=>'переулок','ш','шоссе'=>'шоссе','б-р','бул','бульвар'=>'бульвар',
            'наб','набережная'=>'набережная','пр-д','проезд'=>'проезд','туп','тупик'=>'тупик',
            'пл','площадь'=>'площадь',default=>$key,
        };
        return $key;
    }

    private function houseKey(array $address, bool $base=false): string
    {
        $fields=$base?['region','city','street','streetType','house']:['region','city','street','streetType','house','houseType','corpus','building'];
        $values=[];
        foreach($fields as$field)$values[]=$this->addressKey($field,$address[$field]??match($field){'streetType'=>'ул','houseType'=>'д',default=>null});
        return json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }

    private function houseIndexes(array $houses): array
    {
        $indexes=['exact'=>[],'base'=>[]];
        foreach($houses as$house){
            if(!is_array($house))continue;
            $indexes['base'][$this->houseKey($house,true)]=true;
            if(empty($house['fiasId'])||empty($house['provenance']))continue;
            if(!empty($house['area'])||!empty($house['settlement']))continue;
            $indexes['exact'][$this->houseKey($house)][]=$house;
        }
        return $indexes;
    }

    private function matchingHouses(array $parsed, array $index): array
    {
        return $parsed['complete']?($index[$this->houseKey($parsed)]??[]):[];
    }

    private function hasBaseHouseMatch(array $parsed, array $index): bool
    {
        return isset($index[$this->houseKey($parsed,true)]);
    }

    private function entranceKey(mixed $value): ?string
    {
        $key = $this->fold((string) $value);
        return preg_match('/^[0-9]+[а-яё]?$/uiD', $key) === 1 ? $key : null;
    }

    private function equipmentEdge(array $object, array $candidate): string
    {
        if(($candidate['_active']??null)===false)return 'contradicted';
        $unknown = false;
        foreach (['capacityKg', 'speedMps', 'stopsCount'] as $field) {
            if (($object[$field] ?? null) === null || $candidate[$field] === null) {
                $unknown = true;
            } elseif (!$this->valuesEqual($field, $object[$field], $candidate[$field])) {
                return 'contradicted';
            }
        }
        return $unknown ? 'possible_unknown' : 'proven';
    }

    private function fold(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower(trim($value), 'UTF-8') : strtolower(trim($value));
    }

    private function candidate(array $row, array $source, array $dictionary): array
    {
        return [
            'surveyId' => $row['surveyId'] ?? null, 'orderId' => $row['orderId'] ?? null,
            'unitId' => $row['unitId'] ?? null, 'factoryNumber' => $row['factoryNumber'] ?? null,
            'observedAt' => $source['observedAt'] ?? null, 'snapshotId' => $source['snapshotId'] ?? null,
            'capacityKg' => $this->decode($row['capacityRef'] ?? null, $dictionary['capacity'] ?? [], 'capacity'),
            'speedMps' => $this->decode($row['speedRef'] ?? null, $dictionary['speed'] ?? [], 'speed'),
            'stopsCount' => $this->decode($row['stopsRef'] ?? null, $dictionary['stops'] ?? [], 'stops'),
            'rawRefs' => ['capacityRef' => $row['capacityRef'] ?? null, 'speedRef' => $row['speedRef'] ?? null, 'stopsRef' => $row['stopsRef'] ?? null],
            '_active' => $row['active'] ?? null, '_orderQualified' => $row['orderQualified'] ?? null,
        ];
    }

    private function decode(mixed $reference, mixed $map, string $kind): mixed
    {
        if(is_string($reference)&&is_array($map)&&preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/Di',$reference)===1){
            $lower=strtolower($reference);$upper=strtoupper($reference);
            if(array_key_exists($lower,$map)&&array_key_exists($upper,$map)&&$map[$lower]!==$map[$upper])return null;
            $reference=array_key_exists($lower,$map)?$lower:$upper;
        }
        if ($reference === null || !is_array($map) || !array_key_exists((string) $reference, $map)) {
            return null;
        }
        $value = $map[(string) $reference];
        if ($kind === 'speed') {
            if (!is_string($value) || preg_match('/^\d+(?:\.\d+)?$/D', $value) !== 1) return null;
            return preg_match('/[1-9]/', $value) === 1 ? $value : null;
        }
        return is_int($value) && $value > 0 ? $value : null;
    }

    private function discrepancies(array $object, array $candidate): array
    {
        $result = [];
        foreach (['capacityKg' => 'capacityRef', 'speedMps' => 'speedRef', 'stopsCount' => 'stopsRef'] as $field => $reference) {
            $fm = $object[$field] ?? null;
            $raw = $candidate['rawRefs'][$reference];
            $source = $candidate[$field];
            if ($fm === null && $raw === null) {
                $result[] = ['field' => $field, 'fm' => null, 'source' => null, 'state' => 'missing_both'];
                continue;
            }
            if ($raw !== null && $source === null) {
                $result[] = ['field' => $field, 'fm' => $fm, 'source' => $raw, 'state' => 'unknown_unmapped'];
            } elseif ($fm === null && $source !== null) {
                $result[] = ['field' => $field, 'fm' => null, 'source' => $source, 'state' => 'missing_in_fm'];
            } elseif ($fm !== null && $raw === null) {
                $result[] = ['field' => $field, 'fm' => $fm, 'source' => null, 'state' => 'missing_in_1c'];
            } elseif (!$this->valuesEqual($field, $fm, $source)) {
                $result[] = ['field' => $field, 'fm' => $fm, 'source' => $source, 'state' => 'different'];
            }
        }
        return $result;
    }

    private function singleStatus(array $candidate, array $discrepancies): string
    {
        if ($candidate['orderId'] === null && $candidate['factoryNumber'] === null) {
            return 'waiting_order';
        }
        if ($candidate['_active'] !== true || $candidate['_orderQualified'] !== true || !is_string($candidate['unitId']) || $candidate['unitId'] === ''
            || !is_string($candidate['orderId']) || $candidate['orderId'] === '') {
            return 'order_not_qualified';
        }
        if (!is_string($candidate['factoryNumber']) || !preg_match('/^[0-9]+\.[0-9]{2}$/D', $candidate['factoryNumber'])) {
            return 'number_format_unknown';
        }
        foreach ($discrepancies as $discrepancy) {
            if ($discrepancy['state'] === 'unknown_unmapped') {
                return 'dictionary_unknown';
            }
        }
        foreach ($discrepancies as $discrepancy) {
            if (str_starts_with($discrepancy['state'], 'missing_')) {
                return 'parameter_unknown';
            }
        }
        return $discrepancies === [] ? 'qualified_unique' : 'parameter_conflict';
    }

    private function valuesEqual(string $field, mixed $left, mixed $right): bool
    {
        if ($field !== 'speedMps') {
            return $left === $right;
        }
        if (!is_string($left) || !is_string($right)) {
            return false;
        }
        $normalize = static function (string $value): string {
            [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
            $whole = ltrim($whole, '0');
            $fraction = rtrim($fraction, '0');
            return ($whole === '' ? '0' : $whole) . ($fraction === '' ? '' : '.' . $fraction);
        };
        return $normalize($left) === $normalize($right);
    }

    private function hasUnknownCandidate(array $candidates): bool
    {
        foreach ($candidates as $candidate) {
            foreach (['capacityKg', 'speedMps', 'stopsCount'] as $field) {
                if ($candidate[$field] === null) {
                    return true;
                }
            }
        }
        return false;
    }

    private function targetCanQualify(array $targets, array $dictionary, array $input): bool
    {
        return ($targets['complete'] ?? null) === true && ($dictionary['qualified'] ?? null) === true && ($input['policyVersion'] ?? null) === 2;
    }
}
