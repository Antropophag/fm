<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/ObjectQueueFixture.php';
// YII2-OBJECT-QUEUE-001: real HTTP queue/filter/CSRF/return path plus public read owner.
$f=null;
try {
    $f=new ObjectQueueFixture(dirname(__DIR__,2));$h=$f->http;$p=$f->p;$f->db->query("UPDATE {$p}fm2_pilot_roles SET code='manager' WHERE role_id=9201");$nativeAssignment=['installation_case_id'=>6101,'object_id'=>451201,'assignment_sequence'=>1,'engineer_user_id'=>7301,'engineer_fio_snapshot'=>'Инженер 7301','engineer_position_snapshot'=>'Инженер строительного контроля','previous_assignment_id'=>null,'previous_engineer_user_id'=>null,'bootstrap_application_id'=>null,'assigned_by_user_id'=>9101,'assigned_at_utc'=>'2026-09-10 06:00:00','request_id'=>'18181818-0000-4181-8181-000000000001','request_fingerprint'=>hash('sha256','object-queue-current-engineer')];$f->insert($p.'fm2_control_engineer_assignments',$nativeAssignment);$h->start();$guest=[];
    $before=$f->facts();$r=$h->request('GET','/pilot/objects',[],$guest);
    assertSameValue([303,'/pilot/login'],[$r['status'],$r['headers']['location'][0]??null],'INTENDED_RED Yii object queue guest route');assertSameValue($before,$f->facts(),'guest no domain/schema writes');
    $before=$f->facts();$guestPost=$h->request('POST','/pilot/objects/451201/inspection-schedule',['_csrf'=>'forged','inspectionDate'=>'2099-09-12'],$guest,['X-FMonitor-Auth-User-Id: 9101']);assertSameValue([303,'/pilot/login'],[$guestPost['status'],$guestPost['headers']['location'][0]??null],'guest POST requires native login');assertSameValue($before,$f->facts(),'guest POST zero facts');
    $admin=[];assertSameValue(303,$h->login($admin)['status'],'native login');
    $before=$f->facts();$r=$h->request('GET','/pilot/objects',[],$admin);assertSameValue(200,$r['status'],'queue works with DML-only credentials');assertSameValue($before,$f->facts(),'GET no domain/schema writes');$f->noLegacy();
    foreach(['Объекты монтажа','href="/pilot/objects/451201"','>REG-451201<','>ZAV-451201<','Монтажные работы','name="q"','name="status"','data-inspection-schedule','name="inspectionDate"','name="_csrf"','/pilot/logout']as$marker)assertSameValue(true,str_contains($r['body'],$marker),'queue business identity/content '.$marker);
    foreach(['Рег. №','Зав. №','Регистрационный номер','Заводской номер лифта','Инженер теста']as$forbidden)assertSameValue(false,str_contains($r['body'],$forbidden),'queue removes prefixes/engineer address content '.$forbidden);
    foreach(['>ID 451201<','Объект монтажа № 451201','placeholder="ID,']as$forbidden)assertSameValue(false,str_contains($r['body'],$forbidden),'INTENDED_RED queue hides system identity label '.$forbidden);
    $f->db->query("UPDATE fm_maintable SET regnumber=NULL,zavnumber='0' WHERE id=451201");$missingIdentity=$h->request('GET','/pilot/objects',[],$admin);assertSameValue(200,$missingIdentity['status'],'absent numbers keep queue readable');$missingDom=new DOMDocument();@$missingDom->loadHTML('<?xml encoding="UTF-8">'.$missingIdentity['body']);$missingXp=new DOMXPath($missingDom);$missingLink=$missingXp->query('//a[contains(concat(" ",normalize-space(@class)," ")," fm2-object-identity ") and @href="/pilot/objects/451201"]')->item(0);$missingFactory=$missingLink?$missingXp->query('./small',$missingLink)->item(0):null;assertSameValue(true,$missingFactory!==null&&trim($missingFactory->textContent)==='Отсутствует','missing/legacy-zero factory renders pale secondary line');$f->db->query("UPDATE fm_maintable SET regnumber='REG-451201',zavnumber='ZAV-451201' WHERE id=451201");
    $longReg='REG-'.str_repeat('9',120);$longFactory='ZAV-'.str_repeat('8',120);$statement=$f->db->prepare('UPDATE fm_maintable SET regnumber=?,zavnumber=? WHERE id=451201');$statement->bind_param('ss',$longReg,$longFactory);$statement->execute();$long=$h->request('GET','/pilot/objects?q=451201',[],$admin);$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$long['body']);$xp=new DOMXPath($dom);$identity=$xp->query('//*[contains(concat(" ",normalize-space(@class)," ")," fm2-object-identity ")]')->item(0);assertSameValue(true,$identity!==null&&str_contains($identity->textContent,$longReg)&&str_contains($identity->textContent,$longFactory),'INTENDED_RED long full values retained in bounded identity');$css=(string)file_get_contents(dirname(__DIR__,2).'/app/YiiRuntime/Assets/pilot.css');assertSameValue(true,str_contains($css,'.fm2-object-identity')&&(str_contains($css,'overflow-wrap')||str_contains($css,'word-break')),'INTENDED_RED long identity overflow containment');$f->db->query("UPDATE fm_maintable SET regnumber='REG-451201',zavnumber='ZAV-451201' WHERE id=451201");
    assertSameValue(1,substr_count($r['body'],'<dialog'),'one shared scheduling dialog');
    foreach(['/pilot/admin/users','/pilot/admin/roles']as$link)assertSameValue(true,str_contains($r['body'],'href="'.$link.'"'),'INTENDED_RED queue shell retains authorized admin navigation '.$link);
    $f->db->query("DELETE FROM {$p}fm2_pilot_role_permissions WHERE role_id=9201 AND permission='access.administer'");$restricted=$h->request('GET','/pilot/objects',[],$admin);assertSameValue(200,$restricted['status'],'objects-only role still reads queue');foreach(['/pilot/admin/users','/pilot/admin/roles']as$link)assertSameValue(false,str_contains($restricted['body'],'href="'.$link.'"'),'admin navigation not granted by objects.read');$f->insert($p.'fm2_pilot_role_permissions',['role_id'=>9201,'permission'=>'access.administer']);

    $head=$h->request('HEAD','/pilot/objects',[],$admin);assertSameValue([200,''],[$head['status'],$head['body']],'HEAD');assertSameValue('no-store',$head['headers']['cache-control'][0]??null,'queue no-store');
    foreach(['/pilot/assets/object-queue.js','/pilot/assets/inspection-schedule.js']as$asset)assertSameValue(200,$h->request('GET',$asset,[],$admin)['status'],'owned asset200');
    $regular=[];assertSameValue(303,$h->login($regular,'ordinary.person@shlz.ru')['status'],'unprivileged login');$before=$f->facts();assertSameValue(403,$h->request('GET','/pilot/objects',[],$regular)['status'],'objects.read required');assertSameValue($before,$f->facts(),'read denied unchanged');
    $page=$h->request('GET','/pilot/objects',[],$admin);$csrf=$h->csrf($page['body']);$path='/pilot/objects/451201/inspection-schedule';
    foreach(['GET','HEAD']as$method){$before=$f->facts();assertSameValue(405,$h->request($method,$path,[],$admin)['status'],'schedule verb gate');assertSameValue($before,$f->facts(),'wrong method no facts');}
    foreach([[],['_csrf'=>'wrong']]as$fields){$before=$f->facts();assertSameValue(400,$h->request('POST',$path,$fields+['inspectionDate'=>'2099-09-12'],$admin)['status'],'native CSRF');assertSameValue($before,$f->facts(),'CSRF no facts');}
    $before=$f->facts();assertSameValue(422,$h->request('POST',$path,['_csrf'=>$csrf,'inspectionDate'=>'2026-02-30'],$admin)['status'],'bad date422');assertSameValue($before,$f->facts(),'bad date unchanged');
    $before=$f->facts();$past=$h->request('POST',$path,['_csrf'=>$csrf,'inspectionDate'=>'2000-01-01'],$admin);assertSameValue(422,$past['status'],'past date HTTP422');assertSameValue('no-store',$past['headers']['cache-control'][0]??null,'past date no-store');assertSameValue($before,$f->facts(),'past date HTTP no facts');
    $f->db->query("DELETE FROM {$p}fm2_control_engineer_assignments WHERE object_id=451201");$before=$f->facts();$ineligible=$h->request('POST',$path,['_csrf'=>$csrf,'inspectionDate'=>'2099-09-12'],$admin);$missing=$h->request('POST','/pilot/objects/999999/inspection-schedule',['_csrf'=>$csrf,'inspectionDate'=>'2099-09-12'],$admin);assertSameValue([409,409],[$ineligible['status'],$missing['status']],'HTTP missing/ineligible both409');assertSameValue($ineligible['body'],$missing['body'],'missing/ineligible response indistinguishable');assertSameValue('no-store',$missing['headers']['cache-control'][0]??null,'409 no-store');assertSameValue($before,$f->facts(),'409 no facts');$f->insert($p.'fm2_control_engineer_assignments',$nativeAssignment);
    $r=$h->request('POST',$path,['_csrf'=>$csrf,'inspectionDate'=>'2099-09-12','actorId'=>9401],$admin,['X-FMonitor-Auth-User-Id: 9401']);assertSameValue([303,'/pilot/objects?inspectionScheduled=2099-09-12'],[$r['status'],$r['headers']['location'][0]??null],'schedule return');$f->noLegacy();
    $rows=$f->rows('fm2_pilot_inspection_schedules');assertSameValue(1,count($rows),'HTTP schedule persisted');assertSameValue(['9101','7301','2099-09-12'],[$rows[0]['scheduled_by_user_id'],$rows[0]['control_engineer_user_id'],$rows[0]['inspection_date']],'HTTP native actor latest engineer');
    $r=$h->request('GET',$r['headers']['location'][0],[],$admin);assertSameValue(200,$r['status'],'return queue');assertSameValue(true,str_contains($r['body'],'12.09.2099'),'confirmation date');$csrf=$h->csrf($r['body']);$before=$f->facts();assertSameValue(303,$h->request('POST',$path,['_csrf'=>$csrf,'inspectionDate'=>'2099-09-12'],$admin)['status'],'HTTP repeat succeeds');assertSameValue($before,$f->facts(),'HTTP repeat history exact');
    $r=$h->request('GET','/pilot/objects?inspectionScheduled=2026-02-30',[],$admin);assertSameValue(false,str_contains($r['body'],'role="status"'),'impossible confirmation not normalized');
    $f->db->query("DELETE FROM {$p}fm2_pilot_role_permissions WHERE role_id=9201 AND permission='inspection.schedule'");$r=$h->request('GET','/pilot/objects',[],$admin);assertSameValue(false,str_contains($r['body'],'data-inspection-schedule'),'scheduling hidden without exact permission');$before=$f->facts();assertSameValue(403,$h->request('POST',$path,['_csrf'=>$csrf,'inspectionDate'=>'invalid'],$admin)['status'],'permission precedes fields');assertSameValue($before,$f->facts(),'denied mutation history exact');
    $f->insert($p.'fm2_pilot_role_permissions',['role_id'=>9201,'permission'=>'inspection.schedule']);
    foreach(['page=0','page=abc','page=99','status=invalid','q='.str_repeat('x',121),'q[]=bad']as$query){$before=$f->facts();$r=$h->request('GET','/pilot/objects?'.$query,[],$admin);assertSameValue(503,$r['status'],'invalid queue query fail closed');assertSameValue($before,$f->facts(),'invalid query unchanged');}
    $f->db->query("CREATE TRIGGER {$p}http_schedule_event_fault BEFORE INSERT ON {$p}fm2_pilot_inspection_schedule_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='private audit rejection'");
    $before=$f->facts();$r=$h->request('POST',$path,['_csrf'=>$csrf,'inspectionDate'=>'2099-09-13'],$admin);assertSameValue(503,$r['status'],'HTTP schedule fault503');assertSameValue($before,$f->facts(),'HTTP schedule/event transaction rollback');foreach(['private audit rejection','SQLSTATE',$h->dmlPassword]as$secret)assertSameValue(false,str_contains($r['body'],$secret),'no schedule infrastructure disclosure');$f->db->query("DROP TRIGGER {$p}http_schedule_event_fault");
    $owner=$f->queue();
    $logger = Yii::getLogger();
    $logger->flush();
    $owner->read(9101, '', '', 1);
    $metadata = array_filter($logger->getProfiling(), static fn(array $entry): bool =>
        str_contains(strtolower($entry['info']), 'information_schema.'));
    assertSameValue(5, count($metadata), 'one metadata query per schema dimension, not per table');
    $counts = array_values(array_filter($logger->getProfiling(), static fn(array $entry): bool =>
        str_starts_with($entry['info'], "SELECT COUNT(*) FROM `{$p}fm2_installation_cases`")));
    assertSameValue(1, count($counts), 'one unfiltered queue count');
    assertSameValue(false, str_contains($counts[0]['info'], 'fm2_assignment_orders'), 'count does not hydrate orders');
    $logger->flush();
    $owner->read(9101, '', 'installation', 1);
    $filtered = array_filter($logger->getProfiling(), static fn(array $entry): bool =>
        str_contains($entry['info'], "`{$p}fm2_checklist_operations`")
        && str_contains($entry['info'], "`{$p}fm2_installation_cases` c"));
    assertSameValue(1, count($filtered), 'filtered total and page share one checklist ranking');
    $empty = $owner->read(9101, 'no-matching-object', 'installation', 1);
    assertSameValue([[], 0, 1], [$empty['objects'], $empty['filters']['total'], $empty['filters']['pages']], 'empty filtered first page');
    try {
        $owner->read(9101, 'no-matching-object', 'installation', 2);
        throw new LogicException('missing filtered page accepted');
    } catch (RuntimeException $error) {
        assertSameValue('Page unavailable.', $error->getMessage(), 'empty filtered later page');
    }
    $f->db->query("ALTER TABLE {$p}fm2_pilot_inspection_schedules ADD unexpected_column INT NULL");
    try {
        $owner->read(9101, '', '', 1);
        throw new LogicException('schema drift accepted after warm read');
    } catch (RuntimeException $error) {
        assertSameValue('Queue schema unavailable.', $error->getMessage(), 'fresh schema check on each read');
    }
    $f->db->query("ALTER TABLE {$p}fm2_pilot_inspection_schedules DROP unexpected_column");
    $denied=static function(int $actor)use($owner,$f):void{$before=$f->facts();$reason=null;try{$owner->read($actor,'','',1);}catch(DomainException $e){$reason=$e->getMessage();}assertSameValue('ACCESS_DENIED',$reason,'public read owner exact authority');assertSameValue($before,$f->facts(),'read owner denial zero facts');};
    foreach([9401,0,999999]as$actor)$denied($actor);
    foreach([[0,'active'],[1,'invited'],[1,'blocked']]as[$status,$activation]){$h->auth->setUserState($status,$activation);$denied(9101);}$h->auth->setUserState(1,'active');
    $h->auth->setRoleStatus(0);$denied(9101);$h->auth->setRoleStatus(1);
    $f->db->query("UPDATE {$p}fm2_pilot_role_permissions SET permission='Objects.Read' WHERE role_id=9201 AND permission='objects.read'");$denied(9101);$f->db->query("UPDATE {$p}fm2_pilot_role_permissions SET permission='objects.read' WHERE role_id=9201 AND permission='Objects.Read'");
    $admin=[];assertSameValue(303,$h->login($admin)['status'],'fresh login after identity denial probes');
    // 51 rows with equal date prove stable ID tie ordering and page boundary.
    for($i=1;$i<=50;$i++)$f->object(451201+$i,6101+$i,'needs_assignment_order','2026-09-12','Синтетический адрес '.($i===50?'последняя страница':$i));
    $page=$owner->read(9101,'','',1);assertSameValue(50,count($page['objects']),'page1 fixed50');assertSameValue([451201,451250],[(int)$page['objects'][0]['id'],(int)$page['objects'][49]['id']],'stable ID ties');assertSameValue(['q'=>'','status'=>'','page'=>1,'pages'=>2,'total'=>51],$page['filters'],'pagination totals');
    $page=$owner->read(9101,'','',2);assertSameValue([451251],array_map('intval',array_column($page['objects'],'id')),'page2 last row');
    $page=$owner->read(9101,' последняя страница ','',1);assertSameValue([451251],array_map('intval',array_column($page['objects'],'id')),'trim query across entire set');
    $f->object(451252,6152,'needs_assignment_order','2026-09-12','Синтетический адрес дополнение');
    $r=$h->request('GET','/pilot/objects?q='.rawurlencode('Синтетический').'&status=needs_assignment_order&page=2',[],$admin);assertSameValue(200,$r['status'],'filtered page2 renders');
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$r['body']);$xp=new DOMXPath($dom);$count=$xp->query('//*[contains(concat(" ",normalize-space(@class)," ")," fm2-result-count ")]')->item(0);assertSameValue(true,$count!==null&&preg_match('/51\s/u',$count->textContent)===1,'rendered filtered total51');
    assertSameValue(1,$xp->query('//nav[contains(concat(" ",normalize-space(@class)," ")," shlz-pagination ") and @aria-label="Страницы объектов монтажа"]//ul[contains(concat(" ",normalize-space(@class)," ")," shlz-pagination__list ")]//a[@aria-current="page"]')->length,'INTENDED_RED shared object queue pagination');
    $pager=[];foreach($xp->query('//a[@href]')as$link){$url=html_entity_decode($link->getAttribute('href'));parse_str((string)parse_url($url,PHP_URL_QUERY),$query);if(isset($query['page']))$pager[]=$query;}assertSameValue(true,count($pager)>0,'real pager links');foreach($pager as$query){assertSameValue('Синтетический',$query['q']??null,'pager preserves q');assertSameValue('needs_assignment_order',$query['status']??null,'pager preserves status');}
    $searchForms=$xp->query('//form[.//input[@name="q"]]');assertSameValue(1,$searchForms->length,'one search form');$form=$searchForms->item(0);assertSameValue('get',strtolower($form->getAttribute('method')),'search GET');assertSameValue('/pilot/objects',$form->getAttribute('action'),'new search clean action');assertSameValue(0,$xp->query('.//*[@name="page"]',$form)->length,'new search does not carry old page');$control=$xp->query('.//*[@name="status"]',$form)->item(0);$selected=$control->nodeName==='select'?($xp->query('.//option[@selected]',$control)->item(0)??$xp->query('.//option',$control)->item(0)):$control;assertSameValue('needs_assignment_order',$selected?->getAttribute('value'),'actual filter selection retained');
    $r=$h->request('GET','/pilot/objects?q=no-matching-object',[],$admin);assertSameValue(true,str_contains($r['body'],'Объекты не найдены'),'rendered empty state');assertSameValue(true,str_contains($r['body'],'0 объектов'),'rendered zero total');assertSameValue(true,str_contains($r['body'],'href="/pilot/objects"'),'reset to unfiltered route');
    $f->object(451300,6200,'needs_assignment_order',null,'Буквально % _ \\ <script>alert(1)</script>');
    foreach(['%','_','\\','451300','REG-451300']as$query){$page=$owner->read(9101,$query,'',1);assertSameValue([451300],array_map('intval',array_column($page['objects'],'id')),'literal search '.$query);}
    $page=$owner->read(9101,'','',2);$last=end($page['objects']);assertSameValue(451300,(int)$last['id'],'NULL dates last');assertSameValue('Не указано',$last['plannedStartDate'],'unknown date not fabricated');
    $r=$h->request('GET','/pilot/objects?q=451300',[],$admin);assertSameValue(false,str_contains($r['body'],'<script>alert(1)</script>'),'escape data');assertSameValue(true,str_contains($r['body'],'&lt;script&gt;'),'escaped literal present');
    $page=$owner->read(9101,'no matching fixture','',1);assertSameValue([],$page['objects'],'empty objects');assertSameValue(1,$page['filters']['pages'],'empty single page');
    $f->db->query("UPDATE {$p}fm2_pilot_object_details SET content_sha256=REPEAT('0',64) WHERE object_id=451300");assertSameValue([],$owner->read(9101,'451300','',1)['objects'],'bad lineage hash excluded');
    foreach(['ordadr_address','entrance']as$column){$saved=(string)$f->db->query("SELECT $column FROM fm_maintable WHERE id=451201")->fetch_column();$f->db->query("UPDATE fm_maintable SET $column='' WHERE id=451201");$before=$f->facts();assertSameValue(503,$h->request('GET','/pilot/objects?q=451201',[],$admin)['status'],'empty mandatory requisite '.$column);assertSameValue($before,$f->facts(),'mandatory invalid unchanged');$restore=$f->db->prepare("UPDATE fm_maintable SET $column=? WHERE id=451201");$restore->bind_param('s',$saved);$restore->execute();}
    $f->db->query("UPDATE {$p}fm2_installation_cases SET process_state='unsupported' WHERE id=6101");$before=$f->facts();assertSameValue(503,$h->request('GET','/pilot/objects?q=451201',[],$admin)['status'],'unsupported process state');assertSameValue($before,$f->facts(),'unsupported state unchanged');$f->db->query("UPDATE {$p}fm2_installation_cases SET process_state='working' WHERE id=6101");
    $f->db->query("UPDATE {$p}fm2_installation_cases SET opened_at=NULL WHERE id=6101");$before=$f->facts();$r=$h->request('GET','/pilot/objects?q=451201',[],$admin);assertSameValue(503,$r['status'],'partial opening tuple unavailable');assertSameValue($before,$f->facts(),'malformed not repaired');
    foreach(['SQLSTATE',$h->dmlPassword,'Stack trace','fm2_installation_cases']as$secret)assertSameValue(false,str_contains($r['body'],$secret),'generic503');
    echo "PASS: YII2-OBJECT-QUEUE-001 real queue HTTP and read matrix\n";
}finally{if($f instanceof ObjectQueueFixture)$f->close();}
