<?php

declare(strict_types=1);

use FMonitor2\YiiRuntime\Assets\AssetVersion;
use FMonitor2\YiiRuntime\ViewSupport;
use yii\helpers\Html;

$this->registerCssFile('/pilot/assets/'.AssetVersion::file('activity-journal.css'));
ViewSupport::begin($this, 'Журнал инспекций', $identity, 'activity-journal', 'wide');
$values = $filters->values;
$path = '/pilot/activity-journal'.($objectId === null ? '' : '/objects/'.$objectId);
$params = $filters->params();
$back = '/pilot/activity-journal?'.http_build_query($params + ['page'=>$listPage]);
$authors = [''=>'Все авторы'];
foreach ($data['authors'] as $author) $authors[(string)$author['id']] = (int)$author['id'] === 0 ? 'Технические операции / импорт' : ($author['name'] ?: 'Пользователь №'.$author['id']);
if ($values['author'] !== '' && !isset($authors[$values['author']])) $authors[$values['author']] = 'Пользователь №'.$values['author'];
?>
<section class="fm2-journal">
<header class="fm2-page-header"><div>
<?php if ($objectId !== null): ?><a href="<?=Html::encode($back)?>">К журналу инспекций</a><?php endif ?>
<h1><?=$objectId === null ? 'Журнал инспекций' : 'История объекта'?></h1>
<p><?=$objectId === null ? 'Лента изменений чек-листов и фотографий ФМ2. Новые события — сверху.' : Html::encode((string)($data['object']['address'] ?? 'Объект №'.$objectId))?></p>
<?php if ($data['object'] !== null): ?><p>Рег. № <?=Html::encode((string)($data['object']['registration'] ?: '—'))?> · Зав. № <?=Html::encode((string)($data['object']['factory'] ?: '—'))?> · ID <?=(int)$objectId?></p><?php endif ?>
</div><span class="fm2-journal-readonly">Только просмотр</span></header>
<form method="get" action="<?=Html::encode($path)?>" class="fm2-journal-filters<?=$objectId === null ? '' : ' fm2-journal-filters--history'?>" aria-label="Фильтры журнала">
<?php if ($objectId === null): ?>
<label class="shlz-field fm2-journal-search"><span class="shlz-field__label">Поиск объекта</span><span class="shlz-field__control"><input class="shlz-input" type="search" name="q" value="<?=Html::encode($values['q'])?>" placeholder="Адрес, ID, рег. или заводской номер" maxlength="200"></span></label>
<?php else: ?>
<?=Html::hiddenInput('q', $values['q'])?><?=Html::hiddenInput('list_page', (string)$listPage)?><?=Html::hiddenInput('stale', $values['stale'])?>
<?php endif ?>
<?php foreach (['author'=>['Автор',$authors], 'period'=>['Период',['all'=>'За всё время','today'=>'Сегодня','7'=>'За 7 дней','30'=>'За 30 дней','custom'=>'Указать даты']], 'kind'=>['События',['all'=>'Чек-лист и фото','checklist'=>'Только чек-лист','photo'=>'Только фото']]] as $key => [$label,$options]): ?>
<?=ViewSupport::choice($key, $values[$key], $options, $label)?>
<?php endforeach ?>
<div class="fm2-journal-actions"><button class="shlz-button shlz-button--primary" type="submit">Показать</button></div>
<details class="fm2-journal-advanced"<?=($values['period'] === 'custom' || $values['stale'] !== 'all' || $filters->errors !== []) ? ' open' : ''?>>
<summary>Даты<?=$objectId === null ? ' и давность' : ''?></summary>
<div class="fm2-journal-advanced-fields">
<?php if ($objectId === null): ?><?=ViewSupport::choice('stale', $values['stale'], ['all'=>'Любая активность','14'=>'Более 14 дней','30'=>'Более 30 дней'], 'Без обновлений')?><?php endif ?>
<label class="shlz-field"><span class="shlz-field__label">Дата с</span><input class="shlz-input" type="date" name="from" value="<?=Html::encode($values['from'])?>" aria-describedby="journal-dates-hint"></label>
<label class="shlz-field"><span class="shlz-field__label">Дата по</span><input class="shlz-input" type="date" name="to" value="<?=Html::encode($values['to'])?>" aria-describedby="journal-dates-hint"></label>
<p id="journal-dates-hint" class="fm2-journal-hint">Для своих дат выберите «Указать даты». Время — московское. Давность обновления оценивается по всей активности объекта.</p>
</div></details>
<a class="fm2-journal-reset" href="<?=Html::encode($path.($objectId === null ? '' : '?list_page='.$listPage))?>">Сбросить</a>
</form>
<p class="fm2-journal-note">Время приёма сервером, МСК — не время выезда или съёмки.</p>
<?php if ($filters->errors !== []): ?>
<div class="shlz-alert shlz-alert--danger" role="alert"><strong>Проверьте фильтры</strong><p><?=Html::encode(implode(' ', $filters->errors))?></p></div>
<?php elseif (!$available): ?>
<div class="shlz-alert shlz-alert--danger" role="alert"><strong>Журнал временно недоступен</strong><p>Не удалось прочитать данные. Повторите запрос позже.</p><a href="<?=Html::encode($path.'?'.http_build_query($params))?>">Повторить</a></div>
<?php elseif ($data['rows'] === []): ?>
<div class="shlz-empty-state shlz-empty-state--simple"><div class="shlz-empty-state__content"><h2>Записей не найдено</h2><p><?=$params === [] ? 'Здесь появятся сохранённые события ФМ2.' : 'Измените условия или сбросьте фильтры.'?></p></div></div>
<?php else: ?>
<p class="fm2-journal-count">Событий: <?=(int)$data['total']?> · Показано <?=count($data['rows'])?></p>
<?php if ($objectId === null): ?>
<div class="shlz-table-wrap"><table class="shlz-table fm2-journal-table"><thead class="shlz-table__head"><tr class="shlz-table__row"><th class="shlz-table__cell fm2-journal-object-cell" scope="col">Объект</th><th class="shlz-table__cell" scope="col">Действие</th><th class="shlz-table__cell fm2-journal-byline-cell" scope="col">Время и автор</th></tr></thead><tbody>
<?php foreach ($data['rows'] as $event): ?>
<tr class="shlz-table__row"><td class="shlz-table__cell fm2-journal-object-cell"><a class="fm2-journal-object" href="<?=Html::encode('/pilot/activity-journal/objects/'.(int)$event['object_id'].'?'.http_build_query($params + ['list_page'=>$data['page']]))?>"><?=Html::encode((string)($event['address'] ?: 'Адрес не указан'))?></a><p class="fm2-journal-reference">ID <?=(int)$event['object_id']?><?=$event['registration'] ? ' · Рег. № '.Html::encode((string)$event['registration']) : ''?><?=$event['factory'] ? ' · Зав. № '.Html::encode((string)$event['factory']) : ''?><?=$event['entrance'] ? ' · Подъезд '.Html::encode((string)$event['entrance']) : ''?></p>
</td><td class="shlz-table__cell fm2-journal-action-cell"><?=$this->render('activity-journal-event', ['event'=>$event, 'mode'=>'content'])?></td>
<td class="shlz-table__cell fm2-journal-byline-cell"><?=$this->render('activity-journal-event', ['event'=>$event, 'mode'=>'metadata'])?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php else: ?>
<ol class="fm2-journal-history" aria-label="События объекта">
<?php foreach ($data['rows'] as $event): ?><li><?=$this->render('activity-journal-event', compact('event'))?></li><?php endforeach ?>
</ol>
<?php endif ?>
<?=ViewSupport::pagination($path, (int)$data['page'], (int)$data['pages'], (int)$data['total'], 50, $params + ($objectId === null ? [] : ['list_page'=>$listPage]), 'Страницы журнала')?>
<?php endif ?>
</section>
<?php ViewSupport::end($this); ?>
