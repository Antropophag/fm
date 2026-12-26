<?php
declare(strict_types=1);
use FMonitor2\YiiRuntime\ViewSupport;
use yii\helpers\Html;

$sync=$ticketRegister['sync'];
$claimPath='/pilot/objects/'.(int)$id.'/reclamations';
$moscow=new DateTimeZone('Europe/Moscow');
$localDay=static fn(string $utc):DateTimeImmutable => (new DateTimeImmutable($utc,new DateTimeZone('UTC')))->setTimezone($moscow)->setTime(0,0);
$problem=match($ticketRegister['binding']) {
    'missing'=>'Для поиска заявок нужен заводской номер в формате 12345.01.',
    'ambiguous'=>'Заводской номер указан у нескольких объектов. Проверьте привязку.',
    default=>null,
};
?>
<section class="shlz-tabs__panel fm2-object-tab-panel" id="object-panel-claims" role="tabpanel" aria-labelledby="object-tab-claims"<?= $initialTab==='claims'?'':' hidden' ?>>
<div class="fm2-tab-section fm2-reclamations" id="equipment-reclamations">
    <div class="fm2-reclamations__head">
        <div><h3>Рекламации по оборудованию</h3>
            <small>osTicket · <?= !empty($sync['last_success'])?'Обновлено '.$date($sync['last_success'].' UTC',true).' МСК':'Нет данных синхронизации' ?></small>
        </div>
        <?php if ($canWriteReclamation): ?>
        <details><summary class="shlz-button shlz-button--secondary">Добавить рекламацию</summary>
            <form method="post" action="<?= $claimPath ?>">
                <?= Html::hiddenInput('_csrf',$csrf),Html::hiddenInput('requestId',ViewSupport::uuid()) ?>
                <label class="shlz-field"><span class="shlz-field__label">Номер рекламации</span><input class="shlz-input" name="number" maxlength="255" required></label>
                <label class="shlz-field"><span class="shlz-field__label">Дней задержки</span><input class="shlz-input" type="number" name="delayDays" min="1" max="65535" step="1" required></label>
                <button class="shlz-button shlz-button--primary" type="submit">Добавить</button>
            </form>
        </details>
        <?php endif ?>
    </div>
    <?php if ($problem): ?><p role="status"><?= $problem ?></p><?php endif ?>
    <?php if (!empty($sync['failure'])): ?><p role="status">Не удалось обновить osTicket. Показаны последние сохранённые сведения.</p>
    <?php elseif (!empty($sync['through_at']) && strtotime($sync['through_at'].' UTC')<time()-7200): ?><p role="status">Сведения osTicket могут быть устаревшими.</p><?php endif ?>
    <?php if (!$claims): ?>
        <?php if (!$problem && !empty($sync['last_success']) && !$sync['failure']): ?><p class="fm2-reclamations__empty">Рекламаций не найдено.</p><?php endif ?>
    <?php else: ?>
    <div class="shlz-table-wrap"><table class="shlz-table" aria-label="Рекламации по оборудованию">
        <thead class="shlz-table__head"><tr class="shlz-table__row">
            <?php foreach (['Заявка','Причина','Создана','Закрыта','Статус','Задержка'] as $label): ?><th class="shlz-table__cell" scope="col"><?= $label ?></th><?php endforeach ?>
        </tr></thead>
        <tbody>
        <?php foreach ($claims as $i=>$claim):
            $imported=$claim['version']!==null;
            $editable=$canWriteReclamation && $claim['matched'];
            $delay=$claim['days'];
            $label=$delay===null?($editable?'Указать':'Не определена'):($delay===0?'Нет':$plural($delay));
            $number=Html::encode($claim['number']); ?>
            <tr class="shlz-table__row">
                <td class="shlz-table__cell">
                <?php if ($imported):
                    $direct=!empty($claim['ticketId']);
                    $url='https://service.shlz.ru/scp/tickets.php?'.($direct?'id='.(int)$claim['ticketId']:'a=search&query='.rawurlencode($claim['number'])); ?>
                    <a class="shlz-link" href="<?= Html::encode($url) ?>" target="_blank" rel="noopener noreferrer" title="<?= $direct?'Открыть заявку':'Найти по номеру' ?> в osTicket (новая вкладка)">
                        № <?= $number ?>
                        <span aria-hidden="true">↗</span>
                    </a>
                    <?php if (!$claim['matched']): ?><small>Привязка изменилась</small><?php endif ?>
                <?php else: ?><?= $number ?><?php endif ?>
                </td>
                <td class="shlz-table__cell"><?= Html::encode(($claim['reason']??'')!==''?$claim['reason']:'—') ?></td>
                <?php foreach (['created'=>'Создана','closed'=>'Закрыта'] as $key=>$caption): ?>
                <td class="shlz-table__cell" data-caption="<?= $caption ?>"><?php if (isset($claim[$key])): $day=$localDay($claim[$key]); ?><time datetime="<?= $day->format('Y-m-d') ?>"><?= $day->format('d.m.') ?><span class="fm2-century"><?= substr($day->format('Y'),0,2) ?></span><?= $day->format('y') ?></time><?php else: ?>—<?php endif ?></td>
                <?php endforeach ?>
                <td class="shlz-table__cell"><span class="shlz-status <?= $imported && !$claim['closed']?'shlz-status--orange':'shlz-status--neutral' ?>"><?= Html::encode($claim['status']??'Вручную') ?></span></td>
                <td class="shlz-table__cell" data-caption="Задержка">
                    <?php if ($editable): ?><button type="button" class="shlz-link" data-assess="decision-<?= $i ?>" aria-label="Задержка по заявке № <?= $number ?>: <?= $label ?>"><?= $label ?></button>
                    <?php else: ?><?= $label ?><?php endif ?>
                </td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table></div>
    <div class="fm2-reclamations__total"><span>Учтённая задержка: <strong><?= $plural($reclamations['totalDays']) ?></strong></span></div>
    <?php endif ?>
</div>
<?php if ($canWriteReclamation): foreach ($claims as $i=>$claim): if (!$claim['matched']) continue;
    $delay=$claim['days'];
    $end=$claim['closed']?$localDay($claim['closed']):new DateTimeImmutable('today',$moscow);
    $duration=(int)$localDay($claim['created'])->diff($end)->format('%a'); ?>
<dialog class="shlz-modal fm2-delay-modal" id="decision-<?= $i ?>" aria-labelledby="decision-title-<?= $i ?>">
<form method="post" action="<?= $claimPath ?>/assess" class="shlz-modal__surface">
    <?= Html::hiddenInput('_csrf',$csrf),Html::hiddenInput('requestId',ViewSupport::uuid()),Html::hiddenInput('versionId',$claim['version']),Html::hiddenInput('expectedRevision',$claim['revision']) ?>
    <header class="shlz-modal__header">
        <h2 class="shlz-modal__title" id="decision-title-<?= $i ?>">Задержка монтажа по заявке № <?= Html::encode($claim['number']) ?></h2>
        <button class="shlz-modal__close" type="button" data-cancel-delay aria-label="Закрыть">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M4 4l10 10M14 4L4 14"/></svg>
        </button>
    </header>
    <div class="shlz-modal__body">
        <p><?= $claim['closed']?'Обработка в osTicket':'С момента создания в osTicket' ?>: <?= $plural($duration) ?>. Эти дни не добавляются автоматически.</p>
        <label><input class="shlz-radio" type="radio" name="impact" value="no" required <?= $delay===0?'checked':'' ?>> Не повлияла на срок монтажа</label>
        <label><input class="shlz-radio" type="radio" name="impact" value="yes" <?= $delay>0?'checked':'' ?>> Задержала монтаж</label>
        <label class="shlz-field" data-delay-field <?= $delay>0?'':'hidden' ?>><span class="shlz-field__label">Задержка, календарных дней</span><span class="shlz-field__control"><input class="shlz-input" type="number" name="delayDays" min="1" max="65535" required value="<?= $delay?:'' ?>" <?= $delay>0?'':'disabled' ?>></span></label>
        <label class="shlz-field shlz-field--textarea"><span class="shlz-field__label">Комментарий (необязательно)</span><span class="shlz-field__control"><textarea class="shlz-textarea" name="note" maxlength="500"><?= Html::encode($claim['note']) ?></textarea></span></label>
        <?php if ($claim['history']): ?><details><summary>История оценок</summary>
            <?php foreach (array_reverse($claim['history']) as $entry): ?><p><?= $date($entry['recorded_at'].' UTC',true) ?> МСК · Пользователь № <?= (int)$entry['actor_user_id'] ?> · <?= $plural((int)$entry['delay_days']) ?><br><?= Html::encode($entry['note']) ?></p><?php endforeach ?>
        </details><?php endif ?>
    </div>
    <footer class="shlz-modal__footer"><button class="shlz-button shlz-button--secondary" data-cancel-delay type="button">Отмена</button><button class="shlz-button shlz-button--primary" type="submit">Сохранить</button></footer>
</form></dialog>
<?php endforeach; endif ?>
</section>
