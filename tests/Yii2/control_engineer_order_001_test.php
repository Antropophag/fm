<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/PreopeningFixture.php';
use FMonitor2\InstallationProcess\MariaDbControlEngineerAssignmentReader;

$f=null;
try {
    $f=new PreopeningFixture(dirname(__DIR__,2), seedNorm: true);$p=$f->p;
    $f->insert($p.'fm2_pilot_users',['user_id'=>74,'full_name'=>'Инженер нового распоряжения','email'=>'order-engineer@example.test','status'=>1,'activation_state'=>'active','session_version'=>1,'source_updated_at'=>'2026-09-15T09:00:00+03:00']);
    $f->insert($p.'fm2_pilot_user_roles',['user_id'=>74,'role_id'=>2,'origin'=>'fixture','assigned_at'=>'2026-09-15T09:00:00+03:00']);
    $reader=new MariaDbControlEngineerAssignmentReader($f->db,$p);
    $history=$f->rows('fm2_control_engineer_assignments');
    assertSameValue(73,$reader->read(4512)['engineer']['userId'],'old assignment unchanged on upgrade');
    $f->start();$cookies=[];$f->login($cookies);
    $before=$f->facts();$page=$f->request('GET','/pilot/objects/4512/assignment-order/selection',[],$cookies);
    assertSameValue(200,$page['status'],'selection read');
    assertSameValue(true,str_contains($page['body'],'name="controlEngineerUserId"'),'engineer chosen in common order');
    assertSameValue($before,$f->facts(),'preparation GET is read only');
    $select=static function(string$request,int$revision,int$engineer)use($f,&$cookies):array{return $f->form('/pilot/objects/4512/assignment-order/selection',['_csrf'=>$f->token($cookies),'requestId'=>$request,'mode'=>'new_order','expectedSelectionRevision'=>(string)$revision,'controlEngineerUserId'=>(string)$engineer,'installerTabIds'=>[7001]],$cookies);};
    assertSameValue(303,$select('11111111-1111-4111-8111-000000000001',0,73)['status'],'initial selection');
    assertSameValue(201,$f->upload($cookies,$f->metadata($cookies))['status'],'initial original');
    $case=$f->rows('fm2_installation_cases')[0];$oldApplication=$f->rows('fm2_assignment_order_applications')[0];
    assertSameValue(303,$select('11111111-1111-4111-8111-000000000002',1,74)['status'],'engineer-only new order');
    assertSameValue(73,$reader->read(4512)['engineer']['userId'],'selection is not assignment');
    $portal=FMonitor2\AssignmentOrderComposition\ProductionAssignmentOrderSelectionPortalFactory::create($f->db,$p);
    assertSameValue('authorization_denied',$portal->searchEligibleInstallersInObjectScope(74,4512,'7001',1)['reasonCode'],'pending engineer has no assigned search scope');
    assertSameValue('found',$portal->searchEligibleInstallersInObjectScope(73,4512,'7001',1)['status'],'old engineer retains scope during preparation');
    $orders=$f->rows('fm2_assignment_order_selections');$order=(int)end($orders)['assignment_order_id'];
    $metadata=$f->metadata($cookies,'22222222-2222-4222-8222-000000000002');
    $beforeApplications=$f->rows('fm2_assignment_order_applications');
    $f->db->query("CREATE TRIGGER {$p}engineer_apply_fault BEFORE INSERT ON {$p}fm2_assignment_order_applications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic apply fault'");
    try {assertSameValue(503,$f->upload($cookies,$metadata,null,$order)['status'],'application failure leaves pending original');assertSameValue(73,$reader->read(4512)['engineer']['userId'],'failed apply cannot appoint');assertSameValue($beforeApplications,$f->rows('fm2_assignment_order_applications'),'application rollback');}
    finally {$f->db->query("DROP TRIGGER {$p}engineer_apply_fault");}
    $result=$f->upload($cookies,$metadata,null,$order);assertSameValue(200,$result['status'],'retry resumes signed common order');
    assertSameValue(74,$reader->read(4512)['engineer']['userId'],'new document supersedes standalone');
    assertSameValue('found',$portal->searchEligibleInstallersInObjectScope(74,4512,'7001',1)['status'],'signed order grants assigned search scope');
    assertSameValue('authorization_denied',$portal->searchEligibleInstallersInObjectScope(73,4512,'7001',1)['reasonCode'],'previous engineer loses assigned scope');
    assertSameValue($history,$f->rows('fm2_control_engineer_assignments'),'old assignment bytes untouched');
    assertSameValue($oldApplication,$f->rows('fm2_assignment_order_applications')[0],'old application immutable');
    assertSameValue($case['actual_start_date'],$f->rows('fm2_installation_cases')[0]['actual_start_date'],'initial start preserved');
    $applications=$f->rows('fm2_assignment_order_applications');
    assertSameValue($applications[0]['selected_snapshot_json']!==$applications[1]['selected_snapshot_json'],true,'engineer snapshot changed');
    assertSameValue(json_decode($applications[0]['selected_snapshot_json'],true)['selectedInstallers'],json_decode($applications[1]['selected_snapshot_json'],true)['selectedInstallers'],'installers unchanged');
    $f->upload($cookies,$metadata,null,$order);assertSameValue($applications,$f->rows('fm2_assignment_order_applications'),'replay creates no application');
    $assignment=$reader->read(4512);$receipt=json_decode($result['body'],true,flags:JSON_THROW_ON_ERROR);
    $correction=array_replace($metadata,['requestId'=>'33333333-3333-4333-8333-000000000001','mode'=>'correction','rootOriginalId'=>$receipt['rootOriginalId'],'targetRevisionId'=>$receipt['currentRevisionId'],'expectedCurrentRevisionId'=>$receipt['currentRevisionId'],'correctionReason'=>'Исправлен скан']);
    assertSameValue(201,$f->upload($cookies,$correction,FMonitor2\Tests\Support\OriginalStartFixture::otherPdf(),$order)['status'],'scan correction accepted');
    assertSameValue($assignment,$reader->read(4512),'scan correction does not reappoint');
    $engineerSql=FMonitor2\InstallationProcess\MariaDbControlEngineerOrderProjection::engineerId($p,'6101');assertSameValue(74,(int)$f->db->query('SELECT '.$engineerSql)->fetch_column(),'shared queue/register projection');
    foreach([73=>0,74=>1] as $actor=>$expected){$scope=FMonitor2\InstallationProcess\MariaDbYiiInspectionPlanning::actorAssignedScopeSql($p,(string)$actor,'6101');assertSameValue($expected,(int)$f->db->query('SELECT '.$scope)->fetch_column(),'inspection scope follows new order');}
    $card=$f->request('GET','/pilot/objects/4512',[],$cookies);
    assertSameValue(false,str_contains($card['body'],'action="/pilot/objects/4512/control-engineer-assignment"'),'no direct form');
    $before=$f->facts();$direct=$f->form('/pilot/objects/4512/control-engineer-assignment',['_csrf'=>$f->token($cookies),'requestId'=>'52525252-0001-4525-8525-000000000001','engineerUserId'=>'73','expectedRevision'=>'1'],$cookies);
    assertSameValue(true,in_array($direct['status'],[403,410],true),'old route refuses');assertSameValue($before,$f->facts(),'direct refusal no facts');
    echo "PASS control engineer common order, preserved history and opening\n";
} finally {if($f)$f->close();}
