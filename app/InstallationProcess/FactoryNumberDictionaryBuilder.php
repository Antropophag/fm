<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Deterministic owner-authorized dictionary; conflicts and non-authoritative semantics stay unmapped. */
final class FactoryNumberDictionaryBuilder
{
    public function build(array$evidence,array$models):array
    {
        if(($evidence['schemaVersion']??null)!==1||($evidence['ownerDecision']??null)!=='self_build_authorized_2026-12-14'||!is_array($evidence['mappings']??null))throw new \InvalidArgumentException('DICTIONARY_EVIDENCE_INVALID');
        $known=['capacity'=>[],'speed'=>[]];foreach($models as$model){if(!is_array($model))throw new \InvalidArgumentException('DICTIONARY_MODEL_INVALID');foreach(['capacity'=>'capacity_ref','speed'=>'speed_ref']as$kind=>$field){$ref=$model[$field]??null;if(is_string($ref)&&$ref!=='')$known[$kind][strtolower($ref)]=true;}}
        $out=['capacity'=>[],'speed'=>[],'stops'=>[]];$report=['qualified'=>[],'conflicted'=>[],'unknown'=>[],'notObserved'=>[]];
        foreach(['capacity','speed','stops']as$kind){$entries=$evidence['mappings'][$kind]??[];if(!is_array($entries)||!array_is_list($entries))throw new \InvalidArgumentException('DICTIONARY_EVIDENCE_INVALID');foreach($entries as$entry){$ref=$entry['ref']??null;$semantic=$entry['semantic']??null;$candidates=$entry['candidates']??null;if(!is_string($ref)||!self::sourceId($ref)||!is_array($candidates)||!array_is_list($candidates))throw new \InvalidArgumentException('DICTIONARY_EVIDENCE_INVALID');$ref=strtolower($ref);
                if($kind==='stops'&&$semantic!=='physical_stops'){$report['unknown'][]=['kind'=>$kind,'ref'=>$ref,'reason'=>'semantic_not_physical_stops'];continue;}if($kind!=='stops'&&$semantic!==($kind==='capacity'?'capacity_kg':'speed_m_s')){$report['unknown'][]=['kind'=>$kind,'ref'=>$ref,'reason'=>'semantic_mismatch'];continue;}
                $values=[];$sources=[];$total=0;foreach($candidates as$c){$value=$this->value($kind,$c['value']??null);$count=$c['count']??null;$source=$c['source']??null;if($value===null||!is_int($count)||$count<1||!is_string($source)||!in_array($source,['primary_erp_field','owner_authorized_exact_pair','current_fm_exact_factory_anchor'],true))throw new \InvalidArgumentException('DICTIONARY_EVIDENCE_INVALID');$values[(string)$value]=$value;$sources[$source]=true;$total+=$count;}
                $resolution=$entry['resolution']??null;$exceptions=0;if(count($values)!==1){$resolved=$resolution['value']??null;$excluded=$resolution['excludedOwnerConfirmedFmErrors']??null;$resolvedValue=$this->value($kind,$resolved);$resolvedCount=0;foreach($candidates as$c)if($this->value($kind,$c['value']??null)===$resolvedValue)$resolvedCount+=(int)$c['count'];if(($resolution['kind']??null)!=='owner_confirmed_fm_errors'||$resolvedValue===null||!is_int($excluded)||$excluded<1||$excluded!==$total-$resolvedCount){$report['conflicted'][]=['kind'=>$kind,'ref'=>$ref,'candidateCount'=>count($values),'observations'=>$total];continue;}$values=[(string)$resolvedValue=>$resolvedValue];$total=$resolvedCount;$exceptions=$excluded;}
                $value=array_values($values)[0];$primary=isset($sources['primary_erp_field']);$explicitFmAnchor=isset($sources['current_fm_exact_factory_anchor']);if(!$primary&&!$explicitFmAnchor&&$total<5){$report['unknown'][]=['kind'=>$kind,'ref'=>$ref,'reason'=>'insufficient_observations','observations'=>$total];continue;}
                $modelObserved=$kind==='stops'||isset($known[$kind][$ref]);if(!$modelObserved)$report['notObserved'][]=['kind'=>$kind,'ref'=>$ref,'value'=>$value,'observations'=>$total];$out[$kind][$ref]=$value;$report['qualified'][]=['kind'=>$kind,'ref'=>$ref,'value'=>$value,'observations'=>$total,'primary'=>$primary,'explicitFmAnchor'=>$explicitFmAnchor,'modelObserved'=>$modelObserved,'excludedOwnerConfirmedFmErrors'=>$exceptions];
            }}
        $staticStops = array_key_exists('staticStops', $evidence)
            ? $this->staticStops($evidence['staticStops']) : [];
        if ($staticStops !== []) {
            // Report the effective decision once, even if the same ref had conflicting evidence.
            foreach ($report as $category => $items) {
                $report[$category] = array_values(array_filter($items, static fn(array $item): bool =>
                    $item['kind'] !== 'stops' || !isset($staticStops[$item['ref']])
                ));
            }
            foreach ($staticStops as $ref => $value) {
                $out['stops'][$ref] = $value;
                $report['qualified'][] = [
                    'kind'=>'stops', 'ref'=>$ref, 'value'=>$value, 'source'=>'staticStops',
                    'observations'=>0, 'primary'=>false, 'explicitFmAnchor'=>false,
                    'modelObserved'=>false, 'excludedOwnerConfirmedFmErrors'=>0,
                ];
            }
        }
        foreach($out as&$map)ksort($map,SORT_STRING);unset($map);foreach($report as&$rows)usort($rows,static fn($a,$b)=>[$a['kind'],$a['ref']]<=>[$b['kind'],$b['ref']]);unset($rows);
        $semantic=['schemaVersion'=>1,'ownerDecision'=>$evidence['ownerDecision'],'mappings'=>$evidence['mappings'],'models'=>array_map(static fn($m)=>[$m['id']??null,$m['capacity_ref']??null,$m['speed_ref']??null],$models)];
        if ($staticStops !== []) $semantic['staticStops'] = $staticStops;
        return['revision'=>'self-built-v1-'.substr(hash('sha256',MariaDbFactoryNumberReconciliationStore::json($semantic)),0,24),'qualified'=>true,'capacity'=>$out['capacity'],'speed'=>$out['speed'],'stops'=>$out['stops'],'qualificationReport'=>$report,'provenance'=>['ownerDecision'=>$evidence['ownerDecision'],'evidenceVersion'=>$evidence['evidenceVersion']??null,'stopsFromFloors'=>false]];
    }
    /** @return array<string, int> */
    private function staticStops(mixed $entries): array
    {
        if (!is_array($entries) || !array_is_list($entries)) {
            throw new \InvalidArgumentException('DICTIONARY_EVIDENCE_INVALID');
        }
        $map = [];
        foreach ($entries as $entry) {
            $ref = $entry['ref'] ?? null;
            $value = $entry['value'] ?? null;
            if (!is_string($ref) || !self::sourceId($ref) || !is_int($value) || $value < 1
                || isset($map[strtolower($ref)]) || count($entry) !== 2) {
                throw new \InvalidArgumentException('DICTIONARY_EVIDENCE_INVALID');
            }
            $map[strtolower($ref)] = $value;
        }
        ksort($map, SORT_STRING);
        return $map;
    }

    private function value(string$kind,mixed$v):int|string|null
    {if($kind==='capacity'||$kind==='stops')return(is_int($v)||is_string($v))&&ctype_digit((string)$v)&&(int)$v>0?(int)$v:null;if(!is_string($v)||preg_match('/^[0-9]+(?:\.[0-9]+)?$/D',$v)!==1||(float)$v<=0)return null;$normalized=str_contains($v,'.')?rtrim(rtrim($v,'0'),'.'):$v;return str_contains($normalized,'.')?$normalized:$normalized.'.0';}
    private static function sourceId(string$v):bool{return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/Di',$v)===1&&str_replace(['0','-'],'',$v)!=='';}
}
