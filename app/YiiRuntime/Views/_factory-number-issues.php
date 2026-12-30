<?php
declare(strict_types=1);
use yii\helpers\Html;

$explanations = $assignmentChecks + [
    'ambiguous_equipment'=>'По характеристикам нельзя однозначно определить лифт.',
    'house_unknown'=>'Не удалось определить дом по адресу 1С.',
    'entrance_unknown'=>'Не удалось определить подъезд в одном из источников.',
    'address_reference_conflict'=>'Текст адреса и идентификатор дома в 1С противоречат друг другу.',
    'order_not_qualified'=>'В 1С нет подтверждённого действующего заказа.',
    'ambiguous_number'=>'Найдено несколько опросных листов с этим номером.',
    'source_not_ready'=>'Данные 1С ещё не подтверждены.',
    'not_in_snapshot'=>'Проверьте написание номера и наличие опросного листа.',
];
?>
<?php if ($counts === null): ?>
<p role="status">Проверка заполненных номеров появится после следующей публикации сверки.</p>
<?php else: ?>
<?php if (!$rows): ?>
<p role="status"><?=array_sum($counts) ? 'По заданным условиям ничего не найдено. Сбросьте фильтры.' : 'В этом снимке нет заполненных номеров, требующих проверки.'?></p>
<?php else: ?>
<ul class="fm2-issues" aria-label="Проверка заполненных номеров">
<?php foreach ($rows as $issue):
    $fm = $issue['fm'];
    $kind = $issue['kind'];
    $peer = $issue['peer'] ?? null;
    $changes = $issue['differences'] + $issue['unknown']; ?>
    <li>
        <div><a href="/pilot/objects/<?=(int)$issue['objectId']?>"><?=Html::encode($fmAddress($fm,null))?></a>
            <span>Подъезд <?=Html::encode($value($fm['entrance']))?> · Рег. № <?=Html::encode($value($fm['registrationNumber'] ?? null))?></span>
        </div>
        <div><span>Заводской № в FM</span><strong><?=Html::encode($fm['factoryNumber'])?></strong></div>
        <div><strong><?=$issueLabels[$kind]?></strong>
        <?php if ($kind === 'swap' || $kind === 'entrance'): ?>
            <p>В 1С этот номер относится к подъезду <?=Html::encode($value($issue['sourceEntrance']))?>.</p>
            <?php if ($peer): ?>
            <p>Для подъезда <?=Html::encode($fm['entrance'])?> в 1С указан № <strong><?=Html::encode($peer['factoryNumber'])?></strong>. В FM он у <a href="/pilot/objects/<?=(int)$peer['objectId']?>">лифта с рег. № <?=Html::encode($value($peer['registrationNumber'] ?? null))?></a>.</p>
            <?php endif ?>
        <?php elseif ($changes): ?>
            <?php foreach ($changes as $field=>[$left,$right]): ?>
            <p><?=$fields[$field]?>: FM — <strong><?=Html::encode($value($left))?></strong>, 1С — <strong><?=Html::encode($right === null ? 'нет данных' : $right)?></strong>.</p>
            <?php endforeach ?>
        <?php else: ?>
            <?php if ($kind !== 'house'): ?><p><?=$explanations[$issue['check']] ?? 'Проверьте характеристики и связь с заказом в 1С.'?></p><?php endif ?>
            <?php if ($issue['sourceAddress']): ?><p>Адрес в 1С: <?=Html::encode($issue['sourceAddress'])?></p><?php endif ?>
        <?php endif ?>
        </div>
    </li>
<?php endforeach ?>
</ul>
<?php endif; endif ?>
