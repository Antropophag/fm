<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__,2).'/vendor/autoload.php';
require dirname(__DIR__).'/Support/FactoryNumberReconciliationFixture.php';
use FMonitor2\InstallationProcess\ProductionFactoryNumberReconciliationFactory;

$f = new FactoryNumberReconciliationFixture(false);
try {
    $read = ProductionFactoryNumberReconciliationFactory::corrections($f->web->db,$f->web->p,static fn()=>gmdate('Y-m-d\TH:i:s\Z'));
    $input = $f->input;
    $input['targets']['objects'][0]['factoryNumber']='00123.26';
    $input['targets']['objects'][1]['factoryNumber']='00124.26';
    $publish = static function (array $input,int $revision) use ($f): void {
        $out=$f->publisher->publish($f->scope,$f::id(10+$revision),$revision,$input);
        assertSameValue('applied',$out['status'],'publish diagnostic projection');
    };
    $publish($input,0);
    $filter=['view'=>'issues'];
    assertSameValue('rejected',$read->read(95,$f->scope,$filter)['status'],'no access without reconciliation permission');
    $result=$read->read(18,$f->scope,$filter+['pageSize'=>1,'q'=>'TEST-4512']);
    assertSameValue(1,$result['total']??null,'search one side of pair');
    assertSameValue(2,$result['issueCounts']['swap'],'counter uses objects, not pairs');
    assertSameValue(4513,$result['rows'][0]['peer']['objectId'],'reciprocal partner remains visible across pages');
    assertSameValue('2',$result['rows'][0]['sourceEntrance'],'1C entrance for the stored number');
    assertSameValue('00123.26',$result['rows'][0]['peer']['factoryNumber'],'other number');
    assertSameValue(0,$read->read(18,$f->scope,$filter+['status'=>'missing'])['total'],'reason filter');
    $input['targets']['objects'][0]['factoryNumber']='99999.26';
    $publish($input,1);
    $result=$read->read(18,$f->scope,$filter);
    assertSameValue(['entrance'=>1,'missing'=>1],$result['issueCounts'],'one sided mismatch is not a swap');
    $input['targets']['objects'][0]['factoryNumber']='00124.26';
    $input['targets']['objects'][1]['factoryNumber']='00123.26';
    $publish($input,2);
    $f->web->db->query("DELETE FROM `{$f->web->p}fm2_factory_match_chunks`");
    $result=$read->read(18,$f->scope,$filter);
    assertSameValue(['parameters'=>1],$result['issueCounts'],'exclude matched number, preserve real conflict');
    assertSameValue(['capacityKg'=>[400,630]],$result['rows'][0]['differences'],'FM / ERP values');
    assertSameValue(0,$read->read(18,$f->scope,$filter+['program'=>'2026'])['total'],'program restriction');
    $input['source']['rows'][0]['capacityRef']='capacity-unknown';
    $publish($input,3);
    $result=$read->read(18,$f->scope,$filter);
    assertSameValue(['unknown'=>1],$result['issueCounts'],'unmapped reference is not a proven difference');
    assertSameValue(['capacityKg'=>[400,null]],$result['rows'][0]['unknown'],'state which parameter cannot be compared');
    $input['source']['rows'][0]['capacityRef']='capacity-400';
    $input['source']['rows'][1]['orderAddress']=$input['source']['rows'][0]['rawAddress'];
    $publish($input,4);
    $result=$read->read(18,$f->scope,$filter);
    assertSameValue(['unknown'=>2],$result['issueCounts'],'both entrances in the address conflict require review');
    $issues = array_column($result['rows'], null, 'objectId');
    foreach ([4512=>'00123.26', 4513=>'00124.26'] as $id=>$number) {
        assertSameValue(['order_address_conflict',$number], [$issues[$id]['check'],$issues[$id]['fm']['factoryNumber']],
            'address veto flags the existing number without replacing it: '.$id);
    }
    echo "ERP-FACTORY-ISSUES PASS\n";
} finally { $f->close(); }
