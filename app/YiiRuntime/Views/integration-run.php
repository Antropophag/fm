<?php
declare(strict_types=1);
use yii\helpers\Html;
?>
<section class="fm2-integration-group fm2-run" aria-labelledby="run-title">
    <?= Html::a('К истории запусков', $url($source), ['class'=>'shlz-link']) ?>
    <h2 id="run-title"><?= $source === 'mail' ? 'История отправки' : 'Детали запуска' ?></h2>
    <?php if (!empty($detail['missing'])): ?>
        <p>Запуск не найден в этой интеграции.</p>
    <?php elseif (!$detail['available']): ?>
        <p class="shlz-alert shlz-alert--danger">Не удалось загрузить сведения о запуске.</p>
    <?php else: $run = $detail['run']; ?>
        <?php if ($source === 'addresses'): ?><p><?= $run['kind'] === 'daily' ? 'Ежедневная сверка с 1С' : 'Повторная сверка по сохранённым данным' ?></p><?php endif ?>
        <?php if ($source === 'mail'): ?><p><?= Html::encode($run['title']) ?> · Письмо № <?= Html::encode($run['id']) ?></p><?php endif ?>
        <?php if ($run['status'] === 'expired'): ?><p>Обработчик не ответил вовремя. Проверьте следующую попытку этого задания.</p><?php endif ?>
        <p><?= $badge($run['status']) ?> <?= Html::encode($date($run['started_at'] ?? $run['observed_at'] ?? null)) ?>
            <?php if (!empty($run['finished_at']) && $source !== 'addresses'): ?> · <?= $source === 'mail' ? 'Принято сервером' : 'Завершён' ?> <?= Html::encode($date($run['finished_at'])) ?><?php endif ?>
            <?php if (isset($run['job_id'])): ?> · Задание #<?= (int)$run['job_id'] ?> · Попытка <?= (int)$run['attempt'] ?><?php endif ?>
        </p>
        <?php if ($run['failure_code']): ?><p class="shlz-alert shlz-alert--danger">Причина: <?= Html::encode($run['failure_code']) ?></p><?php endif ?>
        <?php if ($run['counts']): ?>
            <dl class="fm2-integration-summary">
                <?php foreach ($run['counts'] as $label=>$value): ?>
                    <div><dt><?= Html::encode($label) ?></dt><dd><?= (int)$value ?></dd></div>
                <?php endforeach ?>
            </dl>
        <?php endif ?>
        <?php if ($detail['notice']): ?><p><?= Html::encode($detail['notice']) ?></p><?php endif ?>
        <?php if (!$detail['rows'] && in_array($source, ['equipment','workforce'], true)): ?><p>Записей об изменениях нет.</p><?php endif ?>
        <?php if ($detail['rows']): ?>
            <h3 id="run-rows"><?= $source === 'mail' ? 'Попытки отправки' : 'Записи запуска' ?>: <?= (int)$detail['total'] ?></h3>
            <div class="shlz-table-wrap" data-mobile-strategy="contained-scroll" tabindex="0">
                <table class="shlz-table" aria-labelledby="run-rows">
                    <thead class="shlz-table__head"><tr class="shlz-table__row">
                        <?php foreach ($detail['columns'] as $label): ?><th class="shlz-table__cell"><?= Html::encode($label) ?></th><?php endforeach ?>
                    </tr></thead>
                    <tbody><?php foreach ($detail['rows'] as $row): ?>
                        <tr class="shlz-table__row"><?php foreach ($detail['columns'] as $field=>$label): ?>
                            <td class="shlz-table__cell"><span class="fm2-run-label" aria-hidden="true"><?= Html::encode($label) ?></span><span><?php foreach ((array)($row[$field] ?? '—') as $index=>$value): ?><?= $index ? '<br>' : '' ?><?= Html::encode((string)$value) ?><?php endforeach ?></span></td>
                        <?php endforeach ?></tr>
                    <?php endforeach ?></tbody>
                </table>
            </div>
            <?= $pager('detailPage', $detail, $source, ['run'=>$run['id']]) ?>
        <?php endif ?>
    <?php endif ?>
</section>
