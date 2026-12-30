<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/ObjectQueueFixture.php';
// SEARCH-SUGGESTIONS-001 A1-A6: real authorized HTTP, beyond-page matches and read-only facts.
$f=null;
try {
    $f=new ObjectQueueFixture(dirname(__DIR__,2));$db=$f->db;$p=$f->p;
    $db->query("INSERT IGNORE INTO {$p}fm2_pilot_role_permissions(role_id,permission) VALUES(9201,'otiz.manage'),(9201,'construction_control.read')");
    for($i=1;$i<=60;$i++){$f->object(510000+$i,6500+$i,'working',address:'Берёзовая ул. 12');$f->order(8500+$i,6500+$i,1,7301);}
    $f->object(510101,6601,'working',address:'Лесная ул. 9');$f->order(8601,6601,1,7301);
    $house='г. Москва, Северо-Восточный административный округ, муниципальный округ Марьина Роща, 4-я улица Марьиной Рощи, дом 15';
    $longAddress=$house.', корпус 2, строение 3';
    $addresses=[
        510102=>$longAddress,
        510103=>$house.'/12',
        510104=>$house.'/123',
        510105=>$longAddress,
    ];
    assertSameValue([139,120,121,139],array_map('mb_strlen',array_values($addresses)),'queue search boundary fixture');
    foreach($addresses as $id=>$address){
        $entrance=$id-510100;
        $f->object($id,6600+$entrance,address:$address);
        $db->query("UPDATE fm_maintable SET entrance=$entrance WHERE id=$id");
    }
    $db->query('UPDATE fm_maintable SET regnumber=NULL WHERE id BETWEEN 510102 AND 510104');
    $db->query("UPDATE {$p}fm2_workforce_catalog SET fio='Иванов Иван' WHERE installer_tab_id=7001");
    $db->query("UPDATE {$p}fm2_workforce_catalog SET fio='Петров Пётр' WHERE installer_tab_id=7002");
    $db->query("UPDATE {$p}fm2_assignment_orders SET registration_number=CONCAT('ORDER-',id) WHERE status='registered'");
    $db->query("UPDATE fm_maintable SET entrance='7' WHERE id=510101");
    $db->query('CREATE TABLE suggest_fm_maintable LIKE fm_maintable');$db->query('INSERT INTO suggest_fm_maintable SELECT * FROM fm_maintable');
    $calculationOwner=new FMonitor2\Otiz\OtizSettlementV2($f->connection(),$p,static fn()=>'2026-11-30T10:00:00+03:00',static fn(int $id):array=>['decision'=>'allow'],'suggest_');
    $draft=$calculationOwner->createDraft(9101,['reportDate'=>'2026-11-30','recipientPolicyVersion'=>'reserved-shares-v1','objects'=>[['objectId'=>510101,'regnumber'=>'REG-510101','address'=>'Лесная ул. 9','fundCents'=>1000000,'confirmedBp'=>1000,'acceptedBp'=>0,'entitlements'=>[['sourceKind'=>'checklist','sourceId'=>'suggestion-fixture','sourceRevision'=>'1','kind'=>'progress','recognitionDate'=>'2026-11-20','grossCents'=>100000]],'recipients'=>[['employeeId'=>'7001','tabNumber'=>'07001','name'=>'Иванов Иван','weight'=>100,'employment'=>'employed']]]]],'00000000-0000-4000-8000-000000005101');
    $calculationId=$draft['calculationId'];
    $state=$f->http->artifacts.'/state';mkdir($state,0700);
    $h=$f->http;$h->start(extraEnvironment:['FMONITOR_SESSION_STATE_ROOT'=>$state,'FMONITOR_LEGACY_TABLE_PREFIX'=>'suggest_']);
    $cookies=[];assertSameValue(303,$h->login($cookies)['status'],'login');
    $headers=['X-FMonitor-Search: 1'];
    $routes=['/pilot/objects?','/pilot/address-register?','/pilot/completion-register?mode=all&','/pilot/otiz?','/pilot/otiz/objects?','/pilot/construction-control?ownership=all&'];
    $before=$f->facts();
    $filtered='/pilot/objects?status=needs_assignment_order&q=';
    $matches=$h->request('GET',$filtered.rawurlencode('Марьина'),[],$cookies,$headers);
    assertSameValue(200,$matches['status'],'long address suggestions');
    $choices=json_decode($matches['body'],true,flags:JSON_THROW_ON_ERROR)['suggestions'];
    foreach($addresses as $id=>$address){
        $entrance=$id-510100;
        $items=array_values(array_filter($choices,static fn($item)=>str_contains($item['label'],$address)&&str_contains($item['label'],'подъезд '.$entrance)));
        assertSameValue(1,count($items),'full address and entrance '.$id);
        $value=$items[0]['value'];
        if($id===510105)assertSameValue('REG-510105',$value,'registration takes priority');
        if($id===510103)assertSameValue($address,$value,'120 characters still fit');
        $list=$h->request('GET',$filtered.rawurlencode($value),[],$cookies);
        assertSameValue(200,$list['status'],'submitted suggestion '.$id);
        assertSameValue(true,$value!==''&&mb_strlen($value)<=120&&str_contains($list['body'],'href="/pilot/objects/'.$id.'"'),'selected object found '.$id);
    }
    foreach($routes as$route){
        $key=str_contains($route,'construction-control')?'query':'q';
        $url=$route.$key.'='.rawurlencode('Лес');
        $r=$h->request('GET',$url,[],$cookies,$headers);
        assertSameValue(200,$r['status'],'suggestions status '.$route);
        assertSameValue(true,str_contains($r['headers']['content-type'][0]??'','application/json'),'INTENDED_RED suggestions JSON '.$route);
        $body=json_decode($r['body'],true,flags:JSON_THROW_ON_ERROR);
        assertSameValue(['suggestions'],array_keys($body),'minimal projection '.$route);
        assertSameValue(['REG-510101'],array_column($body['suggestions'],'value'),'tail candidate '.$route);
        $label=$body['suggestions'][0]['label'];
        assertSameValue(true,str_contains($label,'REG-510101')&&str_contains($label,'Лесная ул. 9'),'registration and current address label '.$route);
        if(!str_contains($route,'otiz'))assertSameValue(1,preg_match('/подъезд\s*7/iu',$label),'supplied entrance label '.$route);
        assertSameValue(true,str_contains(implode(',',$r['headers']['cache-control']??[]),'no-store'),'no cache '.$route);
        assertSameValue(true,str_contains(strtolower(implode(',',$r['headers']['vary']??[])),'x-fmonitor-search'),'vary '.$route);
        $html=$h->request('GET',$url,[],$cookies);
        assertSameValue(true,str_contains($html['body'],'data-search-suggestions'),'INTENDED_RED opt-in main input '.$route);
        assertSameValue(true,str_contains($html['body'],'REG-510101'),'HTML fallback '.$route);
        $many=$h->request('GET',$route.$key.'='.rawurlencode('Берё'),[],$cookies,$headers);
        $suggestions=json_decode($many['body'],true,flags:JSON_THROW_ON_ERROR)['suggestions'];
        assertSameValue(10,count($suggestions),'bounded candidates '.$route);
        assertSameValue(10,count(array_unique(array_column($suggestions,'value'))),'unique candidates '.$route);
        foreach(['','Л','НетТакогоАдреса']as$q){$empty=$h->request('GET',$route.$key.'='.rawurlencode($q),[],$cookies,$headers);assertSameValue([],json_decode($empty['body'],true,flags:JSON_THROW_ON_ERROR)['suggestions'],'empty/minimum '.$route);}
        $guest=[];assertSameValue(303,$h->request('GET',$url,[],$guest,$headers)['status'],'anonymous denial '.$route);
    }
    $r=$h->request('GET','/pilot/objects?q='.rawurlencode('Лес').'&status=completed',[],$cookies,$headers);
    assertSameValue([],json_decode($r['body'],true,flags:JSON_THROW_ON_ERROR)['suggestions'],'status restricts suggestions');
    $r=$h->request('GET','/pilot/installers?q='.rawurlencode('Иван'),[],$cookies,$headers);
    $items=json_decode($r['body'],true,flags:JSON_THROW_ON_ERROR)['suggestions'];
    assertSameValue(['Иванов Иван'],array_column($items,'value'),'searchable employee value');
    $employeeHtml=$h->request('GET','/pilot/installers?q='.rawurlencode($items[0]['value']),[],$cookies);assertSameValue(true,str_contains($employeeHtml['body'],'data-search-suggestions')&&str_contains($employeeHtml['body'],'Иванов Иван'),'employee control and usable choice');
    assertSameValue(1,count($items),'employee prefix');assertSameValue(true,str_contains($items[0]['label'],'Иванов Иван')&&str_contains($items[0]['label'],'7001'),'employee name and tab label');
    assertSameValue(false,str_contains($r['body'],'Петров'),'nonmatching employee absent');
    $r=$h->request('GET','/pilot/installers?q='.rawurlencode('Иван').'&status=dismissed',[],$cookies,$headers);
    assertSameValue([],json_decode($r['body'],true,flags:JSON_THROW_ON_ERROR)['suggestions'],'employee status preserved');
    assertSameValue(400,$h->request('GET','/pilot/installers?q%5B%5D=x',[],$cookies,$headers)['status'],'malformed query denied');
    $calcUrl='/pilot/otiz/calculations/'.$calculationId;
    foreach([['objects','Лес','REG-510101'],['employees','Иван','Иванов Иван']]as[$group,$q,$value]){$r=$h->request('GET',$calcUrl.'?group='.$group.'&q='.rawurlencode($q),[],$cookies,$headers);assertSameValue([$value],array_column(json_decode($r['body'],true,flags:JSON_THROW_ON_ERROR)['suggestions'],'value'),'saved group');$html=$h->request('GET',$calcUrl.'?group='.$group.'&q='.rawurlencode($value),[],$cookies);assertSameValue(true,str_contains($html['body'],'data-search-suggestions')&&str_contains($html['body'],$value),'saved control/choice');}
    foreach(['/pilot/installers',$calcUrl]as$route)foreach(['','И']as$q){$r=$h->request('GET',$route.'?q='.rawurlencode($q),[],$cookies,$headers);assertSameValue([],json_decode($r['body'],true,flags:JSON_THROW_ON_ERROR)['suggestions'],'minimum query all entity types');}
    $guest=[];foreach(['/pilot/installers?q=%D0%98%D0%B2%D0%B0%D0%BD','/pilot/otiz/objects?q=%D0%9B%D0%B5%D1%81',$calcUrl.'?q=%D0%9B%D0%B5%D1%81']as$url)assertSameValue(303,$h->request('GET',$url,[],$guest,$headers)['status'],'guest boundaries '.$url);
    assertSameValue($before,$f->facts(),'all suggestion reads preserve domain facts');
    $denied=[];$h->login($denied,'ordinary.person@shlz.ru');
    foreach(['/pilot/objects?q=%D0%9B%D0%B5%D1%81','/pilot/address-register?q=%D0%9B%D0%B5%D1%81','/pilot/completion-register?q=%D0%9B%D0%B5%D1%81','/pilot/otiz?q=%D0%9B%D0%B5%D1%81','/pilot/otiz/objects?q=%D0%9B%D0%B5%D1%81',$calcUrl.'?q=%D0%9B%D0%B5%D1%81','/pilot/construction-control?query=%D0%9B%D0%B5%D1%81']as$url)assertSameValue(403,$h->request('GET',$url,[],$denied,$headers)['status'],'authorized projection denial '.$url);
    assertSameValue(200,$h->request('GET','/pilot/installers?q=%D0%98%D0%B2%D0%B0%D0%BD',[],$denied,$headers)['status'],'all active roles retain directory read');
    $browserBefore=$f->facts();
    $config=$h->artifacts.'/suggestions-browser.json';file_put_contents($config,json_encode(['origin'=>'http://127.0.0.1:'.$h->server['port'],'cookies'=>$cookies,'calculationId'=>$calculationId,'artifacts'=>$h->artifacts,'playwright'=>getenv('FMONITOR_TEST_PLAYWRIGHT_MODULE')?:dirname($f->root).'/shlz-ui/node_modules/playwright'],JSON_THROW_ON_ERROR));chmod($config,0600);
    $pipes=[];$process=proc_open([getenv('FMONITOR_TEST_NODE_BINARY')?:'node',__DIR__.'/search_suggestions_browser.cjs',$config],[0=>['file','/dev/null','r'],1=>['file',$h->artifacts.'/browser.log','w'],2=>['file',$h->artifacts.'/browser.log','a']],$pipes,$f->root);
    assertSameValue(0,proc_close($process),'browser '.file_get_contents($h->artifacts.'/browser.log'));
    unlink($config);assertSameValue($browserBefore,$f->facts(),'browser suggestions and submissions preserve domain facts');
    echo 'PASS: SEARCH-SUGGESTIONS-001 HTTP and browser; artifacts '.$h->artifacts."\n";
} finally {if($f instanceof ObjectQueueFixture)$f->close();}
