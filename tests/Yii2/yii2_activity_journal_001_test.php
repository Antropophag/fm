<?php

declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/InspectionFixture.php';

$f = null;
try {
    $f = new PreopeningFixture(dirname(__DIR__, 2));
    $p = $f->p;
    $f->insert($p.'fm2_pilot_role_permissions', ['role_id'=>7,'permission'=>'management.read']);
    $f->db->query("UPDATE {$p}fm_maintable SET ordadr_address='JOURNAL Адрес <script>window.JOURNAL_XSS=1</script>',regnumber='JOURNAL-4512' WHERE id=4512");
    $object = $f->db->query("SELECT * FROM {$p}fm_maintable WHERE id=4512")->fetch_assoc();
    for ($i = 1; $i <= 52; $i++) {
        $row = $object; $row['id'] = 8000 + $i; $row['regnumber'] = 'JOURNAL-'.$i; $row['ordadr_address'] = 'JOURNAL Без истории '.$i;
        $f->insert($p.'fm_maintable', $row);
    }
    $template = (int)$f->rows('fm2_checklist_template_snapshots')[0]['id'];
    $operation = static function (int $sequence, string $type, string $time, int $actor = 73, array $payload = []) use ($f, $p, $template): string {
        $uuid = sprintf('cccccccc-cccc-4ccc-8ccc-%012d', $sequence);
        $f->insert($p.'fm2_checklist_operations', [
            'installation_case_id'=>6101,'client_operation_id'=>$uuid,'device_installation_id'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
            'operation_type'=>$type,'section_id'=>str_starts_with($type, 'photo') ? 0 : 1,'item_id'=>str_starts_with($type, 'photo') || $type === 'section_completed' ? null : 28,
            'actor_user_id'=>$actor,'device_time'=>'2026-12-20T08:00:00+03:00','server_received_at'=>$time,
            'base_revision'=>$sequence-1,'accepted_revision'=>$sequence,'payload_json'=>json_encode($payload, JSON_THROW_ON_ERROR),
            'template_snapshot_id'=>$template,'template_snapshot_version'=>'preopening-v1','template_content_sha256'=>str_repeat('a',64),
        ]);
        return $uuid;
    };
    for ($i = 1; $i <= 52; $i++) $operation($i, 'item_completed', '2026-12-20T08:00:00+03:00');
    $operation(53, 'completion_retracted', '2026-12-21T08:00:00+03:00', 73, ['reason'=>'Исправление <script>window.REASON_XSS=1</script>']);
    $operation(54, 'item_installers_changed', '2026-12-21T08:01:00+03:00');
    $operation(55, 'section_completed', '2026-12-21T08:02:00+03:00');
    $operation(56, 'item_completed', '2026-12-22T01:00:00+03:00', 0, ['source'=>'legacy_fmonitor']);
    // Lexically earlier timestamp is actually later than the previous +03 event.
    $operation(57, 'item_completed', '2026-12-21T23:00:00.123456Z', 18);
    $photoOperation = $operation(58, 'photo_uploaded', '2026-12-22T03:00:00+03:00');
    $bytes = InspectionFixture::png(); $sha = hash('sha256', $bytes);
    $root = $f->environment()['FMONITOR_ARTIFACT_STORAGE_ROOT'];
    if (!is_dir($root.'/checklist')) mkdir($root.'/checklist', 0700, true);
    file_put_contents($root.'/checklist/'.$sha.'.bin', $bytes);
    $photo = ['installation_case_id'=>6101,'section_id'=>0,'upload_operation_id'=>$photoOperation,'sha256'=>$sha,'mime_type'=>'image/png','byte_size'=>strlen($bytes),'original_name'=>'photo.png','storage_name'=>$sha.'.bin','actor_user_id'=>73,'device_time'=>'2026-12-20T08:00:00+03:00','server_received_at'=>'2026-12-22T03:00:00+03:00'];
    $f->insert($p.'fm2_checklist_photos', $photo); $photoId = (int)$f->db->insert_id;
    $photoPath = '/pilot/activity-journal/objects/4512/photos/'.$photoId;
    $before = [$f->rows('fm2_checklist_operations'),$f->rows('fm2_checklist_photos')];
    $f->start();
    $guest=[];
    assertSameValue(303, $f->request('GET','/pilot/activity-journal',[],$guest)['status'], 'guest login');
    foreach ([18,73,95,96] as $actor) {
        $cookies=[]; assertSameValue(303,$f->login($cookies,$actor)['status'],'role login '.$actor);
        foreach (['/pilot/activity-journal','/pilot/activity-journal/objects/4512',$photoPath] as $url) assertSameValue(403,$f->request('GET',$url,[],$cookies)['status'],'restricted route '.$actor.' '.$url);
        $home=$f->request('GET','/pilot/objects',[],$cookies);
        assertSameValue(false,str_contains($home['body'],'href="/pilot/activity-journal"'),'no unauthorized navigation');
    }
    $admin=[]; $manager=[];
    assertSameValue(303,$f->login($admin,94)['status'],'admin login');
    assertSameValue(303,$f->login($manager,97)['status'],'manager login');
    foreach ([$admin,$manager] as $cookies) {
        $list=$f->request('GET','/pilot/activity-journal?q=JOURNAL',[],$cookies);
        if($list['status']!==200) echo 'Journal failure log: '.$f->artifacts."/server.log\n";
        assertSameValue(200,$list['status'],'authorized list '.$list['body']);
        assertSameValue(true,str_contains($list['body'],'aria-current="page" aria-label="Журнал инспекций"'),'current navigation');
        assertSameValue(true,str_contains($list['body'],'&lt;script&gt;window.JOURNAL_XSS'),'escaped address');
        assertSameValue(false,str_contains($list['body'],'<script>window.JOURNAL_XSS'),'no executable content');
        assertSameValue(true,str_contains($list['body'],'22.12.2026 02:00:00'),'normalized latest checklist');
        assertSameValue(true,str_contains($list['body'],'private, no-store') || str_contains(implode(' ',$list['headers']['cache-control']??[]),'no-store'),'private list');
        assertSameValue(200,$f->request('GET',$photoPath,[],$cookies)['status'],'photo accessible without checklist permission');
    }
    $list=$f->request('GET','/pilot/activity-journal?q=JOURNAL&page=2',[],$admin);
    assertSameValue(true,str_contains($list['body'],'page=1'),'object pagination');
    assertSameValue(false,str_contains($list['body'],'fm2-journal-photo'),'only no-activity objects on second page');
    $filtered=$f->request('GET','/pilot/activity-journal?q=JOURNAL&author=0',[],$admin);
    assertSameValue(true,str_contains($filtered['body'],'Импорт из легаси'),'technical provenance');
    assertSameValue(false,str_contains($filtered['body'],'Без истории'),'event filter excludes no events');
    $history=$f->request('GET','/pilot/activity-journal/objects/4512?q=JOURNAL&list_page=2',[],$admin);
    assertSameValue(50,substr_count($history['body'],'data-event-id='),'bounded history');
    assertSameValue(true,str_contains($history['body'],'q=JOURNAL&amp;page=2'),'return preserves list page');
    foreach (['Снята отметка','Изменены исполнители','Завершён раздел','Общие фото объекта','Импортированная запись ФМ2','Причина: Исправление &lt;script&gt;','Время устройства / источника'] as $label) assertSameValue(true,str_contains($history['body'],$label),'history '.$label);
    $second=$f->request('GET','/pilot/activity-journal/objects/4512?page=2',[],$admin);
    assertSameValue(8,substr_count($second['body'],'data-event-id='),'remaining history');
    $day=$f->request('GET','/pilot/activity-journal/objects/4512?period=custom&from=2026-12-22&to=2026-12-22',[],$admin);
    assertSameValue(3,substr_count($day['body'],'data-event-id='),'Moscow inclusive date covers UTC previous day');
    $none=$f->request('GET','/pilot/activity-journal?q=JOURNAL&stale=none',[],$admin);
    assertSameValue(false,str_contains($none['body'],'JOURNAL-4512'),'stale none excludes active');
    assertSameValue(true,str_contains($none['body'],'Без истории'),'stale none includes no case');
    $combined=$f->request('GET','/pilot/activity-journal?author=73&stale=none',[],$admin);
    assertSameValue(true,str_contains($combined['body'],'Объекты не найдены'),'stale uses global activity');
    foreach (['period=custom&from=2026-02-30','period=custom&from=2026-12-23&to=2026-12-22','kind[]=photo','author=invalid'] as $query) assertSameValue(400,$f->request('GET','/pilot/activity-journal?'.$query,[],$admin)['status'],'invalid filters');
    $wild=$f->request('GET','/pilot/activity-journal?q=%25',[],$admin);
    assertSameValue(true,str_contains($wild['body'],'Объекты не найдены'),'literal SQL wildcard');
    assertSameValue(404,$f->request('GET','/pilot/activity-journal/objects/999999',[],$admin)['status'],'missing object');
    assertSameValue(404,$f->request('GET','/pilot/activity-journal/objects/8001/photos/'.$photoId,[],$admin)['status'],'photo bound to object');
    $original=$f->request('GET',$photoPath,[],$admin);
    assertSameValue($bytes,$original['body'],'original photo bytes');
    assertSameValue('nosniff',$original['headers']['x-content-type-options'][0]??null,'photo nosniff');
    assertSameValue(true,str_contains(implode(' ',$original['headers']['cache-control']??[]),'no-store'),'photo not cached');
    assertSameValue(200,$f->request('GET',$photoPath.'?variant=thumbnail',[],$admin)['status'],'thumbnail');
    foreach (['/pilot/activity-journal','/pilot/activity-journal/objects/4512',$photoPath] as $url) assertSameValue(true,in_array($f->request('POST',$url,[],$admin)['status'],[400,405],true),'writes rejected');
    assertSameValue($before,[$f->rows('fm2_checklist_operations'),$f->rows('fm2_checklist_photos')],'read preserves facts');
    // Browser checks share these authenticated isolated fixtures, never a working stand.
    $input=['url'=>'http://127.0.0.1:'.$f->server['port'],'cookies'=>$admin,'artifacts'=>$f->artifacts,'playwright'=>getenv('FMONITOR_TEST_PLAYWRIGHT_MODULE')?:dirname($f->root).'/shlz-ui/node_modules/playwright'];
    $browser=proc_open([getenv('FMONITOR_TEST_NODE_BINARY')?:'node',__DIR__.'/activity_journal_browser.mjs'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$f->root);
    assertSameValue(true,is_resource($browser),'browser process');fwrite($pipes[0],json_encode($input,JSON_THROW_ON_ERROR));fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($browser);
    assertSameValue(0,$exit,'browser '.$out.$err);echo $out;
    unlink($root.'/checklist/'.$sha.'.bin');
    assertSameValue(404,$f->request('GET',$photoPath,[],$admin)['status'],'missing photo bytes');
    assertSameValue(true,str_contains($f->request('GET','/pilot/activity-journal',[],$admin)['body'],'Файл фото недоступен'),'explicit missing file');
    file_put_contents($root.'/checklist/'.$sha.'.bin',$bytes);
    $f->db->query("UPDATE {$p}fm2_checklist_photos SET revoked_at='2026-12-22T04:00:00+03:00' WHERE id=$photoId");
    $operation(59,'photo_revoked','2026-12-22T04:00:00+03:00',73,['photoId'=>$photoId,'reason'=>'Ошибочное фото']);
    assertSameValue(404,$f->request('GET',$photoPath,[],$admin)['status'],'revoked bytes denied');
    $revoked=$f->request('GET','/pilot/activity-journal/objects/4512?kind=photo',[],$admin);
    assertSameValue(2,substr_count($revoked['body'],'data-event-id='),'upload and revocation preserved');
    assertSameValue(true,str_contains($revoked['body'],'Фото отозвано — просмотр недоступен'),'revoked marker');
    $operation(60,'item_completed',(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'),18);
    $stale=$f->request('GET','/pilot/activity-journal?q=JOURNAL-4512&author=73&stale=14',[],$admin);
    assertSameValue(true,str_contains($stale['body'],'Объекты не найдены'),'global recent activity overrides old filtered author');
    $f->insert($p.'fm2_object_detail_edits',['object_id'=>4512,'revision'=>1,'values_json'=>json_encode(['address'=>'Исправленный адрес','zavnumber'=>'FACTORY-EFFECTIVE','regnumber'=>'REG-EFFECTIVE'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'updated_at_utc'=>'2026-12-22 12:00:00','updated_by_user_id'=>94]);
    $effective=$f->request('GET','/pilot/activity-journal?q=FACTORY-EFFECTIVE',[],$admin);
    foreach(['Исправленный адрес','FACTORY-EFFECTIVE','REG-EFFECTIVE']as$value)assertSameValue(true,str_contains($effective['body'],$value),'effective metadata '.$value);
    $f->db->query("UPDATE {$p}fm2_object_detail_edits SET values_json='{\"zavnumber\":null}' WHERE object_id=4512");
    assertSameValue(true,str_contains($f->request('GET','/pilot/activity-journal?q=FACTORY-EFFECTIVE',[],$admin)['body'],'Объекты не найдены'),'explicit null not searchable as previous factory');
    $f->db->query("RENAME TABLE {$p}fm2_checklist_operations TO {$p}journal_private_failure");
    try {
        $failure=$f->request('GET','/pilot/activity-journal',[],$admin);
        assertSameValue(503,$failure['status'],'unavailable is not empty success');
        assertSameValue(true,str_contains($failure['body'],'Журнал временно недоступен'),'unavailable UI');
        foreach (['journal_private_failure','SQLSTATE','Stack trace'] as $secret) assertSameValue(false,str_contains($failure['body'],$secret),'redacted failure');
    } finally { $f->db->query("RENAME TABLE {$p}journal_private_failure TO {$p}fm2_checklist_operations"); }
    $f->db->query("DELETE FROM {$p}fm2_pilot_role_permissions WHERE role_id=7 AND permission='management.read'");
    assertSameValue(403,$f->request('GET','/pilot/activity-journal',[],$manager)['status'],'revoked permission on next request');
    $f->db->query("UPDATE {$p}fm2_pilot_users SET activation_state='blocked' WHERE user_id=94");
    assertSameValue(true,in_array($f->request('GET',$photoPath,[],$admin)['status'],[302,303,403],true),'blocked identity denied');
    echo "PASS journal HTTP, SQL, authorization, files, no mutation and browser; artifacts: {$f->artifacts}\n";
} finally { if ($f instanceof PreopeningFixture) $f->close(); }
