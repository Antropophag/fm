<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/PreopeningFixture.php';
use FMonitor2\InstallationProcess\RskrKey;

$f = new PreopeningFixture(dirname(__DIR__,2));
try {
    $db = $f->db;
    $p = $f->p;
    $h = $f;
    foreach ([451202,451203] as $object) {
        $f->insert($p.'fm_maintable',['id'=>$object,'regnumber'=>'REG-'.$object,'ordadr_address'=>'Другой дом','entrance'=>'2']);
    }
    $id = 4512;
    $scope = RskrKey::scope('DEMO','2035');
    $key = RskrKey::object($scope,'TEST-4512','10');
    $stamp = '2025-01-03T00:00:00Z';
    $proof = ['reg'=>'TEST-4512','unom'=>'10'];
    // Карточка загружена штатным снимком без строки промежуточного адресного импорта.
    $snapshot = json_decode($db->query("SELECT payload_json FROM {$p}fm2_pilot_object_details WHERE object_id=4512")->fetch_column(),true,flags:JSON_THROW_ON_ERROR);
    $snapshot['contract'] = ['number'=>'DEMO'];
    $snapshot['addressIdentity'] = ['unom'=>'10','houseFiasId'=>'demo'];
    foreach (['year'=>2035,'regnumber'=>'TEST-4512','unom'=>'10'] as $name=>$value) {
        $snapshot['fields'][$name] = ['raw'=>$value,'display'=>(string)$value];
    }
    $json = json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512")
        ->execute([$json,hash('sha256',$json)]);
    $sources = array_fill_keys(['plan','08','05','tmc','01','КР'],hash('sha256','demo'));
    $format = 'rskr-plan-08-05-tmc/v3';
    $f->insert($p.'fm2_rskr_batches',['id'=>1,'scope_hash'=>$scope,'source_hash'=>RskrKey::sources($format,$sources),
        'snapshot_at'=>$stamp,'received_at'=>$stamp,'actor_id'=>9101,'metadata'=>json_encode([
            'format'=>$format,'sources'=>$sources,'contract'=>'DEMO','year'=>'2035','snapshot'=>$stamp])]);
    $f->insert($p.'fm2_rskr_binding_events',['scope_hash'=>$scope,'object_hash'=>$key,'object_id'=>$id,'revision'=>1,
        'decision'=>'auto','actor_id'=>9101,'batch_id'=>1,'occurred_at'=>$stamp,'evidence'=>json_encode($proof+['reason'=>'PRIVATE'])]);
    $design = ['contractStart'=>'2024-08','contractEnd'=>'2024-09-10','plan08Start'=>'2024-08-01',
        'plan08End'=>'2024-09-10','psdPlanStart'=>'2024-08-01','psdPlanEnd'=>'2024-09-10',
        'psdActualStart'=>null,'psdActualEnd'=>null,'act'=>true,'firstAct'=>'2024-09-16','lastAct'=>'2024-09-16',
        'tzkPlanStart'=>null,'tzkPlanEnd'=>null,'tzkActualStart'=>null,'tzkActualEnd'=>null];
    $f->insert($p.'fm2_rskr_observations',['batch_id'=>1,'plan_line'=>4,'work_kind'=>'design','object_hash'=>$key,
        'status'=>'exact','evidence'=>json_encode($proof+['kind'=>'design','workId'=>'9101','line'=>4,
            'line08'=>8,'line05'=>11,'status'=>'exact','facts'=>$design])]);
    $facts = ['result'=>'matched','lines'=>[4],'psdStatus'=>'Замечания <abc>','psdChanged'=>'2025-01-01T10:30:00',
              'tzkStatus'=>null,'tzkChanged'=>null,
              'operations'=>['planStart'=>'2024-11-03','planEnd'=>'2024-12-10','actualStart'=>'2024-11-15',
                  'actualEnd'=>'2024-12-12','progress'=>95,'status'=>'Завершена (оплачена)',
                  'firstAct'=>'2024-12-14','lastAct'=>'2024-12-14',
                  'events'=>[['type'=>'pause','date'=>'2024-11-19','reason'=>'Доступ <закрыт>']],
                  'documents'=>[['type'=>'Акт ввода лифта в эксплуатацию','date'=>'2024-12-15','number'=>'Д-001',
                      'status'=>'Новый','created'=>'2024-12-16']]]];
    $f->insert($p.'fm2_rskr_observations',['batch_id'=>1,'plan_line'=>4,'work_kind'=>'replacement','object_hash'=>$key,
        'status'=>'exact','evidence'=>json_encode($proof+['kind'=>'replacement','workId'=>'9102','line'=>4,'line08'=>9,'line05'=>12,'status'=>'exact','facts'=>$facts])]);
    $scopeConfig = ['enabled'=>true,'contract'=>'DEMO','year'=>'2035','users'=>[
        18=>['objects'=>[$id,451202],'diagnostics'=>true],95=>['objects'=>[451202]]]];
    $file = $f->base->control.'/rskr-view.json';
    file_put_contents($file,json_encode($scopeConfig));
    chmod($file,0600);
    $h->start(['FMONITOR_SESSION_STATE_ROOT'=>$f->base->control]);
    $owner=[]; $other=[];
    $h->login($owner);
    $h->login($other,95);
    $before = $f->facts();
    foreach (['/pilot/objects/4512','/pilot/address-register'] as $url) {
        $response = $h->request('GET',$url,[],$owner);
        assertSameValue(200,$response['status'],'authorized view '.$url);
        foreach (['Замечания &lt;abc&gt;','01.08.2024 — 10.09.2024','16.09.2024','01.01.2025 10:30','03.01.2025 00:00 UTC','Статусы · ТМЦ'] as $text) {
            assertSameValue(true,str_contains($response['body'],$text),'visible: '.$text.' on '.$url);
        }
        assertSameValue(false,str_contains($response['body'],'PRIVATE'),'no private evidence');
        $card = $url === '/pilot/objects/4512';
        foreach (['id="object-tab-rskr"','id="object-panel-rskr"','Договор DEMO','Завершена (оплачена)',
                  '95%', 'Доступ &lt;закрыт&gt;', 'Акт ввода лифта в эксплуатацию','Д-001','15.12.2024'] as $label) {
            assertSameValue($card,str_contains($response['body'],$label),'only on card: '.$label);
        }
        if ($card) assertSameValue(false,str_contains($response['body'],'<h2>ТЗК</h2>'),'hide unknown TЗК');
        $limited = $h->request('GET',$url,[],$other);
        assertSameValue(200,$limited['status'],'other user still has normal FM access');
        assertSameValue(false,str_contains($limited['body'],'Замечания &lt;abc&gt;'),'object scope');
        assertSameValue(false,str_contains($limited['body'],'Нет привязки'),'diagnostics restricted');
        foreach (['id="object-tab-rskr"','id="object-panel-rskr"','Сведения из РСКР ещё не загружены'] as $label) {
            assertSameValue($card,str_contains($limited['body'],$label),'empty state only in card');
        }
        foreach (['Договор DEMO','Д-001','Доступ &lt;закрыт&gt;'] as $label) {
            assertSameValue(false,str_contains($limited['body'],$label),'operations scope');
        }
    }
    $filtered = $h->request('GET','/pilot/address-register?rskr=remarks',[],$owner);
    assertSameValue(200,$filtered['status'],'remarks filter');
    assertSameValue(true,str_contains($filtered['body'],'TEST-4512'),'remarks included');
    assertSameValue(false,str_contains($filtered['body'],'REG-451202'),'unbound excluded');
    $missing = $h->request('GET','/pilot/address-register?rskr=incomplete',[],$owner);
    assertSameValue(true,str_contains($missing['body'],'Нет привязки'),'operator diagnostic');
    assertSameValue(false,str_contains($missing['body'],'TEST-4512'),'unknown actual dates alone do not mark incomplete');
    assertSameValue(false,str_contains($missing['body'],'REG-451203'),'out of scope excluded');
    assertSameValue(400,$h->request('GET','/pilot/address-register?rskr=all',[],$owner)['status'],'no arbitrary scope');
    unlink($file);
    assertSameValue(403,$h->request('GET','/pilot/address-register?rskr=remarks',[],$owner)['status'],'no filter after disabling');
    $disabled = $h->request('GET','/pilot/objects/4512',[],$owner);
    assertSameValue(200,$disabled['status'],'disabled card');
    foreach (['id="object-tab-rskr"','aria-controls="object-panel-rskr"','Сведения из РСКР ещё не загружены'] as $label) {
        assertSameValue(true,str_contains($disabled['body'],$label),'tab remains when disabled');
    }
    assertSameValue(false,str_contains($disabled['body'],'Замечания &lt;abc&gt;'),'disabled');
    assertSameValue($before,$f->facts(),'read-only');
} finally {
    $f->close();
}
