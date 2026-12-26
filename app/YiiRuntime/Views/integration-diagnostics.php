<?php
declare(strict_types=1);
use yii\helpers\Html;

[$title, $heading, $empty, $columns] = match ($source) {
    'workforce' => ['Кадровая интеграция Битрикс', 'Не сопоставленные работники', 'Не сопоставленных работников нет.',
        ['installer_tab_id'=>'Табельный номер', 'fio'=>'Работник', 'position'=>'Должность', 'workforce_source_updated_at'=>'Обновлено']],
    'addresses' => ['Сверка адресов с 1С ERP', '', '', []],
    'mail' => ['Почтовые рассылки', '', '', []],
    'equipment' => ['Готовность и отгрузки грузомест · 1С ERP', 'Диагностика ERP', 'Диагностических записей ERP нет.',
        ['source_order_hmac'=>'Заказ (HMAC)', 'reason'=>'Причина', 'created_at'=>'Создано']],
    'jobs' => ['Неуспешные фоновые задания', '', 'Неуспешных фоновых заданий нет.',
        ['job_id'=>'ID', 'job_type'=>'Тип', 'attempt'=>'Попытка', 'failure_code'=>'Код ошибки', 'completed_at_utc'=>'Завершено']],
};
$id = $source === 'jobs' ? 'jobs-list' : $source.'-summary';
?>
<section class="fm2-integration-group" aria-labelledby="<?= $id ?>">
    <h2 id="<?= $id ?>"><?= $title ?></h2>
    <?php if ($history !== null): ?>
        <?php if ($source === 'mail' && $data['available']): ?>
            <p>В очереди: <?= (int)$data['pending'] ?> · Принято сервером: <?= (int)$data['delivered'] ?> · Ошибок: <?= (int)$data['dead'] ?></p>
            <p>Еженедельный отчёт ФКР · Формирование: <?php if ($data['weekly']): ?><?= $badge($data['weekly']['status']) ?> <?= Html::encode($date($data['weekly']['at'])) ?><?php else: ?>нет данных<?php endif ?></p>
            <p class="fm2-last-import">Приём письма почтовым сервером не подтверждает доставку в почтовый ящик.</p>
        <?php elseif ($source === 'addresses'): ?>
            <p class="fm2-last-import">Ежедневная сверка загружает данные из 1С. Повторная сверка использует сохранённые данные.</p>
        <?php elseif ($data['success']): $success = $data['success']; ?>
            <p class="fm2-last-import">Последний успешный обмен ·
            <?php if ($source === 'workforce'): ?>
                Доставлено: <?= (int)$success['delivered_count'] ?> · Изменено: <?= (int)$success['material_change_count'] ?> · Отсутствуют: <?= (int)$success['missing_count'] ?>
            <?php else: $counts = $success['counts']; ?>
                Успешно обработано: <?= $counts['matched'] ?? '—' ?> · Не найдены: <?= $counts['unmatched'] ?? '—' ?> · Неоднозначны: <?= $counts['ambiguous'] ?? '—' ?>
            <?php endif ?>
            </p>
        <?php endif ?>
        <h3 id="<?= $source ?>-history"><?= $source === 'mail' ? 'История отправки' : 'История запусков' ?></h3>
        <?php if (!$history['available']): ?>
            <p class="shlz-alert shlz-alert--danger">История недоступна</p>
        <?php elseif (!$history['rows']): ?>
            <p>Нет зарегистрированных запусков</p>
        <?php else: ?>
            <div class="shlz-table-wrap" data-mobile-strategy="contained-scroll" tabindex="0">
                <table class="shlz-table" aria-labelledby="<?= $source ?>-history">
                    <thead class="shlz-table__head"><tr class="shlz-table__row">
                        <th class="shlz-table__cell"><?= $source === 'mail' ? 'Создано' : 'Запуск' ?></th>
                        <?php if ($source === 'addresses' || $source === 'mail'): ?><th class="shlz-table__cell"><?= $source === 'mail' ? 'Письмо' : 'Вид сверки' ?></th><?php endif ?>
                        <th class="shlz-table__cell">Результат</th><th class="shlz-table__cell"><?= $source === 'mail' ? 'Принято сервером или причина ошибки' : 'Показатели или причина ошибки' ?></th>
                    </tr></thead>
                    <tbody><?php foreach ($history['rows'] as $row): ?>
                        <tr class="shlz-table__row">
                            <td class="shlz-table__cell"><?= Html::a(Html::encode($date($row['started_at'] ?? $row['observed_at'] ?? null)), $url($source, ['run'=>$row['id']]), ['class'=>'shlz-link']) ?></td>
                            <?php if ($source === 'addresses'): ?><td class="shlz-table__cell"><?= $row['kind'] === 'daily' ? 'Ежедневная' : 'Повторная' ?></td><?php endif ?>
                            <?php if ($source === 'mail'): ?><td class="shlz-table__cell"><?= Html::encode($row['title']) ?> № <?= (int)$row['id'] ?></td><?php endif ?>
                            <td class="shlz-table__cell"><?= $badge($row['status']) ?></td>
                            <?php $info = $source === 'mail' ? ($row['finished_at'] ? $date($row['finished_at']) : '')
                                : implode(' · ', array_map(static fn($k,$v)=>$k.': '.$v, array_keys($row['counts']), $row['counts'])); ?>
                            <td class="shlz-table__cell"><?= Html::encode($row['failure_code'] ?? ($info ?: '—')) ?></td>
                        </tr>
                    <?php endforeach ?></tbody>
                </table>
            </div>
            <?= $pager($source.'RunsPage', $history, $source) ?>
        <?php endif ?>
        <?php if ($heading === ''): ?></section><?php return; endif ?>
        <div class="fm2-integration-diagnostic">
            <h3 id="<?= $source ?>-list"><?= $heading ?></h3>
            <?php if ($source === 'workforce'): ?><p>Текущее состояние каталога. Детали конфликтов идентичности не регистрируются.</p><?php endif ?>
    <?php endif ?>
    <?php if (!$data['available']): ?>
        <p class="shlz-alert shlz-alert--danger"><?= $source === 'jobs' ? 'Данные заданий недоступны' : 'Данные недоступны' ?></p>
    <?php elseif (!$data['rows']): ?>
        <div class="shlz-empty-state shlz-empty-state--simple"><div class="shlz-empty-state__content"><p><?= $empty ?></p></div></div>
    <?php else: ?>
        <div class="shlz-table-wrap" data-mobile-strategy="contained-scroll" tabindex="0">
            <table class="shlz-table" aria-labelledby="<?= $source ?>-list">
                <thead class="shlz-table__head"><tr class="shlz-table__row"><?php foreach ($columns as $label): ?><th class="shlz-table__cell"><?= $label ?></th><?php endforeach ?></tr></thead>
                <tbody><?php foreach ($data['rows'] as $row): ?>
                    <tr class="shlz-table__row"><?php foreach ($columns as $field=>$label): ?>
                        <td class="shlz-table__cell"><?= Html::encode(match ($field) {
                            'created_at','completed_at_utc','workforce_source_updated_at' => $date($row[$field]),
                            'source_order_hmac' => substr($row[$field], 0, 12),
                            'job_type' => match ($row[$field]) {
                                'installer-utilization.capture' => 'Снимок загрузки монтажников',
                                'outbox.dispatch' => 'Отправка письма',
                                'weekly-fkr-report.generate' => 'Подготовка отчёта ФКР',
                                'erp.factory-number.reconcile' => 'Сверка адресов с 1С',
                                'erp.equipment-facts.sync' => 'Готовность и отгрузки',
                                'workforce.sync' => 'Обновление кадров',
                                'bitrix.order-document-links.sync' => 'Документация Битрикс',
                                default => (string)$row[$field],
                            },
                            'failure_code' => $row[$field] === 'CONFIGURATION_INVALID' ? 'Неверные настройки или параметры задания (CONFIGURATION_INVALID)' : (string)$row[$field],
                            default => (string)$row[$field],
                        }) ?></td>
                    <?php endforeach ?></tr>
                <?php endforeach ?></tbody>
            </table>
        </div>
        <?= $pager($source.'Page', $data, $source) ?>
    <?php endif ?>
    <?php if ($history !== null): ?></div><?php endif ?>
</section>
