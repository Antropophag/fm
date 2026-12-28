<?php declare(strict_types=1);use FMonitor2\YiiRuntime\MainNavigation;use FMonitor2\YiiRuntime\ViewSupport;use yii\helpers\Html;$pagination=$objects[0]['_pagination']??['page'=>1,'pages'=>1,'total'=>0];$failedInspection=$failedInspection??[];$inspectionMessage=$inspectionMessage??'';$canSchedule=$canSchedule??false;$today=$today??(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');$activity=static function(?string$value):?array{if($value===null||trim($value)==='')return null;try{$instant=(new DateTimeImmutable($value))->setTimezone(new DateTimeZone('Europe/Moscow'));return['source'=>$value,'date'=>$instant->format('d.m.Y'),'time'=>$instant->format('H:i')];}catch(Throwable){return null;}};
$months = [1=>'января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'];
$visitDate = static function (DateTimeImmutable $date) use ($today, $months): string {
    $year = $date->format('Y');
    return $date->format('j').' '.$months[(int)$date->format('n')].($year === substr($today, 0, 4) ? '' : ' '.$year);
};
$offline = $offline ?? false;
if (!$offline) ViewSupport::begin($this,'Стройконтроль',$identity,'construction-control','wide');?>
<section class="fm2-control-queue<?= $offline ? ' fm2-offline-page' : '' ?>" <?php if ($offline): ?>data-offline-shell<?php else: ?>data-control-queue data-user-id="<?=(int)$identity->getId()?>"<?php endif ?>>
<header class="fm2-control-header">
<div><h1>Стройконтроль</h1><p class="fm2-control-description">Ответственные инженеры, планы выездов и состояние чек-листов.</p></div>
<?php if ($offline): ?>
<p class="fm2-offline-state" data-offline-state role="status" aria-live="polite">Загружаем сохранённые объекты…</p>
<?php else: ?>
<div class="fm2-control-header__status"><span data-offline-count>Подготовка оффлайн…</span><span class="fm2-offline-summary fm2-local-sync" data-offline-summary data-state="preparing" role="status" aria-live="polite" aria-label="Подготовка объектов для работы без сети" title="Подготовка объектов для работы без сети"><span class="fm2-visually-hidden">Подготовка объектов для работы без сети</span></span></div>
<?php endif ?>
</header>
<?php if ($offline): ?><a class="shlz-button shlz-button--primary fm2-offline-login" href="/pilot/login?reauth=1" data-offline-login hidden>Войти снова</a><?php endif ?>
<form class="fm2-control-tools fm2-control-toolbar" method="get" action="/pilot/construction-control" data-control-filter-form>
<label class="shlz-field fm2-control-search"><span class="shlz-field__label">Поиск объектов</span><span class="shlz-field__control"><img src="/pilot/assets/shlz-icons/search.svg" data-shlz-icon="search" alt=""><input class="shlz-input" type="search" name="query" value="<?=Html::encode($filters['query'])?>" data-control-search <?= $offline ? 'data-offline-search' : 'data-search-suggestions' ?> autocomplete="off" placeholder="Адрес или номер" title="Адрес, регистрационный или заводской номер"></span></label>
<div class="fm2-control-filters"><fieldset class="shlz-segment shlz-segment--sm" aria-label="Принадлежность объектов">
<label class="shlz-segment__option"><input class="shlz-segment__input" type="radio" name="ownership" value="mine" <?=$filters['ownership']==='mine'?'checked':''?>><span class="shlz-segment__label">Мои</span></label>
<label class="shlz-segment__option"><input class="shlz-segment__input" type="radio" name="ownership" value="all" <?=$filters['ownership']==='all'?'checked':''?>><span class="shlz-segment__label">Все</span></label>
</fieldset>
<label class="shlz-choice fm2-completed-switch"><input class="shlz-checkbox" type="checkbox" name="completed" value="1" data-show-completed <?=$filters['completed']==='1'?'checked':''?>><span>Показывать завершённые</span></label><button class="shlz-button shlz-button--primary" type="submit">Показать</button><button class="shlz-button shlz-button--secondary" type="button" data-clear-filters>Сбросить фильтры</button></div>
</form>
<div class="fm2-control-surface shlz-table-wrap" tabindex="0" aria-label="Объекты стройконтроля">
<p class="shlz-alert" data-personal-message tabindex="-1" role="alert" <?= empty($personalMessage) ? 'hidden' : '' ?>><?= Html::encode($personalMessage ?? '') ?></p>
<table class="shlz-table fm2-control-table"><thead class="shlz-table__head"><tr class="shlz-table__row"><th class="shlz-table__cell" scope="col">Объект</th><th class="shlz-table__cell" scope="col">Последняя активность</th><th class="shlz-table__cell" scope="col"><span class="fm2-visually-hidden">Действия с объектом</span></th><th class="shlz-table__cell" scope="col">Инженер</th><th class="shlz-table__cell" scope="col"><span class="fm2-visually-hidden">Открыть</span></th></tr></thead>
<tbody<?= $offline ? ' data-offline-list' : '' ?>>
<?php foreach($objects as$o):$engineer=$o['controlEngineer'];$factoryNumber=trim((string)($o['factoryNumber']??''));$factoryLabel=$factoryNumber!==''&&$factoryNumber!=='0'?'Зав. № '.$factoryNumber:'Заводской номер не указан';$shipmentDate=$o['fullShipmentDate']??$o['firstShipmentDate']??null;$shipmentState=($o['fullShipmentDate']??null)!==null?'full':(($o['firstShipmentDate']??null)!==null?'partial':'unknown');$shipmentTitle=$shipmentState==='full'?'Полностью отгружен':($shipmentState==='partial'?'Частично отгружен':'Не известно');$shipmentLabel=$shipmentDate===null?$shipmentTitle:$shipmentTitle.', '.(new DateTimeImmutable((string)$shipmentDate))->format('d.m.Y');$plan=$o['inspectionPlan']??null;
$engineerName = $engineer['fullName'] ?? 'Инженер не назначен';
$assigned = $o['assignedToMe'] ?? false;
$added = $o['personalAdded'] ?? false;
$cancelPlan = $added ? $plan : null;
?>
<tr class="fm2-control-row" data-control-row data-object-id="<?=$o['id']?>" data-engineer-id="<?=(int)($engineer['userId']??0)?>" data-completed="<?=$o['completed']?'true':'false'?>" data-document-status="<?=Html::encode($o['technicalDocumentStatus'])?>"<?php if($o['technicalDocumentStatus']==='available'):?> data-has-document="true"<?php endif?> data-search="<?=Html::encode(mb_strtolower($o['address'].' '.$o['registrationNumber'].' '.$factoryNumber))?>">
<td class="fm2-object-cell" data-shipment-state="<?=$shipmentState?>">
    <div class="fm2-control-identity">
        <?php if ($o['canReadObject'] ?? false): ?>
            <a class="fm2-control-address" href="/pilot/objects/<?= (int)$o['id'] ?>"><?= Html::encode($o['address']) ?></a>
        <?php else: ?>
            <span class="fm2-control-address"><?= Html::encode($o['address']) ?></span>
        <?php endif ?>
        <span class="fm2-control-reg"><?php if(trim((string)$o['entrance'])!==''):?><span class="fm2-control-entrance">Подъезд <?=Html::encode((string)$o['entrance'])?></span><?php endif?><span>Рег. № <?=Html::encode($o['registrationNumber'])?></span><span><?=Html::encode($factoryLabel)?></span></span>
        <span class="fm2-shipment-status" aria-label="<?=Html::encode($shipmentLabel)?>" title="<?=Html::encode($shipmentLabel)?>">
<?php if($shipmentState!=='unknown'):?><span class="fm2-shipment-icon-stack" aria-hidden="true">
<img class="fm2-shipment-icon" src="/pilot/assets/shlz-icons/delivery-box.svg" alt="">
</span><?php endif?></span>
    </div>
    <div class="fm2-control-responsible"><?= $engineer ? 'Ответственный: ' : '' ?><?= Html::encode($engineerName) ?></div>
    <?php if ($assigned || $o['inspectionToday'] || $o['inspectionPlans']): ?>
        <div class="fm2-control-plan-label">
            <?php if ($assigned): ?><span>Закреплён за вами</span><?php endif ?>
            <?php if ($o['inspectionToday']): ?><strong>Инспекция сегодня</strong><?php endif ?>
            <?php foreach ($o['inspectionPlans'] as $visit):
                $date = new DateTimeImmutable($visit['inspectionDate']);
                $mine = $visit['engineerId'] === (int)$identity->getId(); ?>
                <div<?= $mine ? ' class="fm2-control-own-visit"' : '' ?>>
                    <time datetime="<?= Html::encode($visit['inspectionDate']) ?>"<?php if ($visit['inspectionDate'] !== $today): ?> title="Инспекция запланирована на <?= $date->format('d.m.Y') ?>"<?php endif ?>><?= $visitDate($date) ?></time> — <?= $mine ? 'Ваш выезд' : Html::encode($visit['engineerName']) ?>
                </div>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</td>
<?php $lastActivity=$activity($o['lastChecklistActivityAt']);$activityState=$lastActivity!==null?'recorded':(($o['ready']??false)?'ready':'empty');?><td data-activity-state="<?=$activityState?>">
<?php if($activityState==='ready'):?><span class="fm2-activity fm2-activity--ready">Готов к открытию</span><?php else:?><span class="fm2-activity-line"><span class="fm2-local-sync" data-local-sync aria-label="Проверяем сохранённые изменения">
<span class="fm2-visually-hidden">Проверяем сохранённые изменения</span>
</span><?php if($lastActivity!==null):?><time class="fm2-activity" datetime="<?=Html::encode($lastActivity['source'])?>"><span class="fm2-activity-date"><?=Html::encode($lastActivity['date'])?></span><small class="fm2-activity-time"><?=Html::encode($lastActivity['time'])?></small></time><?php else:?><span class="fm2-activity fm2-activity--never">Инспекций ещё не было</span><?php endif?></span><?php endif?>
</td>
<td class="fm2-shipment-cell">
<div class="fm2-control-status-actions">
<?php if ($o['canTogglePersonal'] && !$assigned):
    $actionLabel = $added ? 'Убрать из моих' : 'Добавить в мои'; ?>
    <form method="post" id="personal-<?= (int)$o['id'] ?>" action="/pilot/construction-control/objects/<?= (int)$o['id'] ?>/personal" data-personal-form>
        <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->csrfToken) ?>
        <?= Html::hiddenInput('added', $added ? '0' : '1') ?>
        <?= Html::hiddenInput('expectedVersion', (string)$o['personalVersion']) ?>
        <?= Html::hiddenInput('requestIdentity', ViewSupport::uuid()) ?>
        <?= Html::hiddenInput('planVersion', (string)($cancelPlan['version'] ?? 0)) ?>
        <?php if ($cancelPlan): ?><?= Html::hiddenInput('planId', (string)$cancelPlan['scheduleId']) ?><?php endif ?>
        <?php foreach (['ownership', 'query', 'completed'] as $filter): ?>
            <?= Html::hiddenInput($filter, (string)$filters[$filter]) ?>
        <?php endforeach ?>
        <?= Html::hiddenInput('page', (string)$pagination['page']) ?>
        <button class="shlz-button shlz-button--icon<?= $added ? ' shlz-button--primary' : '' ?> fm2-control-personal-action"
            aria-label="<?= $actionLabel ?>" title="<?= $actionLabel ?>" aria-pressed="<?= $added ? 'true' : 'false' ?>"
            <?php if ($cancelPlan): ?>type="button" aria-haspopup="dialog" data-confirm-removal="<?= (new DateTimeImmutable($cancelPlan['inspectionDate']))->format('d.m.Y') ?>"
            <?php else: ?>type="submit"<?php endif ?>><?= MainNavigation::icon('star') ?></button>
    </form>
<?php endif ?>
<?php if($o['technicalDocumentStatus']==='available'):?><a class="shlz-button shlz-button--primary shlz-button--icon fm2-control-document-action" href="<?=Html::encode((string)$o['technicalDocument']['url'])?>" target="_blank" rel="noopener noreferrer" aria-label="Открыть техническую документацию" title="Открыть техническую документацию"><?=MainNavigation::icon('folder-file-open','fm2-control-document-action-icon')?></a><?php else:?><button class="shlz-button shlz-button--icon fm2-control-document-action" type="button" disabled aria-label="Техническая документация недоступна" title="Техническая документация недоступна"><?=MainNavigation::icon('folder-file-open','fm2-control-document-action-icon')?></button><?php endif?><?php if(($o['canSchedule']??false)===true):?><?php if(is_array($plan)):?><button class="fm2-control-inspection-action fm2-control-inspection-action--planned shlz-button shlz-button--icon" type="button" data-inspection-action="reschedule" data-reschedule-label="Перенести" data-inspection-object-id="<?=$o['id']?>" data-plan-id="<?=$plan['scheduleId']?>" data-plan-version="<?=$plan['version']?>" data-inspection-date="<?=Html::encode($plan['inspectionDate'])?>" aria-label="Изменить план инспекции" title="Изменить план инспекции"><?=MainNavigation::icon('calendar-interface')?></button><?php else:?><button class="fm2-control-inspection-action shlz-button shlz-button--primary shlz-button--icon" type="button" data-inspection-action="create" data-inspection-object-id="<?=$o['id']?>" data-plan-id="" data-plan-version="0" data-inspection-date="<?=$today?>" aria-label="Запланировать инспекцию" title="Запланировать инспекцию"><?=MainNavigation::icon('calendar-interface')?></button><?php endif?><?php endif?>
</div>
</td>
<td>
<?= Html::encode($engineerName) ?>
</td>
<td class="fm2-row-action"><a class="fm2-control-checklist-rail" href="/pilot/construction-control/objects/<?=$o['id']?>/checklist" aria-label="Открыть чек-лист"><?=MainNavigation::icon('chevron-right-duo')?></a></td>
</tr>
<?php endforeach?>
</tbody>
</table>
<div class="fm2-empty fm2-control-empty" data-control-empty <?=$pagination['total']===0?'':'hidden'?>>
<strong>Объекты не найдены</strong><?php if ($offline): ?><span></span><?php endif ?>
</div>
<footer class="fm2-control-footer"><span data-total="<?= (int)$pagination['total'] ?>" data-list-summary>Показано <?=count($objects)?> из <?=$pagination['total']?></span><?=ViewSupport::pagination('/pilot/construction-control',(int)$pagination['page'],(int)$pagination['pages'],(int)$pagination['total'],50,$filters,'Страницы стройконтроля')?></footer></div></section>
<?php if ($offline) return; ?>
<script src="/pilot/assets/<?=Html::encode(\FMonitor2\YiiRuntime\Assets\AssetVersion::file('field-offline-sync.js'))?>" defer></script>
<script src="/pilot/assets/<?=Html::encode(\FMonitor2\YiiRuntime\Assets\AssetVersion::file('field-offline-photo.js'))?>" defer></script>
<script src="/pilot/assets/<?=Html::encode(\FMonitor2\YiiRuntime\Assets\AssetVersion::file('field-offline.js'))?>" defer></script>
<script src="/pilot/assets/<?=Html::encode(\FMonitor2\YiiRuntime\Assets\AssetVersion::file('field-offline-preparation.js'))?>" defer></script>
<script src="/pilot/assets/<?=Html::encode(\FMonitor2\YiiRuntime\Assets\AssetVersion::file('control-queue.js'))?>" defer>
</script>
<dialog class="shlz-modal fm2-inspection-dialog" data-personal-dialog aria-labelledby="personal-title" aria-describedby="personal-description">
    <div class="shlz-modal__surface">
        <header class="shlz-modal__header"><h2 class="shlz-modal__title" id="personal-title">Убрать объект из «Моих»?</h2></header>
        <div class="shlz-modal__body" id="personal-description">
            <p data-personal-address></p>
            <p>Ваш выезд на <strong data-personal-date></strong> будет отменён.</p>
        </div>
        <footer class="shlz-modal__footer">
            <button type="button" class="shlz-button shlz-button--secondary" data-personal-keep autofocus>Оставить</button>
            <button type="submit" class="shlz-button shlz-button--primary" data-personal-remove>Убрать и отменить инспекцию</button>
        </footer>
    </div>
</dialog>
<?php if($canSchedule): $managePlan = true; require __DIR__ . '/_inspection-dialog.php'; ?>
<script type="module" src="/pilot/assets/<?=Html::encode(\FMonitor2\YiiRuntime\Assets\AssetVersion::file('inspection-schedule.js'))?>"></script><?php endif?>
<?php ViewSupport::end($this);
