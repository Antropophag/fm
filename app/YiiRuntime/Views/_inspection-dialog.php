<?php

declare(strict_types=1);

use FMonitor2\YiiRuntime\ViewSupport;
use yii\helpers\Html;

// The object queue schedules a date; construction control also versions and cancels plans.
$failedPlan = $managePlan ? $failedInspection : [];
?>
<dialog class="shlz-modal fm2-inspection-dialog" data-inspection-dialog<?= $failedPlan ? ' data-inspection-failed' : '' ?> aria-labelledby="inspection-dialog-title">
    <form method="post" class="shlz-modal__surface" data-inspection-form>
        <header class="shlz-modal__header">
            <h2 class="shlz-modal__title" id="inspection-dialog-title" data-inspection-title>Запланировать инспекцию</h2>
            <button class="shlz-modal__close" type="button" aria-label="Закрыть" data-inspection-close>
                <img src="/pilot/assets/shlz-icons/close.svg" width="20" height="20" alt="">
            </button>
        </header>
        <div class="shlz-modal__body">
            <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->csrfToken) ?>
            <?php if ($managePlan): ?>
                <?php if ($inspectionMessage !== ''): ?><p class="shlz-alert" role="alert"><?= Html::encode($inspectionMessage) ?></p><?php endif ?>
                <?= Html::hiddenInput('action', (string)($failedPlan['action'] ?? 'create'), ['data-inspection-command'=>true]) ?>
                <?= Html::hiddenInput('planId', (string)($failedPlan['planId'] ?? '')) ?>
                <?= Html::hiddenInput('expectedVersion', (string)($failedPlan['expectedVersion'] ?? '0')) ?>
                <?= Html::hiddenInput('requestId', (string)($failedPlan['requestId'] ?? ViewSupport::uuid())) ?>
                <?php foreach (['ownership','query','completed'] as $filter): ?>
                    <?= Html::hiddenInput($filter, (string)$filters[$filter]) ?>
                <?php endforeach ?>
                <div class="fm2-date-picker" data-inspection-date-field data-inspection-date-picker data-value="<?= Html::encode((string)($failedPlan['inspectionDate'] ?? $today)) ?>"></div>
            <?php else: ?>
                <label class="shlz-field">
                    <span class="shlz-field__label">Дата инспекции</span>
                    <span class="shlz-field__control"><?= Html::input('date', 'inspectionDate', $today, ['class'=>'shlz-input', 'min'=>$today, 'required'=>true]) ?></span>
                </label>
            <?php endif ?>
            <p data-inspection-hint><?= $managePlan ? 'Инспекция появится в календаре и списке стройконтроля.' : 'Инспекция появится в календаре назначенного инженера.' ?></p>
        </div>
        <footer class="shlz-modal__footer">
            <button class="shlz-button shlz-button--secondary" type="button" data-inspection-close>Закрыть</button>
            <?php if ($managePlan): ?><button class="shlz-button shlz-button--secondary" type="button" data-inspection-cancel hidden>Отменить инспекцию</button><?php endif ?>
            <button class="shlz-button shlz-button--primary" type="submit" data-inspection-submit>Запланировать</button>
        </footer>
    </form>
</dialog>
