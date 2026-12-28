<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use FMonitor2\InstallationProcess\FactoryNumberDictionaryBuilder;
$id=static fn(int$n)=>sprintf('00000000-0000-0000-0000-%012d',$n);$models=[['id'=>$id(90),'capacity_ref'=>$id(1),'speed_ref'=>$id(3)],['id'=>$id(91),'capacity_ref'=>$id(2),'speed_ref'=>$id(4)]];
$e=['schemaVersion'=>1,'evidenceVersion'=>'fixture-v1','ownerDecision'=>'self_build_authorized_2026-12-14','mappings'=>[
 'capacity'=>[['ref'=>$id(1),'semantic'=>'capacity_kg','candidates'=>[['value'=>630,'count'=>12,'source'=>'owner_authorized_exact_pair']]],['ref'=>$id(2),'semantic'=>'capacity_kg','candidates'=>[['value'=>400,'count'=>99,'source'=>'owner_authorized_exact_pair'],['value'=>630,'count'=>1,'source'=>'owner_authorized_exact_pair']]]],
 'speed'=>[['ref'=>$id(3),'semantic'=>'speed_m_s','candidates'=>[['value'=>'1.6','count'=>8,'source'=>'owner_authorized_exact_pair']]],['ref'=>$id(4),'semantic'=>'speed_m_s','candidates'=>[['value'=>'1.0','count'=>5,'source'=>'owner_authorized_exact_pair']]]],
 'stops'=>[['ref'=>$id(5),'semantic'=>'floors','candidates'=>[['value'=>12,'count'=>50,'source'=>'owner_authorized_exact_pair']]]],
]];
$r=(new FactoryNumberDictionaryBuilder())->build($e,$models);assertSameValue([$id(1)=>630],$r['capacity'],'only conflict-free capacity qualifies');assertSameValue([$id(3)=>'1.6',$id(4)=>'1.0'],$r['speed'],'decimal trailing zero retains 1.0 semantics');assertSameValue([],$r['stops'],'floors never become stops');assertSameValue(true,$r['qualified'],'dictionary construction itself qualified while unknown refs remain absent');assertSameValue(false,$r['provenance']['stopsFromFloors'],'explicit semantic boundary');
$e2=$e;$e2['mappings']['capacity'][0]['candidates'][0]['count']=13;$r2=(new FactoryNumberDictionaryBuilder())->build($e2,$models);assertSameValue(false,$r['revision']===$r2['revision'],'evidence count changes revision');
$builder = new FactoryNumberDictionaryBuilder();
$ref = 'aaaaaaaa-1111-2222-3333-444444444444';
$e['mappings']['stops'][] = ['ref'=>$ref, 'semantic'=>'physical_stops', 'candidates'=>[
    ['value'=>8, 'count'=>1, 'source'=>'current_fm_exact_factory_anchor'],
]];
$legacy = $builder->build($e, $models);
$e['staticStops'] = [['ref'=>strtoupper($ref), 'value'=>7], ['ref'=>$id(5), 'value'=>11]];
$manual = $builder->build($e, $models);
assertSameValue([$id(5)=>11, $ref=>7], $manual['stops'], 'static stops override evidence, not derived from floors');
assertSameValue(false, $legacy['revision'] === $manual['revision'], 'static entries affect revision');
assertSameValue($manual, $builder->build(array_replace($e, ['staticStops'=>array_reverse($e['staticStops'])]), $models), 'stable entry order');
$e['staticStops'][0]['value'] = 6;
assertSameValue(false, $manual['revision'] === $builder->build($e, $models)['revision'], 'edited value affects revision');
array_shift($e['staticStops']);
assertSameValue(8, $builder->build($e, $models)['stops'][$ref], 'removal restores qualified evidence');
foreach ([null, [['ref'=>'bad','value'=>1]], [['ref'=>$id(0),'value'=>1]], [['ref'=>$ref,'value'=>0]], [['ref'=>$ref,'value'=>'7']], [['ref'=>$ref,'value'=>7],['ref'=>strtoupper($ref),'value'=>8]]] as $invalid) {
    try {
        $builder->build(array_replace($e, ['staticStops'=>$invalid]), $models);
        throw new RuntimeException('invalid static stops accepted');
    } catch (InvalidArgumentException $error) {
        assertSameValue('DICTIONARY_EVIDENCE_INVALID', $error->getMessage(), 'invalid static stops rejected');
    }
}
echo "PASS: ERP-FACTORY-NUMBER-DICTIONARY-001 deterministic qualification\n";
