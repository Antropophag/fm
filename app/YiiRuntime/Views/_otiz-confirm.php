<?php
declare(strict_types=1);

use FMonitor2\YiiRuntime\ViewSupport;
use yii\helpers\Html;

// The caller chooses the actions available for this calculation state.
foreach ($actions as $action):
    [$heading, $reason, $submit, $danger] = match ($action) {
        'delete' => ['Удалить черновик?', 'Причина удаления', 'Подтвердить удаление', true],
        'cancel' => ['Отменить расчёт?', 'Причина отмены', 'Подтвердить отмену', true],
        'replace' => ['Заменить расчёт?', 'Причина замены', 'Подтвердить замену', false],
        'accept' => ['Утвердить расчёт?', null, 'Подтвердить утверждение', false],
        'payments' => ['Подтвердите фактическую выплату', null, 'Подтвердить выплату', false],
        'reverse' => ['Отменить ошибочную отметку?', 'Причина', 'Подтвердить отмену отметки', true],
    };
    $payment = $action === 'payments';
    $reverse = $action === 'reverse';
    $group = $payment ? 'payment' : ($reverse ? 'reversal' : 'lifecycle');
    $path = $reverse ? 'payments/'.(int)$paymentId.'/reverse' : 'calculations/'.$id.'/'.$action;
    $amount = $reverse ? $calculation['paidCents'] : ($draft ? $calculation['totalCents'] : $calculation['remainingPayableCents']);
?>
<dialog class="shlz-modal fm2-otiz-confirm-dialog" data-v2-<?=$group?>-dialog<?=$group === 'lifecycle' ? '="'.$action.'"' : ''?> aria-labelledby="otiz-<?=$action?>-title">
    <div class="shlz-modal__surface">
        <header class="shlz-modal__header">
            <h2 class="shlz-modal__title" id="otiz-<?=$action?>-title"><?=$heading?></h2>
            <button type="button" class="shlz-modal__close" data-v2-<?=$group?>-cancel aria-label="Закрыть"><img src="/pilot/assets/shlz-icons/close.svg" width="20" height="20" alt=""></button>
        </header>
        <form method="post" action="/pilot/otiz/<?=$path?>" data-financial-form<?=$payment ? ' data-v2-payment-form' : ''?><?=$action === 'accept' ? ' class="fm2-otiz-v2-approve"' : ''?>>
            <input type="hidden" name="_csrf" value="<?=Html::encode($csrf)?>">
            <input type="hidden" name="operationId" value="<?=ViewSupport::uuid()?>">
            <?php if ($reverse): ?>
                <input type="hidden" name="kind" value="erroneous_mark">
            <?php else: ?>
                <input type="hidden" name="expectedRevision" value="<?=$rev?>">
            <?php endif ?>
            <?php if ($action === 'replace'): ?>
                <input type="hidden" name="reportDate" value="<?=Html::encode($calculation['reportDate'])?>">
            <?php endif ?>
            <div class="shlz-modal__body">
                <div data-confirm-summary>
                    <p>#<?=$id?> · <?=$date((string)$calculation['reportDate'])?> · <?=ViewSupport::otizObjectCount(count($calculation['objects']))?></p>
                    <?php if ($reverse): ?><p>Всего отмечено по расчёту:</p><?php endif ?>
                    <strong class="fm2-otiz-confirm-amount"><?=$rub((int)$amount)?></strong>
                    <?php if ($payment): ?><p>FMonitor только фиксирует выплату, выполненную вне FMonitor, и не переводит деньги.</p><?php endif ?>
                    <?php if ($reverse): ?><p>Допустимо только если перечисления денег не было. Это не возврат денег.</p><?php endif ?>
                </div>
                <?php if ($reason !== null): ?>
                    <label class="shlz-field"><span class="shlz-field__label"><?=$reason?></span><textarea class="shlz-input" name="reason" rows="3" required></textarea></label>
                <?php endif ?>
                <?php if ($reverse): ?>
                    <label class="shlz-choice"><input class="shlz-checkbox" type="checkbox" required> Подтверждаю, что перечисления денег не было</label>
                <?php elseif ($payment): ?>
                    <label class="shlz-field"><span class="shlz-field__label">Дата фактической выплаты</span><span class="shlz-field__control"><input class="shlz-input" type="date" name="paymentDate" required></span></label>
                <?php endif ?>
            </div>
            <footer class="shlz-modal__footer">
                <button class="shlz-button shlz-button--secondary" type="button" data-v2-<?=$group?>-cancel>Отмена</button>
                <button class="shlz-button shlz-button--<?=$danger ? 'danger' : 'primary'?>" type="submit"><?=$submit?></button>
            </footer>
        </form>
    </div>
</dialog>
<?php endforeach ?>
