<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/PreopeningFixture.php';

$f=null;
try {
    $f=new PreopeningFixture(dirname(__DIR__,2));$p=$f->p;
    $f->insert($p.'fm2_pilot_role_permissions',['role_id'=>1,'permission'=>'control_engineer.assign']);
    $f->db->query("DELETE FROM {$p}fm2_control_engineer_assignments");
    $f->start();$cookies=[];$f->login($cookies);
    $facts=$f->facts();$page=$f->request('GET','/pilot/objects/4512/assignment-order/selection',[],$cookies);
    assertSameValue(200,$page['status'],'unassigned object allows preparing order');
    assertSameValue(true,str_contains($page['body'],'name="controlEngineerUserId"'),'explicit engineer selection');
    assertSameValue(false,str_contains($page['body'],'Закрепите инженера в карточке объекта.'),'no circular prerequisite');
    $head=$f->request('HEAD','/pilot/objects/4512/assignment-order/selection',[],$cookies);assertSameValue([200,''],[$head['status'],$head['body']],'HEAD read-only');assertSameValue($facts,$f->facts(),'GET HEAD no assignment');
    $card=$f->request('GET','/pilot/objects/4512',[],$cookies);assertSameValue(true,str_contains($card['body'],'Назначить или заменить распоряжением'),'card points to order');assertSameValue(false,str_contains($card['body'],'name="engineerUserId"'),'no direct form');
    $fields=['_csrf'=>$f->token($cookies),'requestId'=>'11111111-1111-4111-8111-000000000001','mode'=>'new_order','expectedSelectionRevision'=>'0','controlEngineerUserId'=>'73','installerTabIds'=>[7001]];
    $invalid=$fields;unset($invalid['controlEngineerUserId']);assertSameValue(400,$f->form('/pilot/objects/4512/assignment-order/selection',$invalid,$cookies)['status'],'no implicit engineer');
    $invalid=$fields;$invalid['controlEngineerUserId']='95';assertSameValue(422,$f->form('/pilot/objects/4512/assignment-order/selection',$invalid,$cookies)['status'],'non engineer denied');
    $fields['requestId']='11111111-1111-4111-8111-000000000002';assertSameValue(303,$f->form('/pilot/objects/4512/assignment-order/selection',$fields,$cookies)['status'],'selection without prior assignment');
    assertSameValue([],$f->rows('fm2_control_engineer_assignments'),'selection no standalone writes');assertSameValue([],$f->rows('fm2_assignment_order_applications'),'selection no application');
    $before=$f->facts();$direct=$f->form('/pilot/objects/4512/control-engineer-assignment',['_csrf'=>$f->token($cookies),'requestId'=>'52525252-0002-4525-8525-000000000001','engineerUserId'=>'73','expectedRevision'=>'0'],$cookies);assertSameValue(410,$direct['status'],'old permission cannot restore retired route');assertSameValue($before,$f->facts(),'retired route no facts');
    $reader=[];$f->login($reader,95);assertSameValue(403,$f->request('GET','/pilot/objects/4512/assignment-order/selection',[],$reader)['status'],'selection permission still required');
    $f->noLegacy();echo "PASS engineer selection, missing assignment, permissions and retired route\n";
} finally {if($f)$f->close();}
