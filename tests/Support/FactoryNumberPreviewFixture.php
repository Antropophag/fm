<?php
declare(strict_types=1);
// Root-authored synthetic values shared by public preview verifiers.
function factoryFixture(): array
{
    return [
        'now'=>'2026-12-14T12:00:00Z', 'policyVersion'=>2,
        'source'=>['snapshotId'=>'snapshot-1','observedAt'=>'2026-12-14T11:00:00Z',
            'complete'=>true,'qualified'=>true,'scopeVersion'=>'all-orders-v1','rows'=>[
                ['surveyId'=>'survey-1','orderId'=>'order-1','unitId'=>'unit-1','factoryNumber'=>'00123.26',
                    'rawAddress'=>'г Москва, ул Тестовая, д 10, корп 1, стр 2, подъезд 1а',
                    'orderAddress'=>'г Москва, ул Тестовая, д 10, корп 1, стр 2, подъезд 1а','acceptanceDate'=>null,
                    'active'=>true,'orderQualified'=>true,'capacityRef'=>'capacity-400','speedRef'=>'speed-1','stopsRef'=>'stops-9'],
            ]],
        'targets'=>['catalogRevision'=>'catalog-1','complete'=>true,'houses'=>[
            ['id'=>'house-1','fiasId'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','provenance'=>'qualified-import-1',
                'region'=>'77','city'=>'Москва','street'=>'Тестовая','house'=>'10','corpus'=>'1','building'=>'2'],
        ],'objects'=>[
            ['objectId'=>1,'houseId'=>'house-1','program'=>'2027','entrance'=>'1а',
                'capacityKg'=>400,'speedMps'=>'1.0','stopsCount'=>9,'factoryNumber'=>null],
        ]],
        'dictionary'=>['revision'=>'dict-1','qualified'=>true,
            'capacity'=>['capacity-400'=>400,'capacity-630'=>630],
            'speed'=>['speed-1'=>'1.0','speed-16'=>'1.6'], 'stops'=>['stops-9'=>9,'stops-12'=>12]],
        'corrections'=>[],
    ];
}
function objectResult(array $result,int $id=1): array
{
    foreach($result['objects'] as $object) if($object['objectId']===$id) return $object;
    throw new TestFailure('Public preview omitted target object '.$id);
}
