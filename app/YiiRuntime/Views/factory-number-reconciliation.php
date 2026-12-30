<?php
declare(strict_types=1);
use FMonitor2\YiiRuntime\Assets\FactoryNumberReconciliationAssetBundle;
use FMonitor2\InstallationProcess\FactoryNumberTargetValue;
use FMonitor2\YiiRuntime\{ViewSupport};
use yii\helpers\Html;
FactoryNumberReconciliationAssetBundle::register($this);
$humanTime=static function(mixed$v):string{if(!is_string($v)||$v==='')return 'ещё не выполнено';try{return(new \DateTimeImmutable($v,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Moscow'))->format('d.m.Y H:i').' МСК';}catch(\Throwable){return 'неизвестно';}};
$base='/pilot/admin/factory-number-reconciliation';$rows=$result['rows']??[];$houses=$result['houses']??[];
$assignmentChecks = [
    'order_address_conflict'=>'Адреса заказа и опросного листа 1С не согласованы',
    'entrance_count_mismatch'=>'В этом подъезде число лифтов ФМ2 и заказов 1С различается',
    'early_acceptance'=>'Оборудование принято более чем за 90 дней до начала монтажа',
    'acceptance_date_unknown'=>'Не удалось сопоставить дату акта с началом монтажа',
    'order_evidence_missing'=>'Для проверки заказа нужна свежая выгрузка 1С',
    'number_in_use'=>'Номер уже указан у другого лифта',
];
$statusLabels=$assignmentChecks+['stops_required'=>'Укажите количество остановок в карточке объекта','address_reference_conflict'=>'Нужно проверить привязку дома','target_already_filled'=>'Номер в FM уже заполнен','ambiguous_equipment'=>'Нужно сличить оборудование','entrance_conflict'=>'Подъезд отличается','order_not_qualified'=>'Проверьте данные оборудования','qualified_unique'=>'Совпало однозначно','ambiguous'=>'Оборудование неразличимо','discrepancy'=>'Есть расхождения','dictionary_unknown'=>'Нужна расшифровка','unresolved_competitor'=>'Адреса требуют разбора','unparsed'=>'Адрес требует разбора','waiting_order'=>'Ожидается заказ 1С','matched'=>'Адрес найден','no_target'=>'Дом не найден в FM','no_candidate'=>'Нет строки 1С по адресу','ambiguous_house'=>'Найдено несколько домов','address_review_required'=>'Проверьте дом и подъезд','stale_correction'=>'Адрес изменился — проверьте исправление','parameter_conflict'=>'Характеристики различаются','factory_number_conflict'=>'Заводские номера различаются','dictionary_unmapped'=>'Нужна расшифровка характеристик'];
$displayLabels=['review'=>'Требуется сличение','insufficient'=>'Недостаточно данных','not_found'=>'Не найдено','ready'=>'Готов к заполнению','filled'=>'Заполнен ранее','assigned'=>'Заполнен автоматически'];
$return=['returnStartYear'=>$query['startYear']??'','returnReason'=>$query['reason']??'','returnNumber'=>$query['number']??'','returnView'=>$query['view']??'objects','returnQ'=>$query['q']??'','returnStatus'=>$query['status']??'','returnProgram'=>$query['program']??'','returnPage'=>$query['page']??'1','returnPageSize'=>$query['pageSize']??'25'];
$componentText=static function(array$c):string{
    if(trim((string)($c['readableAddress']??''))!=='')return (string)$c['readableAddress'];
    $parts=[];foreach(['city'=>'','settlement'=>'','street'=>'','house'=>'д. ','corpus'=>'корп. ','building'=>'стр. ']as$k=>$prefix)if(trim((string)($c[$k]??''))!=='')$parts[]=$prefix.(string)$c[$k];
    return $parts===[]?'Адрес не указан':implode(', ',$parts);
};
$fmAddress=static function(array$fm,?array$house)use($componentText):string{return (string)($fm['readableAddress']??$fm['address']??$componentText($house??[]));};
$fields=['factoryNumber'=>'Заводской № из 1С','capacityKg'=>'Грузоподъёмность, кг','speedMps'=>'Скорость, м/с','stopsCount'=>'Остановки'];
$refs=['capacityKg'=>'capacityRef','speedMps'=>'speedRef','stopsCount'=>'stopsRef'];
$value=static function(mixed$v):string{return $v===null||$v===''?'Не указано':(string)$v;};
$daily=$result['dailyState']??['status'=>'not_started','lastSuccessAt'=>null,'lastAttemptAt'=>null,'failureCode'=>null];
$dailyFailures=['SOURCE_UNAVAILABLE'=>'Источник 1С недоступен','SOURCE_INVALID'=>'Источник 1С вернул некорректные данные','PERSISTENCE_UNAVAILABLE'=>'Результат не удалось сохранить'];
$comparison=static function(string$key,array$fm,array$candidate,bool$proposed=false)use($refs,$value):array{
    $left=$fm[$key]??null;$right=$candidate[$key]??null;
    if($key==='factoryNumber'){
        $sourceMissing=FactoryNumberTargetValue::isMissing($right);
        if(!FactoryNumberTargetValue::isMissing($left))return[$value($left),$sourceMissing?'Не указан':$value($right),'Уже заполнено в FM','same'];
        $message=$sourceMissing?'В 1С номер не указан':($proposed?'Кандидат для заполнения':match($candidate['addressMatch']??''){'other_entrance'=>'Другой подъезд — не выбран','same_entrance'=>'Нужно выбрать оборудование',default=>'Нужно сличить подъезд'});
        return['Не заполнен',$sourceMissing?'Не указан':$value($right),$message,$proposed?'same':'unknown'];
    }
    if($right===null&&isset($refs[$key])&&($candidate['rawRefs'][$refs[$key]]??null)!==null)return[$value($left),'Не расшифровано','Нужна расшифровка 1С','unknown'];
    if($left===null||$left===''||$right===null||$right==='')return[$value($left),$value($right),'Не хватает данных','unknown'];
    $same=$key==='factoryNumber'?(string)$left===(string)$right:(is_numeric($left)&&is_numeric($right)&&$left==$right);
    return[$value($left),$value($right),$same?'Совпадает':'Различаются',$same?'same':'different'];
};
$url=static fn(array$delta):string=>$base.'?'.http_build_query(array_merge($query,$delta),'','&',PHP_QUERY_RFC3986);
ViewSupport::begin($this,'Сличение заводских номеров',$identity,'admin-factory-reconciliation','wide');?>
<main class="fm2-reconcile" data-reconcile>
 <header class="fm2-reconcile-head"><div><h1>Сличение заводских номеров</h1><p><?=$query['view']==='issues'?'Здесь только заполненные номера, которые нужно проверить. Сличение не заменяет их автоматически.':'Получите заводской номер из 1С по адресу и полному номеру подъезда. Ноль в FM означает, что номер не заполнен.'?></p></div><?php
 $total = (int)($result['total'] ?? 0);
 $forms = $query['view'] !== 'source' ? ['объект FM', 'объекта FM', 'объектов FM'] : ['строка 1С', 'строки 1С', 'строк 1С'];
 $unit = ($total % 100 >= 11 && $total % 100 <= 14) ? $forms[2] : match ($total % 10) {
     1 => $forms[0], 2, 3, 4 => $forms[1], default => $forms[2],
 };
 ?><div class="fm2-reconcile-summary"><strong><?=$total?></strong><span><?=$unit?> в выборке</span></div></header>
 <?php if(($daily['status']??'not_started')==='failed'):?><aside class="fm2-reconcile-truth fm2-reconcile-truth--error" role="alert"><strong><?=Html::encode($dailyFailures[$daily['failureCode']??'']??'Ежедневное обновление завершилось с ошибкой')?></strong><span>Новые данные не опубликованы. Ниже сохранён последний успешный результат<?=is_string($daily['lastSuccessAt']??null)?' от '.Html::encode($daily['lastSuccessAt']):''?>. Следующая попытка — <?=Html::encode($result['nextRunLabel']??'по расписанию')?>.</span></aside>
 <?php elseif(($result['sourceStatus']??'source_not_ready')!=='ready'):?><aside class="fm2-reconcile-truth" role="status"><strong>Предварительное сличение по сохранённому снимку 1С</strong><span>Автоматическое заполнение доступно только при подтверждённых данных источника. Расшифровки характеристик требуют проверки<?=is_string($result['observedAt']??null)?' · снимок '.Html::encode($result['observedAt']):''?>.</span></aside><?php endif?>
 <?php if(($result['status']??'')==='empty'):?><section class="shlz-empty-state"><h2 class="shlz-empty-state__title">Данные 1С ещё не загружены</h2><p class="shlz-empty-state__description">После загрузки снимка здесь появится очередь расхождений.</p></section>
 <?php elseif(($result['status']??'')==='preview'):$p=$result['preview'];$cmd=$result['command'];$wire=rtrim(strtr(base64_encode(json_encode($cmd,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),'+/','-_'),'=');?><section class="fm2-reconcile-preview"><h2>Проверка адресного исправления</h2><?php foreach($p['affectedRows']??[]as$affected):?><p><strong><?=Html::encode((string)($affected['rawAddress']??''))?></strong></p><?php endforeach?><p><?=Html::encode((string)$cmd['reason'])?></p><p>Затронуто строк: <?=count($p['affectedRows']??[])?></p><form method="post" action="<?=$base?>/execute"><?=Html::hiddenInput('_csrf',$csrf)?><?=Html::hiddenInput('scope',$query['scope'])?><?=Html::hiddenInput('command',$wire)?><?=Html::hiddenInput('fingerprint',$p['fingerprint'])?><?=Html::hiddenInput('requestId',ViewSupport::uuid())?><?php foreach($return as$k=>$v)echo Html::hiddenInput($k,$v);?><button class="shlz-button shlz-button--primary">Сохранить исправление</button></form></section>
 <?php elseif(($result['status']??'')==='conflict'):?><section class="fm2-reconcile-preview"><h2>Данные изменились</h2><p>Обновите очередь и повторите действие.</p><p><?=Html::encode((string)($result['command']['reason']??''))?></p><a class="shlz-button shlz-button--primary" href="<?=$url([])?>">Обновить</a></section>
 <?php else:?>
 <nav class="fm2-reconcile-tabs" aria-label="Режим сличения">
 <?php foreach (['objects'=>'Объекты FM','issues'=>'Расхождения','source'=>'Исходные строки 1С'] as $tab=>$label): ?>
 <a href="<?=Html::encode($url(['view'=>$tab,'page'=>'1','status'=>'','startYear'=>'','number'=>'','reason'=>''] + ($tab==='issues' ? ['q'=>'','program'=>''] : [])))?>" <?=$query['view']===$tab?'aria-current="page"':''?>><?=$label?><?=$tab==='issues' && isset($result['issueCounts'])?' · '.array_sum($result['issueCounts']):''?></a>
 <?php endforeach ?>
 </nav>
 <?php if ($query['view']==='issues'):
     $issueLabels=['swap'=>'Возможная перестановка','entrance'=>'Другой подъезд','house'=>'Другой дом','parameters'=>'Характеристики различаются','missing'=>'Номера нет в снимке 1С','unknown'=>'Недостаточно данных'];
     $counts = $result['issueCounts'] ?? null;
     if ($counts !== null): ?>
 <nav class="fm2-issue-types" aria-label="Причины по всему снимку">
 <?php foreach ([''=>'Все причины']+$issueLabels as $key=>$label):
     $count = $key === '' ? array_sum($counts) : ($counts[$key] ?? 0);
     if (!$count && $key !== '' && $key !== $query['status']) continue; ?>
     <a href="<?=Html::encode($url(['status'=>$key,'page'=>'1']))?>" <?=$query['status']===$key?'aria-current="page"':''?>><?=$label?> <strong><?=$count?></strong></a>
 <?php endforeach ?>
 </nav>
 <?php endif; endif ?>
 <form class="fm2-reconcile-filters" method="get" action="<?=$base?>"><?=Html::hiddenInput('scope',$query['scope'])?><?=Html::hiddenInput('view',$query['view'])?>
 <label class="shlz-field fm2-reconcile-search"><span class="shlz-field__label">Поиск по адресу или номеру</span><span class="shlz-field__control"><input class="shlz-input" name="q" maxlength="200" value="<?=Html::encode($query['q'])?>" placeholder="Улица, подъезд или номер" title="Улица, подъезд, регномер, заводской номер"></span></label>
 <?php if($query['view']!=='issues'): ?>
 <?=ViewSupport::choice('status',$query['status'],[''=>'Все состояния']+($query['view']==='objects'?$displayLabels:$statusLabels)+['with_address'=>'Есть строки по адресу','without_address'=>'Нет строк по адресу'],'Состояние')?>
 <?php else: ?>
 <?=Html::hiddenInput('status',$query['status'])?>
 <?php endif ?>
 <label class="shlz-field"><span class="shlz-field__label">Программа</span><span class="shlz-field__control"><input class="shlz-input" name="program" value="<?=Html::encode($query['program'])?>" placeholder="Все программы"></span></label>
 <?php if($query['view']==='objects'):?>
 <?=ViewSupport::choice('startYear',(string)($query['startYear']??''),[''=>'Все даты','2026'=>'2026 год','2027'=>'2027 год','undated'=>'Дата не указана'],'Плановый старт')?>
 <?=ViewSupport::choice('number',$query['number']??'',[''=>'Все объекты','empty'=>'Не заполнен','filled'=>'Заполнен'],'Номер FM')?>
 <?php endif?>
 <?php if($query['view']!=='issues')echo ViewSupport::choice('reason',$query['reason']??'',[''=>'Все причины']+$statusLabels,'Причина')?>
 <?=ViewSupport::choice('pageSize',(string)$query['pageSize'],[25=>'25',50=>'50',100=>'100'],'На странице')?>
 <button class="shlz-button shlz-button--primary">Показать</button><a class="shlz-button" href="<?=Html::encode($base.'?scope='.$query['scope'].($query['view']==='issues'?'&view=issues':''))?>">Сбросить</a></form>
 <?php $page=(int)($result['page']??1);$size=(int)($result['pageSize']??25);$total=(int)($result['total']??0);$pages=max(1,(int)ceil($total/$size));ob_start();?><nav class="fm2-reconcile-pages" aria-label="Страницы сличения"><strong><?=$total===0?0:($page-1)*$size+1?>–<?=min($page*$size,$total)?> из <?=$total?></strong><span>Страница <?=$page?> из <?=$pages?></span><?php if($page>1):?><a class="shlz-button" href="<?=Html::encode($url(['page'=>'1']))?>">Первая</a><a class="shlz-button" href="<?=Html::encode($url(['page'=>(string)($page-1)]))?>">Назад</a><?php endif?><?php if($page<$pages):?><a class="shlz-button" href="<?=Html::encode($url(['page'=>(string)($page+1)]))?>">Дальше</a><a class="shlz-button" href="<?=Html::encode($url(['page'=>(string)$pages]))?>">Последняя</a><?php endif?></nav><?php $pagination=ob_get_clean();echo $pagination;?>
 <?php if($daily['running']??false):?><p class="fm2-reconcile-running" role="status"><strong>Выполняется обновление данных и сличение.</strong> Пока показан последний сохранённый результат.</p><?php endif?>
 <p class="fm2-reconcile-muted" role="status">Последнее успешное получение данных: <?=Html::encode($humanTime($daily['lastSuccessAt']??null))?>. Последняя публикация страницы: <?=Html::encode($humanTime($result['publishedAt']??null))?>. Следующий запуск — <?=Html::encode($result['nextRunLabel']??'по расписанию')?>. <?=($result['publicationStatus']??'')==='pending_rematch'?'Изменения сохранены, пересчёт ожидает обработки.':'Показаны сохранённые результаты.'?></p>

 <?php if ($query['view']==='issues'): require __DIR__.'/_factory-number-issues.php'; else: ?>
 <?php if(isset($result['addressCoverage'])):$coverage=$result['addressCoverage'];?><p class="fm2-reconcile-coverage">ФКР Москвы · <a href="<?=Html::encode($url(['view'=>'objects','status'=>'with_address','q'=>'','program'=>'','page'=>'1']))?>">Есть строки 1С по адресу: <?=(int)$coverage['found']?></a> · <a href="<?=Html::encode($url(['view'=>'objects','status'=>'without_address','q'=>'','program'=>'','page'=>'1']))?>">Не найдены: <?=(int)$coverage['missing']?></a>. При совпадении полного подъезда остальные подъезды показаны отдельно.</p><?php endif?>
 <?php if($query['view']==='source'):?><p class="fm2-reconcile-muted">Показаны московские адреса и адреса с неясной географией. Явно другие регионы исключены: <?=(int)($result['excludedSourceCount']??0)?>.</p><?php endif?>
 <div class="fm2-reconcile-table-scroll" role="region" aria-label="Требуют сличения" tabindex="0">
 <?php if($query['view']==='objects'):?>
 <table class="fm2-reconcile-table"><caption class="fm2-reconcile-caption">Сличение по адресу · в ячейках характеристик сверху FM, снизу 1С</caption>
 <thead><tr><th scope="col">Адрес FM</th><th scope="col">Адрес 1С</th><?php foreach($fields as$label):?><th scope="col"><?=$label?></th><?php endforeach?><th scope="col">Сличение и исправления</th></tr></thead><tbody>
 <?php foreach($rows as$row):$oid=(int)$row['objectId'];$fm=$row['fm']??[];$candidates=$row['candidates']??[];$status=(string)($row['status']??'');$address=$fmAddress($fm,$row['house']??null);
 $params=['reconcileScope'=>$query['scope'],'reconcileView'=>$query['view'],'reconcileQ'=>$query['q'],'reconcileStatus'=>$query['status'],'reconcileProgram'=>$query['program'],'reconcilePage'=>$query['page'],'reconcilePageSize'=>$query['pageSize']];
 foreach($candidates?:[null]as$ci=>$candidate):?>
 <tr <?=$ci===0?'id="object-'.$oid.'"':''?> class="<?=$ci===0?'fm2-reconcile-object-start':''?>">
 <td class="fm2-reconcile-location"><span class="fm2-reconcile-status fm2-reconcile-status--<?=Html::encode($row['displayStatus']??'review')?>"><?=Html::encode($displayLabels[$row['displayStatus']??'review']??'Требуется сличение')?></span><strong><?=Html::encode($address)?></strong><p>Подъезд / лифт: <b><?=Html::encode($value($fm['entrance']??null))?></b></p><p class="fm2-reconcile-muted">Регномер: <?=Html::encode($value($fm['registrationNumber']??null))?></p></td>
 <td class="fm2-reconcile-location"><?php if($candidate!==null):?><strong><?=Html::encode($value($candidate['rawAddress']??null))?></strong><p>Подъезд / лифт: <b><?=Html::encode($value($candidate['entrance']??null))?></b></p><?php if($candidate['houseReferenceConflict']??false):?><p><strong>Адрес и ФИАС дома в источниках противоречат друг другу. Требуется сличение.</strong></p><?php endif?><?php if(count($candidates)>1):?><p class="fm2-reconcile-muted">Строка 1С <?=$ci+1?> из <?=count($candidates)?> по этому объекту</p><?php endif?><?php else:?><strong>Строка 1С по адресу не найдена</strong><p>Проверьте адрес во вкладке «Исходные строки 1С».</p><?php endif?></td>
 <?php foreach($fields as$key=>$label):[$fmValue,$sourceValue,$message,$tone]=$comparison($key,$fm,$candidate??[],isset($row['numberProposal']['surveyId'])&&$row['numberProposal']['surveyId']===($candidate['surveyId']??null));?>
 <td class="fm2-reconcile-value fm2-reconcile-value--<?=$tone?>"><div><span>FM</span> <?=Html::encode($fmValue)?></div><div><span>1С</span> <?=Html::encode($sourceValue)?></div><small><?=$message?></small></td>
 <?php endforeach?>
 <td class="fm2-reconcile-actions"><strong><?=Html::encode($assignmentChecks[$status] ?? (($row['numberProposal']??null)!==null?'Кандидат для заполнения':(count($candidates)>1?'Несколько строк 1С — сверьте оборудование':($statusLabels[$status]??'Требует сличения'))))?></strong>
 <?php if($ci===0&&($row['otherEntranceCandidates']??[])!==[]):?><details class="fm2-reconcile-technical"><summary>Другие подъезды этого дома: <?=count($row['otherEntranceCandidates'])?></summary><p>Не участвуют в выборе для этого подъезда.</p><ul><?php foreach($row['otherEntranceCandidates']as$other):?><li><?=Html::encode((string)($other['rawAddress']??''))?> · заводской № <?=Html::encode($value($other['factoryNumber']??null))?></li><?php endforeach?></ul></details><?php endif?>
 <?php if($row['canEditFm']??false):?><a href="/pilot/objects/<?=$oid?>?<?=http_build_query($params,'','&',PHP_QUERY_RFC3986)?>">Исправить данные FM</a><?php endif?>
 <?php if($candidate!==null):?><a href="<?=Html::encode($url(['view'=>'source','q'=>(string)$candidate['surveyId'],'page'=>'1','status'=>'','program'=>'','startYear'=>'','number'=>'','reason'=>'']))?>">Исправить прочтение адреса 1С</a><details class="fm2-reconcile-technical"><summary>Технические подробности</summary><dl><dt>Опросный лист</dt><dd><?=Html::encode($value($candidate['surveyId']??null))?></dd><dt>Заказ</dt><dd><?=Html::encode($value($candidate['orderId']??null))?></dd><?php foreach($refs as$key=>$ref):?><dt><?=$fields[$key]?>: ссылка справочника</dt><dd><?=Html::encode($value($candidate['rawRefs'][$ref]??null))?></dd><?php endforeach?></dl></details><?php endif?></td>
 </tr><?php endforeach;endforeach?>
 </tbody></table>
 <?php else:?>
 <table class="fm2-reconcile-table fm2-reconcile-source-table"><caption class="fm2-reconcile-caption">Исходные адреса 1С · исправление прочтения действует внутри FM</caption><thead><tr><th scope="col">Исходный адрес 1С</th><th scope="col">Разобранный адрес</th><th scope="col">Исправленный адрес</th><th scope="col">Заводской №</th><th scope="col">Сличение и исправления</th></tr></thead><tbody>
 <?php foreach($rows as$row):$status=(string)($row['addressStatus']??'');$corrected=$row['correctedHouse']??null;?>
 <tr id="source-<?=Html::encode(preg_replace('/[^A-Za-z0-9_-]/','-',(string)$row['surveyId']))?>"><td class="fm2-reconcile-location"><strong><?=Html::encode($value($row['rawAddress']??null))?></strong></td><td class="fm2-reconcile-location"><?=Html::encode($componentText($row['components']??[]))?><p>Подъезд / лифт: <?=Html::encode($value($row['entrance']??null))?></p></td><td class="fm2-reconcile-location"><?=Html::encode($corrected===null?'Не задан':$componentText($corrected))?><?php if($corrected!==null):?><p>Подъезд / лифт: <?=Html::encode($value($row['correction']['entrance']??null))?></p><?php endif?></td><td><?=Html::encode($value($row['factoryNumber']??null))?></td><td class="fm2-reconcile-actions"><strong><?=Html::encode($statusLabels[$status]??'Требует сличения')?></strong>
 <details class="fm2-reconcile-correction"><summary>Исправить прочтение адреса</summary>
 <form class="fm2-correction-form" method="post" action="<?=$base?>/preview"><?=Html::hiddenInput('_csrf',$csrf)?><?=Html::hiddenInput('scope',$query['scope'])?><?=Html::hiddenInput('action','correct')?><?=Html::hiddenInput('surveyId',$row['surveyId']??'')?><?=Html::hiddenInput('eventId','')?><?=Html::hiddenInput('expectedRevision',(string)($row['correction']['_revision']??0))?><label>Найти дом<input class="shlz-input" data-house-query></label><button class="shlz-button" type="button" data-house-search>Найти дом</button><?php $houseOptions=[''=>'Выберите дом'];foreach($houses as$h)$houseOptions[(string)$h['id']]=$componentText($h);?><?=ViewSupport::choice('houseId','',$houseOptions,'Дом ФИАС',['data-house-options'=>'','required'=>true])?><label>Номер подъезда или лифта<input class="shlz-input" name="entrance" aria-label="Номер подъезда или лифта" required></label><?=ViewSupport::choice('entranceKind','entrance',['entrance'=>'Подъезд','lift'=>'Лифт'],'Тип')?><label>Причина<textarea class="shlz-input" name="reason" aria-label="Причина" maxlength="2000" required></textarea></label><?php foreach($return as$k=>$v)echo Html::hiddenInput($k,$v);?><button class="shlz-button shlz-button--primary">Показать изменения</button></form></details><p class="fm2-reconcile-muted">Данные самой 1С исправляет оператор 1С.</p><details class="fm2-reconcile-technical"><summary>Технические подробности</summary><p><?=Html::encode((string)$row['surveyId'])?></p></details></td></tr>
 <?php endforeach?></tbody></table><?php endif?>
 <?php if($rows===[]):?><p>По выбранным условиям строк нет. Измените поиск или программу.</p><?php endif?>
 </div><?php endif ?><?=$pagination?>
 <?php endif?>
</main><?php ViewSupport::end($this);?>
