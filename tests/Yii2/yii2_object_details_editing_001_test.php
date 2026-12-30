<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require __DIR__.'/PreopeningFixture.php';
$f=null;try{$f=new PreopeningFixture(dirname(__DIR__,2));$f->start();$p=$f->p;if(getenv('FMONITOR_FIXTURE_REACHABILITY')==='object-details-yii-fixture'){$probe=[];assertSameValue(303,$f->login($probe,18)['status'],'fixture login');assertSameValue(200,$f->request('GET','/pilot/objects/4512',[],$probe)['status'],'card fixture');assertSameValue(true,$f->token($probe)!=='','CSRF fixture');echo"FIXTURE_REACHABLE: object-details-yii-fixture\n";exit(0);}$guest=[];$beforeGuest=$f->facts();assertSameValue(303,$f->request('POST','/pilot/objects/4512/details',[], $guest)['status'],'INTENDED_RED guest details route authenticates before lookup');assertSameValue($beforeGuest,$f->facts(),'guest no facts');$actor=[];assertSameValue(303,$f->login($actor,18)['status'],'FKR login');
 $card=$f->request('GET','/pilot/objects/4512',[],$actor);assertSameValue(200,$card['status'],'card');assertSameValue(true,str_contains($card['body'],'data-object-details-edit'),'INTENDED_RED A13 compact edit trigger');assertSameValue(false,str_contains($card['body'],'name="shaftBp"'),'Kshah absent');foreach(['Идентификация и размещение','Классификация оборудования','shlz-modal','shlz-modal__close']as$text)assertSameValue(true,str_contains($card['body'],$text),'modal contract '.$text);
 $contractCard = static function (array $response, string $number, ?string $normInput = null): DOMXPath {
     $doc = new DOMDocument();
     @$doc->loadHTML('<?xml encoding="UTF-8">'.$response['body']);
     $xpath = new DOMXPath($doc);
     $details = '//dialog[@data-object-details-dialog]/form';
     $field = $details.'//input[@name="contractNumber" and @required]';
     assertSameValue('Договор: '.($number === '' ? 'не указан' : $number), $xpath->evaluate('normalize-space(//header//p[starts-with(.,"Договор:")])'), 'contract in card identity');
     assertSameValue(1, $xpath->query($field)->length, 'one required contract in ordinary detail form');
     assertSameValue($number, $xpath->evaluate('string('.$field.'/@value)'), 'contract edit value');
     $baseline = json_decode($xpath->evaluate('string('.$details.'/@data-object-details-baseline)'), true, flags: JSON_THROW_ON_ERROR);
     assertSameValue($number, $baseline['contractNumber'], 'contract reset and unchanged-patch baseline');
     assertSameValue($normInput ?? $number, $xpath->evaluate('string(//*[@id="contract-norm"]//input[@name="contractNumber"]/@value)'), 'norm defaults to card unless retrying');
     return $xpath;
 };
 FMonitor2\Tests\Support\ContractNormFixture::record($f->db, $p);
 $normEvents = static fn() => $f->db->query("SELECT payload_json FROM {$p}fm2_process_events WHERE event_type='contract_norm_recorded'")->fetch_all();
 $originalNorm = $normEvents();
 $contractCard($f->request('GET', '/pilot/objects/4512', [], $actor), '');
 $snapshot = json_decode($f->rows('fm2_pilot_object_details')[0]['payload_json'], true, flags: JSON_THROW_ON_ERROR);
 $snapshot['contract']['number'] = 'ПЗЛД-000013-25';
 $payload = json_encode($snapshot, JSON_THROW_ON_ERROR);
 $f->db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512")->execute([$payload, hash('sha256', $payload)]);
 $contractCard($f->request('GET', '/pilot/objects/4512', [], $actor), 'ПЗЛД-000013-25');
 $actorName=(string)$f->db->query("SELECT full_name FROM {$p}fm2_pilot_users WHERE user_id=18")->fetch_column();$before=$f->facts();$csrf=$f->token($actor);$result=$f->form('/pilot/objects/4512/details',['_csrf'=>$csrf,'requestId'=>'22222222-2222-4222-8222-222222222451','expectedRevision'=>'0','zavnumber'=>'00123-А','contractNumber'=>'ПЗЛД-14/25 & 15','floors'=>'12','pitmaterial'=>'9'],$actor);assertSameValue([303,'/pilot/objects/4512#history'],[$result['status'],$result['headers']['location'][0]??null],'INTENDED_RED canonical POST success');
 $reload=$f->request('GET','/pilot/objects/4512',[],$actor);foreach(['00123-А','Данные объекта изменены','Заводской номер','Не указано',$actorName]as$text)assertSameValue(true,str_contains($reload['body'],$text),'A8/A13 reload history '.$text);assertSameValue(1,(int)$f->db->query("SELECT COUNT(*) FROM {$p}fm2_object_detail_edit_events")->fetch_column(),'one event');
 $empty = $f->form('/pilot/objects/4512/details', [
     '_csrf'=>$csrf, 'requestId'=>'22222222-2222-4222-8222-222222222450', 'expectedRevision'=>'1',
 ], $actor);
 assertSameValue(400, $empty['status'], 'server rejects an empty object details command');
 $edited = $contractCard($reload, 'ПЗЛД-14/25 & 15');
 assertSameValue(true, str_contains($edited->evaluate('string(//*[@id="object-panel-history"])'), 'Договор: ПЗЛД-000013-25 → ПЗЛД-14/25 & 15'), 'contract change preserves original number in history');
 $retry = $f->form('/pilot/objects/4512/contract-norm', [
     '_csrf'=>$csrf, 'requestId'=>'22222222-2222-4222-8222-222222222452', 'expectedRevision'=>'1',
     'days'=>'0', 'contractNumber'=>'ПЗЛД-16/25', 'reason'=>'Проверка',
 ], $actor);
 assertSameValue(422, $retry['status'], 'invalid norm retry');
 $contractCard($retry, 'ПЗЛД-14/25 & 15', 'ПЗЛД-16/25');
 assertSameValue($originalNorm, $normEvents(), 'object edits leave norm history intact');
 foreach([['contractNumber'=>''],['shaftBp'=>'11500'],['ptoactdate'=>'2026-09-21'],['floors'=>'bad']]as$i=>$patch){$beforeReject=$f->facts();$r=$f->form('/pilot/objects/4512/details',array_merge(['_csrf'=>$csrf,'requestId'=>sprintf('22222222-2222-4222-8222-%012d',500+$i),'expectedRevision'=>'1'],$patch),$actor);assertSameValue(422,$r['status'],'invalid payload');assertSameValue($beforeReject,$f->facts(),'invalid HTTP no facts');}
 $invalid=$f->form('/pilot/objects/4512/details',['_csrf'=>$csrf,'requestId'=>'22222222-2222-4222-8222-000000000550','expectedRevision'=>'1','floors'=>'bad-value'],$actor);assertSameValue(422,$invalid['status'],'field validation response');assertSameValue(true,str_contains($invalid['body'],'value="bad-value"')&&str_contains($invalid['body'],'aria-invalid="true"')&&str_contains($invalid['body'],'Некорректное значение'),'validation retains submitted value and field-safe error');
 foreach(['floors=13&floors=14','floors%5B%5D=13']as$i=>$malformed){$body='_csrf='.rawurlencode($csrf).'&requestId='.rawurlencode(sprintf('22222222-2222-4222-8222-%012d',560+$i)).'&expectedRevision=1&'.$malformed;$beforeMalformed=$f->facts();$wire=$f->wire('POST','/pilot/objects/4512/details',['Content-Type: application/x-www-form-urlencoded','Content-Length: '.strlen($body)],$body,$actor);assertSameValue(400,$wire['status'],'duplicate/nested payload rejected');assertSameValue($beforeMalformed,$f->facts(),'malformed payload no facts');}
 $requestsTable=$p.'fm2_object_detail_edit_requests';$f->db->query("RENAME TABLE {$requestsTable} TO {$requestsTable}_hold");try{$beforeUnavailable=$f->facts();$unavailable=$f->form('/pilot/objects/4512/details',['_csrf'=>$csrf,'requestId'=>'22222222-2222-4222-8222-000000000570','expectedRevision'=>'1','floors'=>'13'],$actor);assertSameValue(503,$unavailable['status'],'persistence unavailable safe status');foreach(['SELECT ','fm2_object_detail','mysqli','Stack trace','password']as$secret)assertSameValue(false,str_contains($unavailable['body'],$secret),'safe 503 excludes '.$secret);assertSameValue($beforeUnavailable,$f->facts(),'unavailable no facts');}finally{$f->db->query("RENAME TABLE {$requestsTable}_hold TO {$requestsTable}");}
 foreach(['GET','HEAD','PUT','PATCH','DELETE']as$method){$beforeMethod=$f->facts();$r=$f->request($method,'/pilot/objects/4512/details',[],$actor);assertSameValue($method==='GET'||$method==='HEAD'?405:405,$r['status'],'method gate '.$method);assertSameValue($beforeMethod,$f->facts(),'method no facts');}
 $beforeCsrf=$f->facts();assertSameValue(400,$f->form('/pilot/objects/4512/details',['requestId'=>'22222222-2222-4222-8222-222222222599','expectedRevision'=>'1','floors'=>'13'],$actor)['status'],'CSRF rejection');assertSameValue($beforeCsrf,$f->facts(),'CSRF no facts');
 for($revision=1;$revision<=8;$revision++){$saved=$f->form('/pilot/objects/4512/details',['_csrf'=>$csrf,'requestId'=>sprintf('22222222-2222-4222-8222-%012d',700+$revision),'expectedRevision'=>(string)$revision,'floors'=>(string)(12+$revision)],$actor);assertSameValue(303,$saved['status'],'history seed revision '.($revision+1));}$historyPage=$f->request('GET','/pilot/objects/4512',[],$actor);assertSameValue(8,substr_count($historyPage['body'],'Данные объекта изменены'),'A8 first mixed chronology page bounded to eight');assertSameValue(1,preg_match('#href="/pilot/objects/4512\?history=([^"&\#]+)#',$historyPage['body'],$cursor),'A8 older cursor exposed');$cursorTuple=json_decode(base64_decode(strtr($cursor[1],'-_','+/'),true),true,flags:JSON_THROW_ON_ERROR);assertSameValue(true,is_string($cursorTuple[0]??null)&&preg_match('/^\d+(?:\.\d{1,6})?$/D',$cursorTuple[0])===1,'A8 cursor preserves exact fractional timestamp');$older=$f->request('GET','/pilot/objects/4512?history='.rawurlencode(html_entity_decode($cursor[1],ENT_QUOTES)),[],$actor);assertSameValue(1,substr_count($older['body'],'Данные объекта изменены'),'A8 older detail events reachable');assertSameValue(false,str_contains($older['body'],$cursor[1].$cursor[1]),'A8 cursor traversal has no duplicate token');
 assertSameValue(false,$before===$f->facts(),'accepted POST changes facts');
 echo "PASS: OBJECT-DETAILS-EDITING-001 Yii HTTP card and history\n";
}finally{if($f instanceof PreopeningFixture)$f->close();}
