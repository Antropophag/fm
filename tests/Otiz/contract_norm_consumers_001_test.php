<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';
use FMonitor2\Tests\Support\ContractNormFixture as N;
use FMonitor2\Otiz\{MariaDbNativePremiumInputs,PremiumCalculationV2,SnapshotPublication,MariaDbSnapshotStore};
// ASSIGNMENT-ORDER-DOCUMENT-TEMPLATES-001 A8: native monetary inputs, published snapshots and real card.
$f=new InspectionFixture(dirname(__DIR__,2));try{
 $h=$f->http;$db=$h->db;$p=$h->p;FMonitor2\Tests\Support\DeadlineCertificateFixture::grants($db,$p);FMonitor2\Tests\Support\OtizContractFixture::seed($h,null);
 $h->start();$cookies=[];assertSameValue(303,$h->login($cookies)['status'],'FKR authenticated');assertSameValue(303,$h->selection($cookies,ids:[7001,7002])['status'],'crew selected');
 $metadata=['csrfToken'=>$h->token($cookies),'requestId'=>'76161616-1616-4616-8616-000000000201','mode'=>'initial','appendixStartDate'=>'2026-08-13','externalDocumentNumber'=>'AP-TEST-ORDER','rootOriginalId'=>null,'targetRevisionId'=>null,'expectedCurrentRevisionId'=>null,'correctionReason'=>null,'originalFilename'=>'signed.pdf'];assertSameValue(201,$h->upload($cookies,$metadata)['status'],'open from signed original');
 $db->query("UPDATE {$p}fm_maintable SET workdatestart='2026-01-01',plan_finish_date='2026-12-31' WHERE id=4512");$payload=json_decode($db->query("SELECT payload_json FROM {$p}fm2_pilot_object_details WHERE object_id=4512")->fetch_column(),true,flags:JSON_THROW_ON_ERROR);foreach(['stops'=>7,'weight'=>630,'pitmaterial'=>'41','lift_type'=>'пассажирский']as$k=>$v)$payload['fields'][$k]=['raw'=>$v,'display'=>(string)$v];$j=json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512")->execute([$j,hash('sha256',$j)]);
 $h->login($f->cookies,73);$page=$f->page();$op=InspectionFixture::operation();$op['deviceTime']='2026-09-14T10:00:00+03:00';InspectionFixture::result($f->send($op,InspectionFixture::csrf($page)),200,'accepted');$db->query("UPDATE {$p}fm2_checklist_operations SET server_received_at='2026-09-14T11:00:00+03:00'");
 // Model a historical case already opened before the contractual term became mandatory.
 $db->query("DELETE FROM {$p}fm2_process_events WHERE installation_case_id=6101 AND event_type='contract_norm_recorded'");
 assertSameValue(1,$db->affected_rows,'remove only the test prerequisite after opening');
 $clock=static fn()=>'2026-12-16T08:00:00Z';$reader=new MariaDbNativePremiumInputs($db,$p,null,$clock);if(getenv('FMONITOR_FIXTURE_REACHABILITY')==='contract-norm-consumers-fixture'){assertSameValue(200,$h->request('GET','/pilot/objects/4512',[],$cookies)['status'],'real card reachable');assertSameValue(1,count($reader->forDate('2026-10-10')),'native financial fixture reachable');echo "FIXTURE_REACHABLE: contract-norm-consumers-fixture\n";exit(0);}$missing=$reader->forDate('2026-10-10')[0];assertSameValue(null,$missing['operands'],'INTENDED_RED no fallback from complete plan dates');assertSameValue(true,str_contains(json_encode($missing['issues']),'CONTRACT_NORM_MISSING'),'explicit missing norm diagnostic');
 $card=$h->request('GET','/pilot/objects/4512',[],$cookies);assertSameValue(true,str_contains($card['body'],'Не указан в адресном перечне'),'card missing norm text');
 $record=N::record($db,$p,50);$row=$reader->forDate('2026-10-10')[0];assertSameValue([],$row['issues'],'norm completes inputs');assertSameValue('2026-10-01',$row['deadline'],'inclusive independent AP norm');assertSameValue(50,$row['sourceEvidence']['contractualPeriod']['normDays'],'source norm');assertSameValue(true,str_contains(json_encode($row['sourceEvidence']),str_repeat('a',64)),'AP hash retained in source evidence');
 $math=PremiumCalculationV2::calculate($row['operands'],['closures'=>[],'actualPayouts'=>[]]);assertSameValue(9,$math['daysLate'],'Oct10 vs Oct1 = nine calendar days');
 $pub=new SnapshotPublication(new MariaDbSnapshotStore($db,$p),fn(string$d)=>$reader->forDate($d),$clock);$savedId=$pub->buildAndPublish(96,'2026-10-10','76161616-1616-4616-8616-000000000202');$saved=$pub->read(96,$savedId);
 $card=$h->request('GET','/pilot/objects/4512',[],$cookies);$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$card['body']);$field=(new DOMXPath($dom))->query('//*[@data-contractual-period]/dd');assertSameValue(1,$field->length,'one normative card field');assertSameValue('50 календарных дней',trim($field[0]->textContent),'card same AP norm with explicit units');assertSameValue(true,str_contains($card['body'],'01.10.2026'),'card inclusive deadline');
 N::record($db,$p,60,2,1);$new=$reader->forDate('2026-10-10')[0];assertSameValue('2026-10-11',$new['deadline'],'new reader observes changed norm');assertSameValue($saved,$pub->read(96,$savedId),'published snapshot not recalculated by source update');
 $db->query("UPDATE {$p}fm_maintable SET workdatestart=NULL,plan_finish_date=NULL WHERE id=4512");assertSameValue('2026-10-11',$reader->forDate('2026-10-10')[0]['deadline'],'plan pair unnecessary for contractual norm');
 $event=$db->query("SELECT id,payload_json FROM {$p}fm2_process_events WHERE event_type='contract_norm_recorded' ORDER BY id DESC LIMIT 1")->fetch_assoc();$payload=json_decode($event['payload_json'],true,flags:JSON_THROW_ON_ERROR);$payload['previousEventId']=0;$db->prepare("UPDATE {$p}fm2_process_events SET payload_json=? WHERE id=?")->execute([json_encode($payload),$event['id']]);$state=N::facts($db,$p);$invalid=$reader->forDate('2026-10-10')[0];assertSameValue(null,$invalid['operands'],'corrupt norm blocks new money');assertSameValue(true,str_contains(json_encode($invalid['issues']),'CONTRACT_NORM_INVALID'),'exact invalid evidence diagnostic');$card=$h->request('GET','/pilot/objects/4512',[],$cookies);assertSameValue(503,$card['status'],'corrupt norm cannot display a valid card deadline');assertSameValue(false,str_contains($card['body'],'data-contractual-period'),'corrupt card does not render a current norm field');assertSameValue($state,N::facts($db,$p),'corrupt consumer reads preserve all historical facts');$db->prepare("UPDATE {$p}fm2_process_events SET payload_json=? WHERE id=?")->execute([$event['payload_json'],$event['id']]);
 // Manual entry uses the same append-only owner and survives replay/conflicts.
 $form=['_csrf'=>$h->token($cookies),'requestId'=>'76161616-1616-4616-8616-000000000250','expectedRevision'=>'2','days'=>'50','contractNumber'=>'Ручной договор 25','reason'=>'Пункт 4 договора'];
 $url='/pilot/objects/4512/contract-norm';$before=N::facts($db,$p);
 assertSameValue(422,$h->request('POST',$url,array_replace($form,['days'=>'0']),$cookies)['status'],'invalid manual duration rejected');
 assertSameValue($before,N::facts($db,$p),'invalid input has no writes');
 assertSameValue(400,$h->request('POST',$url,array_replace($form,['_csrf'=>'invalid']),$cookies)['status'],'manual entry requires CSRF');
 assertSameValue(303,$h->request('POST',$url,$form,$cookies)['status'],'manual norm saved');
 $readonly=[];$h->login($readonly,95);
 $after=N::facts($db,$p);assertSameValue(303,$h->request('POST',$url,$form,$cookies)['status'],'manual replay');assertSameValue($after,N::facts($db,$p),'manual replay no duplicate');
 assertSameValue(409,$h->request('POST',$url,array_replace($form,['requestId'=>'76161616-1616-4616-8616-000000000251']),$cookies)['status'],'stale manual form conflicts');
 $updated=$reader->forDate('2026-10-10')[0];assertSameValue('2026-10-01',$updated['deadline'],'manual norm feeds new calculation inclusively');
 assertSameValue($saved,$pub->read(96,$savedId),'manual edit preserves published money');
 $manualCard=$h->request('GET','/pilot/objects/4512',[],$cookies);assertSameValue(true,str_contains($manualCard['body'],'Ручной ввод: Пункт 4 договора'),'manual provenance visible');
 assertSameValue(403,$h->request('POST',$url,array_replace($form,['_csrf'=>$h->token($readonly)]),$readonly)['status'],'reader cannot set norm');
 assertSameValue($after,N::facts($db,$p),'conflict and reader no writes');
 echo "PASS A8 shared norm, dates, missing evidence, new inputs and immutable published history\n";
}finally{$f->close();}
