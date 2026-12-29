<?php
declare(strict_types=1);

use FMonitor2\YiiRuntime\RskrView;
use yii\helpers\Html;

$design = $row['design']['facts'] ?? [];
$status = $row['replacement']['facts'] ?? [];
$summary = Html::encode(RskrView::summary($row));
$when = static fn(?string $date): string => Html::encode(RskrView::date($date));
$period = static function (?string $start, ?string $end) use ($when): string {
    if (!$start && !$end) return 'Нет данных';
    if (!$start) return 'Окончание: '.$when($end).', начало не указано';
    if (!$end) return 'Начало: '.$when($start).', окончание не указано';
    return $when($start).' — '.$when($end);
};
$acts = static function (array $facts) use ($when): string {
    $first = $facts['firstAct'] ?? null;
    $last = $facts['lastAct'] ?? null;
    if ($first && $last && $first !== $last) return 'Первый: '.$when($first).', последний: '.$when($last);
    if ($first || $last) return $when($first ?: $last);
    return match ($facts['act'] ?? null) {true=>'Есть, дата не указана',false=>'Нет',default=>'Нет данных'};
};
if (!$design && !$status): ?>
    <span class="fm2-rskr-empty"><?= $summary ?></span>
<?php return; endif ?>
<?php if ($compact): ?>
    <details class="fm2-rskr-facts"><summary><?= $summary ?></summary>
<?php else: ?>
    <div class="fm2-tab-section">
        <h2>Договор <?= Html::encode($row['contract']) ?></h2>
        <p>Данные РСКР для сверки. Сроки и ход работ в ФМ2 не меняются.</p>
    </div>
<?php endif ?>
<div class="fm2-tab-section">
    <?php if (!$compact): ?><h2>Проектирование (ПСД)</h2><?php endif ?>
    <dl>
        <dt>План ПСД</dt><dd><?= $period($design['psdPlanStart'] ?? null, $design['psdPlanEnd'] ?? null) ?></dd>
        <?php if (!empty($design['psdActualStart']) || !empty($design['psdActualEnd'])): ?>
            <dt>Факт ПСД</dt><dd><?= $period($design['psdActualStart'], $design['psdActualEnd']) ?></dd>
        <?php endif ?>
        <dt>Согласование ПСД</dt><dd><?= match ($status['result'] ?? null) {
            'missing'=>'Нет строки ТМЦ', 'conflict'=>'Заявки ТМЦ расходятся',
            default=>Html::encode($status['psdStatus'] ?? 'Статус не указан'),
        } ?></dd>
        <?php if (!empty($status['psdChanged'])): ?><dt>Смена статуса</dt><dd><?= $when($status['psdChanged']) ?></dd><?php endif ?>
        <dt>Акт приёмки ПСД</dt><dd><?= $acts($design) ?></dd>
    </dl>
    <?php foreach (['design'=>'Сроки и акт · №05','replacement'=>'Статусы · ТМЦ'] as $key=>$source): if (empty($row[$key])) continue; ?>
        <p><?= $source ?>. Срез: <?= $when($row[$key]['snapshot']) ?>. Получен: <?= $when($row[$key]['received']) ?>.</p>
    <?php endforeach ?>
</div>
<?php if (!empty($status['tzkStatus']) || !empty($status['tzkChanged'])): ?>
    <div class="fm2-tab-section">
        <?php if (!$compact): ?><h2>ТЗК</h2><?php endif ?>
        <dl><dt>Согласование ТЗК</dt><dd><?= Html::encode($status['tzkStatus'] ?? 'Статус не указан') ?></dd>
            <?php if (!empty($status['tzkChanged'])): ?><dt>Смена статуса</dt><dd><?= $when($status['tzkChanged']) ?></dd><?php endif ?>
        </dl>
    </div>
<?php endif ?>
<?php if ($compact): ?></details><?php return; endif ?>
<?php $ops = $status['operations'] ?? null; if (!$ops) return; ?>
<div class="fm2-tab-section">
    <h2>Замена лифта</h2>
    <dl>
        <dt>По договору</dt><dd><?= $period($ops['planStart'], $ops['planEnd']) ?></dd>
        <dt>Фактически</dt><dd><?= $period($ops['actualStart'], $ops['actualEnd']) ?></dd>
        <dt>Выполнение</dt><dd><?= isset($ops['progress']) ? Html::encode(str_replace('.', ',', (string)$ops['progress'])).'%' : 'Нет данных' ?></dd>
        <dt>Статус работы</dt><dd><?= Html::encode($ops['status'] ?? 'Не указан') ?></dd>
        <dt>Акт приёмки работ</dt><dd><?= $acts($ops) ?></dd>
        <?php foreach ($ops['documents'] ?? [] as $doc): if (!str_starts_with(mb_strtolower($doc['type']), 'акт ввода лифта') || !$doc['date']) continue; ?>
            <dt>Акт ввода лифта</dt><dd><?= $when($doc['date']) ?> · <?= Html::encode($doc['status'] ?? 'Статус не указан') ?></dd>
        <?php endforeach ?>
    </dl>
    <p>Замена · №05. Срез: <?= $when($ops['snapshot'] ?? $row['replacement']['snapshot']) ?>.</p>
</div>
<?php if (!empty($ops['events'])): ?>
    <div class="fm2-tab-section">
        <h2>Перерывы в работе</h2>
        <dl><?php foreach ($ops['events'] as $event): ?>
            <dt><?= $when($event['date']) ?></dt><dd><?= ['pause'=>'Приостановка','resume'=>'Возобновление','downtime'=>'Акт простоя'][$event['type']] ?><?= $event['reason'] ? ': '.Html::encode($event['reason']) : '' ?></dd>
        <?php endforeach ?></dl>
        <p>Отчёт №01. Срез: <?= $when($ops['eventsSnapshot'] ?? $row['replacement']['snapshot']) ?>.</p>
    </div>
<?php endif ?>
<?php if (!empty($ops['documents'])): ?>
    <div class="fm2-tab-section">
        <h2>Документы РСКР (<?= count($ops['documents']) ?>)</h2>
        <p>Реестр КР. Срез: <?= $when($ops['documentsSnapshot'] ?? $row['replacement']['snapshot']) ?>. Указана дата составления.</p>
        <dl><?php foreach ($ops['documents'] as $doc): ?>
            <dt><?= $when($doc['date']) ?></dt><dd><?= Html::encode($doc['type']) ?><?= $doc['number'] ? ' № '.Html::encode($doc['number']) : '' ?>
                <p><?= Html::encode($doc['status'] ?? 'Статус не указан') ?><?= $doc['created'] ? ' · создано '.$when($doc['created']) : '' ?></p>
            </dd>
        <?php endforeach ?></dl>
    </div>
<?php endif ?>
