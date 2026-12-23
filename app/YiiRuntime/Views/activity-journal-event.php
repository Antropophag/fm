<?php

declare(strict_types=1);

use yii\helpers\Html;

$mode ??= 'full';
$labels = ['item_completed'=>'Выполнен пункт', 'item_installers_changed'=>'Изменены исполнители', 'completion_retracted'=>'Снята отметка', 'section_completed'=>'Завершён раздел', 'photo_uploaded'=>'Добавлено фото', 'photo_revoked'=>'Фото отозвано'];
$date = static function (string $value): string {
    if ($value === '') return 'Время не указано';
    try { return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('Europe/Moscow'))->format('d.m.Y H:i:s'); }
    catch (Throwable) { return 'Время не указано'; }
};
$url = '/pilot/activity-journal/objects/'.(int)$event['object_id'].'/photos/'.(int)$event['photo_id'];
?>
<?php if ($mode === 'full'): ?><div class="fm2-journal-record"><?php endif ?>
<?php if ($mode !== 'metadata'): ?>
<article class="fm2-journal-event" data-event-id="<?=(int)$event['id']?>">
<div class="fm2-journal-event-copy">
<p><span class="fm2-journal-action"><?=Html::encode($labels[$event['operation_type']] ?? 'Событие чек-листа')?></span><?php if ($event['item'] !== ''): ?> · <?=Html::encode($event['item'])?><?php endif ?></p>
<p class="fm2-journal-meta"><?=Html::encode($event['section'])?><?php if ($event['imported']): ?> · Импортированная запись ФМ2<?php endif ?></p>
<?php if ($event['reason'] !== ''): ?><p class="fm2-journal-meta">Причина: <?=Html::encode($event['reason'])?></p><?php endif ?>
<?php if ($event['operation_type'] === 'photo_uploaded' && $event['revoked']): ?><p class="fm2-journal-meta">Фото отозвано — просмотр недоступен</p>
<?php elseif ($event['operation_type'] === 'photo_uploaded' && !$event['photo_available']): ?><p class="fm2-journal-meta">Файл фото недоступен</p><?php endif ?>
</div>
<?php if ($event['operation_type'] === 'photo_uploaded' && !$event['revoked'] && $event['photo_available']): ?>
<a class="fm2-journal-photo" href="<?=Html::encode($url)?>" target="_blank" rel="noopener" aria-label="Открыть фото объекта №<?=(int)$event['object_id']?> в новой вкладке" title="Открыть фото в новой вкладке"><img src="<?=Html::encode($url.'?variant=thumbnail')?>" alt="Фото объекта №<?=(int)$event['object_id']?>, <?=Html::encode($date($event['server_received_at']))?>" width="72" height="54" loading="lazy"></a>
<?php endif ?>
</article>
<?php endif ?>
<?php if ($mode !== 'content'): ?>
<div class="fm2-journal-byline">
<?php $hasSourceTime = $event['device_time'] !== '' && $date($event['device_time']) !== $date($event['server_received_at']); ?>
<?php if ($hasSourceTime): ?><details class="fm2-journal-source-time"><summary title="Показать время устройства / источника"><?php endif ?>
<time datetime="<?=Html::encode($event['server_received_at'])?>"><?=Html::encode($date($event['server_received_at']))?></time>
<?php if ($hasSourceTime): ?><span class="fm2-visually-hidden"> — показать время устройства / источника</span></summary><p class="fm2-journal-meta">Время устройства / источника: <?=Html::encode($date($event['device_time']))?></p></details><?php endif ?>
<p class="fm2-journal-meta"><?=Html::encode($event['author'])?></p>
</div>
<?php endif ?>
<?php if ($mode === 'full'): ?></div><?php endif ?>
