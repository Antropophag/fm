<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/ObjectQueueFixture.php';

$f = new ObjectQueueFixture(dirname(__DIR__, 2));
try {
    $p = $f->p;
    $f->db->query("UPDATE {$p}fm2_pilot_roles SET code='construction_control_engineer' WHERE role_id=9212");
    $f->db->query("INSERT INTO {$p}fm2_pilot_user_roles(user_id,role_id,origin,assigned_at,assigned_by_user_id)
        VALUES(9401,9212,'fixture','2026-09-10',9101)");
    foreach (['inspection.schedule','objects.read','construction_control.read','checklist.read'] as $permission) {
        $f->insert($p.'fm2_pilot_role_permissions', ['role_id'=>9212,'permission'=>$permission]);
    }
    $f->db->query("UPDATE fm_maintable SET ordadr_address='Москва, Большая Черёмушкинская улица, дом 127, корпус 3' WHERE id=451201");
    $f->insert($p.'fm2_control_engineer_assignments', [
        'installation_case_id'=>6101,'object_id'=>451201,'assignment_sequence'=>1,'engineer_user_id'=>9403,
        'engineer_fio_snapshot'=>'Иванов А. В.','engineer_position_snapshot'=>'Инженер',
        'assigned_by_user_id'=>9101,'assigned_at_utc'=>'2026-09-10 06:00:00',
        'request_id'=>'45678901-0000-4000-8000-000000000001','request_fingerprint'=>hash('sha256','personal-browser'),
    ]);
    $other = $f->planning()->createInspectionPlan(9403,451201,0,'2099-06-18','45678901-0000-4000-8000-000000000002');
    assertSameValue('scheduled',$other['status'],'colleague has an independent visit');
    $h = $f->http;
    $h->start();
    $cookies = [];
    assertSameValue(303,$h->login($cookies,'ordinary.person@shlz.ru')['status'],'cover login');
    $path = '/pilot/construction-control/objects/451201/personal';
    assertSameValue(405,$h->request('GET',$path,[],$cookies)['status'],'no writes on GET');
    assertSameValue(400,$h->request('POST',$path,['added'=>'1'],$cookies)['status'],'CSRF required');
    $browser = proc_open([getenv('FMONITOR_TEST_NODE_BINARY') ?: 'node',__DIR__.'/personal_control_browser.mjs'],
        [['pipe','r'],STDOUT,STDERR],$pipes,$f->root);
    if (!is_resource($browser)) throw new TestFailure('Cannot start browser');
    fwrite($pipes[0],json_encode([
        'origin'=>'http://127.0.0.1:'.$h->server['port'], 'cookies'=>$cookies,
        'playwright'=>getenv('FMONITOR_TEST_PLAYWRIGHT_MODULE') ?: dirname($f->root).'/shlz-ui/node_modules/playwright',
    ],JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    assertSameValue(0,proc_close($browser),'personal list browser flow');
    assertSameValue(null,$f->planning()->currentPlan(9401,451201),'own plan cancelled');
    assertSameValue($other['scheduleId'],$f->planning()->currentPlan(9403,451201)['scheduleId'],'colleague plan remains');
    echo "PASS personal control browser\n";
} finally {
    $f->close();
}
