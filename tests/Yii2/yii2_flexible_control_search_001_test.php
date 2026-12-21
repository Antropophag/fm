<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require __DIR__.'/InspectionFixture.php';
// FLEXIBLE-ADDRESS-SEARCH-001: active construction-control HTTP and real actor filters.
$f=null;
try{$f=new InspectionFixture(dirname(__DIR__,2));$f->open();$f->queueFixtures();$h=$f->http;$p=$h->p;
$h->db->query("UPDATE {$p}fm_maintable SET ordadr_address='ул. Берёзовая, д.12, корп.2',entrance='3' WHERE id=4512");
$h->db->query("UPDATE {$p}fm_maintable SET ordadr_address='ул. Берёзовая, д.112, корп.2',entrance='3' WHERE id=4513");
$before=$h->facts();foreach(['березовая 12 2 3','к2 березовя п3 д12','д12к2п3']as$q){$r=$f->page('/pilot/construction-control?ownership=all&query='.rawurlencode($q));assertSameValue(200,$r['status'],'control status');preg_match_all('/data-object-id="(\d+)"/',$r['body'],$m);assertSameValue(['4512'],$m[1],'INTENDED_RED control structured search '.$q);}
$r=$f->page('/pilot/construction-control?ownership=all&query='.rawurlencode('березовая д12 п13'));assertSameValue(false,str_contains($r['body'],'data-object-id="4512"'),'entrance exact');
foreach(['CONTROL-4512',$h->db->query("SELECT regnumber FROM {$p}fm_maintable WHERE id=4512")->fetch_column()]as$needle){$r=$f->page('/pilot/construction-control?ownership=all&query='.rawurlencode($needle));assertSameValue(true,str_contains($r['body'],'data-object-id="4512"'),'control preserves number search');}
$h->db->query("UPDATE {$p}fm_maintable SET ordadr_address='ул. Берёзовая, д.12, корп.2',entrance='3' WHERE id=4513");
$r=$f->page('/pilot/construction-control?ownership=mine&query='.rawurlencode('березовая 12 2 3'));preg_match_all('/data-object-id="(\d+)"/',$r['body'],$m);assertSameValue(['4512'],$m[1],'same address owned positive + foreign negative');
$h->db->query("UPDATE {$p}fm_maintable SET ordadr_address='ул. Берёзовая, д.112, корп.2',entrance='3' WHERE id=4513");assertSameValue($before,$h->facts(),'control search no facts');

// CONTROL-EFFECTIVE-NUMBER-001: the same public reads consume effective numbers.
$h->db->query("UPDATE {$p}fm_maintable SET zavnumber=NULL WHERE id=4512");
$h->insert($p.'fm2_object_detail_edits',['object_id'=>4512,'revision'=>1,'values_json'=>json_encode(['zavnumber'=>'54598.26']),'updated_at_utc'=>'2026-12-20 18:51:58','updated_by_user_id'=>18]);
$h->insert($p.'fm2_bitrix_order_document_links',['source_folder_id'=>954598,'source_folder_name'=>'Актуальные чертежи','order_number'=>'54598.26','url'=>'https://bitrix24public.com/effective-54598']);
$h->insert($p.'fm2_equipment_fact_current',['object_id'=>4512,'readiness_date'=>'2026-10-26','first_shipment_date'=>'2026-10-12','full_shipment_date'=>'2026-11-03','source'=>'1c_erp','source_order_hmac'=>str_repeat('a',64),'last_successful_run_id'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','last_successful_observed_at'=>'2026-12-20 18:53:29']);
$failures=[];
$check=static function($expected,$actual,string$label)use(&$failures):void{if($expected!==$actual)$failures[]=$label;};
$row=static function(string$html):string{preg_match('/<tr[^>]*data-object-id="4512"[^>]*>.*?<\/tr>/s',$html,$m);return$m[0]??'';};
$snapshot=static function()use($h,$p):array{$out=[];foreach(['fm_maintable','fm2_object_detail_edits','fm2_equipment_fact_current','fm2_factory_number_link_events','fm2_object_detail_edit_events']as$table)$out[$table]=$h->db->query("SELECT * FROM {$p}{$table}")->fetch_all(MYSQLI_ASSOC);return[$out,$h->facts()];};
foreach([
    [null,['zavnumber'=>'54598.26'],'54598.26','https://bitrix24public.com/effective-54598'],
    ['CONTROL-4512',['zavnumber'=>'54598.26'],'54598.26','https://bitrix24public.com/effective-54598'],
    ['CONTROL-4512',['zavnumber'=>null],null,null],
    ['CONTROL-4512',['stops'=>12],'CONTROL-4512','https://bitrix24public.com/control-4512'],
]as[$legacy,$edits,$expectedNumber,$expectedLink]){
    $h->db->prepare("UPDATE {$p}fm_maintable SET zavnumber=? WHERE id=4512")->execute([$legacy]);
    $h->db->prepare("UPDATE {$p}fm2_object_detail_edits SET values_json=? WHERE object_id=4512")->execute([json_encode($edits)]);
    $saved=$snapshot();
    foreach(['all','mine']as$ownership){
        $response=$f->page('/pilot/construction-control?ownership='.$ownership);
        $check(200,$response['status'],'effective queue status');$html=$row($response['body']);
        $check(true,str_contains($html,$expectedNumber===null?'Заводской номер не указан':'Зав. № '.$expectedNumber),'effective displayed number '.json_encode($edits));
        $check(true,str_contains($html,'Полностью отгружен, 03.11.2026'),'existing shipment unchanged');
        foreach(['54598.26','CONTROL-4512']as$number){
            $search=$f->page('/pilot/construction-control?ownership='.$ownership.'&query='.rawurlencode($number));
            $check(200,$search['status'],'effective search status');
            $check($number===$expectedNumber,str_contains($search['body'],'data-object-id="4512"'),'effective search '.$number.' '.json_encode($edits));
        }
        foreach(['https://bitrix24public.com/effective-54598','https://bitrix24public.com/control-4512']as$link)$check($link===$expectedLink,str_contains($html,$link),'queue effective documents '.$link);
    }
    $checklist=$f->page('/pilot/construction-control/objects/4512/checklist');
    $check(200,$checklist['status'],'effective checklist status');
    preg_match('/<(?:a|span) class="fm2-check-order-(?:link|number)"[^>]*>([^<]*)<\/(?:a|span)>/u',$checklist['body'],$numberMatch);
    $check($expectedNumber,isset($numberMatch[1])?html_entity_decode($numberMatch[1],ENT_QUOTES|ENT_HTML5,'UTF-8'):null,'checklist displayed effective number '.json_encode($edits));
    foreach(['https://bitrix24public.com/effective-54598','https://bitrix24public.com/control-4512']as$link)$check($link===$expectedLink,str_contains($checklist['body'],$link),'checklist effective documents '.$link);
    $check($saved,$snapshot(),'reads preserve all source edits equipment and events');
}
$guest=[];$saved=$snapshot();
$check(303,$h->request('GET','/pilot/construction-control',[],$guest)['status'],'guest queue denied');
$check(303,$h->request('GET','/pilot/construction-control/objects/4512/checklist',[],$guest)['status'],'guest checklist denied');
$check($saved,$snapshot(),'denied GET has no facts');
if($failures!==[]){foreach($failures as$failure)fwrite(STDERR,"INTENDED_RED CONTROL-EFFECTIVE-NUMBER-001: {$failure}\n");throw new TestFailure('effective number acceptance failed');}
echo "PASS: CONTROL-EFFECTIVE-NUMBER-001 queue search checklist documents and source preservation\n";
echo "PASS: FLEXIBLE-ADDRESS-SEARCH-001 construction control\n";
}finally{if($f instanceof InspectionFixture)$f->close();}
