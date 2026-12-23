<?php

declare(strict_types=1);

use yii\helpers\Html;

$labels = ['item_completed'=>'Выполнен пункт', 'item_installers_changed'=>'Изменены исполнители', 'completion_retracted'=>'Снята отметка', 'section_completed'=>'Завершён раздел', 'photo_uploaded'=>'Добавлено фото', 'photo_revoked'=>'Фото отозвано'];
$date = static function (string $value): string {
    try { return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('Europe/Moscow'))->format('d.m.Y H:i:s'); }
    catch (Throwable) { return 'Время не указано'; }
};
$url = '/pilot/activity-journal/objects/'.(int)$event['object_id'].'/photos/'.(int)$event['photo_id'];
?>
<article class="fm2-journal-event" data-event-id="<?=(int)$event['id']?>">
<time datetime="<?=Html::encode($event['server_received_at'])?>"><?=Html::encode($date($event['server_received_at']))?></time>
<p class="fm2-journal-meta"><?=Html::encode($event['author'])?></p>
<strong><?=Html::encode($labels[$event['operation_type']] ?? 'Событие чек-листа')?></strong>
<?php if ($event['item'] !== ''): ?><p><?=Html::encode($event['item'])?></p><?php endif ?>
<p class="fm2-journal-meta"><?=Html::encode($event['section'])?></p>
<?php if ($event['imported']): ?><p class="fm2-journal-meta">Импортированная запись ФМ2</p><?php endif ?>
<?php if ($date($event['device_time']) !== $date($event['server_received_at'])): ?><p class="fm2-journal-meta">Время устройства / источника: <?=Html::encode($date($event['device_time']))?></p><?php endif ?>
<?php if ($event['reason'] !== ''): ?><p>Причина: <?=Html::encode($event['reason'])?></p><?php endif ?>
<?php if ($event['operation_type'] === 'photo_uploaded'): ?>
<?php if ($event['revoked']): ?><p class="fm2-journal-meta">Фото отозвано — просмотр недоступен</p>
<?php elseif (!$event['photo_available']): ?><p class="fm2-journal-meta">Файл фото недоступен</p>
<?php else: ?><a class="fm2-journal-photo" href="<?=Html::encode($url)?>" target="_blank" rel="noopener"><img src="<?=Html::encode($url.'?variant=thumbnail')?>" alt="Фото объекта №<?=(int)$event['object_id']?>, <?=Html::encode($date($event['server_received_at']))?>" width="160" height="120" loading="lazy"><span>Открыть фото<span class="fm2-visually-hidden"> в новой вкладке</span></span></a><?php endif ?>
<?php endif ?>
</article>
