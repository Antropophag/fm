<?php
declare(strict_types=1);

use FMonitor2\YiiRuntime\RskrView;
use yii\helpers\Html;

$design = $row['design']['facts'] ?? [];
$status = $row['replacement']['facts'] ?? [];
$summary = Html::encode(RskrView::summary($row));
$title = $compact ? '' : 'РСКР · ';
$when = static fn(?string $date): string => Html::encode(RskrView::date($date));
$period = static function (?string $start, ?string $end) use ($when): string {
    if (!$start && !$end) return 'Нет данных';
    if (!$start) return 'Окончание: '.$when($end).', начало не указано';
    if (!$end) return 'Начало: '.$when($start).', окончание не указано';
    return $when($start).' — '.$when($end);
};
if (!$design && !$status): ?>
    <span class="fm2-rskr-empty"><?= $title.$summary ?></span>
<?php else: ?>
    <details class="fm2-rskr-facts">
        <summary><?= $title.$summary ?></summary>
        <dl>
            <?php foreach (['psd'=>'ПСД','tzk'=>'ТЗК'] as $key=>$label): ?>
                <dt><?= $label ?></dt><dd><?= Html::encode($status[$key.'Status'] ?? 'Статус не указан') ?><?php if (!empty($status[$key.'Changed'])): ?> · <?= $when($status[$key.'Changed']) ?><?php endif ?></dd>
                <?php foreach (['Plan'=>'План','Actual'=>'Факт'] as $suffix=>$caption): ?>
                    <dt><?= $caption ?> · <?= $label ?></dt><dd><?= $period($design[$key.$suffix.'Start'] ?? null, $design[$key.$suffix.'End'] ?? null) ?></dd>
                <?php endforeach ?>
            <?php endforeach ?>
            <dt>Акт приёмки ПСД</dt><dd><?= match ($design['act'] ?? null) {true=>'Есть',false=>'Нет',default=>'Нет данных'} ?><?php if (!empty($design['firstAct'])): ?> · <?= $when($design['firstAct']) ?><?php endif ?><?php if (!empty($design['lastAct']) && $design['lastAct'] !== ($design['firstAct'] ?? null)): ?> · последний <?= $when($design['lastAct']) ?><?php endif ?></dd>
            <?php if ($design): ?>
                <dt>Перечень · ПСД</dt><dd><?= $period($design['contractStart'], $design['contractEnd']) ?></dd>
                <dt>Отчёт №08 · ПСД</dt><dd><?= $period($design['plan08Start'], $design['plan08End']) ?></dd>
            <?php endif ?>
        </dl>
        <?php foreach (['design'=>'Сроки и акт · №05, №08, перечень','replacement'=>'Статусы · ТМЦ'] as $key=>$source): if (empty($row[$key])) continue; ?>
            <p><?= $source ?>. Срез: <?= $when($row[$key]['snapshot']) ?>. Получен: <?= $when($row[$key]['received']) ?>.</p>
        <?php endforeach ?>
    </details>
<?php endif ?>
