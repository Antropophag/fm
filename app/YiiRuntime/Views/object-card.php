<?php

declare(strict_types=1);

use FMonitor2\YiiRuntime\ViewSupport;
use FMonitor2\InstallationProcess\InstallationReadiness;
use FMonitor2\InstallationProcess\ObjectDetailsReferenceCatalogue;
use yii\helpers\Html;

$date = static function (?string $value, bool $withTime = false): string {
    if ($value === null || $value === '') return 'Неизвестно';
    try {
        $parsed = new DateTimeImmutable($value);
        if ($withTime) $parsed = $parsed->setTimezone(new DateTimeZone('Europe/Moscow'));
        return $parsed->format($withTime ? 'd.m.Y, H:i' : 'd.m.Y');
    } catch (Throwable) {
        return 'Неизвестно';
    }
};
$statusClasses = [
    'Требуется распоряжение' => 'shlz-status--orange',
    'Готов к открытию' => 'shlz-status--source-blue',
    'Монтажные работы' => 'shlz-status--cyan',
    'В работе' => 'shlz-status--cyan',
    'Документарное закрытие' => 'shlz-status--purple',
    'Работы завершены' => 'shlz-status--bright-green',
    'Требуется изменение' => 'shlz-status--pink',
];
$detailLabels = [
    'year' => 'Год замены', 'regnumber' => 'Регистрационный номер', 'unom' => 'Уникальный номер здания (UNOM)',
    'sourceArea' => 'Округ', 'sourceDistrict' => 'Район', 'area' => 'Округ', 'district' => 'Район',
    'address' => 'Адрес', 'entrance' => 'Подъезд', 'zavnumber' => 'Заводской номер',
    'floors' => 'Этажность', 'stops' => 'Количество остановок', 'weight' => 'Грузоподъёмность, кг',
    'pittype' => 'Тип шахты', 'pitmaterial' => 'Материал шахты',
    'cabinDoor' => 'Двери кабины', 'shaftDoor' => 'Двери шахты',
    'doorcabin_type' => 'Двери кабины', 'typepitdoor' => 'Двери шахты', 'speed' => 'Скорость, м/с',
    'frequencyDoor' => 'Частотный преобразователь привода дверей',
    'frequencyMain' => 'Частотный преобразователь главного привода',
    'designPeriodRaw' => 'Период проектирования', 'installationDays' => 'Длительность монтажа, дней',
    'equipmentRequestDate' => 'Дата подачи заявки на оборудование',
    'plannedStartDate' => 'Плановое начало работ', 'plannedFinishDate' => 'Плановое завершение работ',
];
$technicalDisplay = static function (string $name, array $field) use ($date): string {
    $codeLabels = [
        'pittype' => ['40' => 'Глухая'],
        'pitmaterial' => ['41' => 'Железобетон'],
    ];
    $value = $field['display'] ?? $field['raw'] ?? null;
    if (in_array($name, ['frequencyDoor', 'frequencyMain'], true)) {
        if (in_array($value, [true, 1, '1'], true)) return 'Да';
        if (in_array($value, [false, 0, '0'], true)) return 'Нет';
    }
    $value = trim((string) $value);
    if ($value === '') return 'Не указано';
    if (in_array($name, ['equipmentRequestDate', 'plannedStartDate', 'plannedFinishDate'], true)) return $date($value);
    if ($name === 'speed' && $value === '44') return '1,0';
    if (in_array($name, ['floors', 'stops', 'weight', 'speed', 'year', 'regnumber', 'unom', 'entrance', 'zavnumber', 'installationDays'], true)) return $value;
    if (preg_match('/^-?\d+(?:[.,]\d+)?$/D', $value) !== 1) return $value;
    return $codeLabels[$name][$value] ?? 'Не указано';
};
$passportFields = $objectDetailsStatus === 'available' ? $objectDetails['fields'] : [];
$readinessReason = $objectDetailsStatus !== 'available' || ($objectDetailsEvidenceValid ?? null) === false
    ? 'object_evidence_invalid'
    : InstallationReadiness::technicalReason($passportFields);
if ($readinessReason === null && !isset($contractNorm['days'])) $readinessReason = 'contract_norm_required';
$readinessMessage = $readinessReason === null ? null : InstallationReadiness::message($readinessReason);
$eventLabels = [
    'assignment_order_composition_selected' => 'Состав распоряжения выбран',
    'assignment_order_composition_applied' => 'Состав распоряжения применён',
    'assignment_order_selection_replaced' => 'Состав нового распоряжения обновлён',
    'assignment_order_template_generated' => 'Шаблон распоряжения сформирован',
    'order_external_number_restored' => 'Восстановлен номер распоряжения',
    'assignment_order_signed_original_uploaded' => 'Подписанный оригинал загружен',
    'assignment_order_original_accepted' => 'Подписанный оригинал загружен',
    'assignment_order_signed_original_corrected' => 'Скан оригинала заменён',
    'assignment_order_original_corrected' => 'Скан оригинала заменён',
    'installation_opened' => 'Монтажные работы открыты',
    'installation_opened_from_original' => 'Монтажные работы открыты',
    'inspection_scheduled' => 'Инспекция запланирована',
    'control_engineer_changed' => 'Инженер строительного контроля изменён',
    'object_details_changed' => 'Данные объекта изменены',
];
$canCorrect = $canCorrect ?? false;
$canReadOriginal = $canReadOriginal ?? false;
$canUpload = $canUpload ?? false;
$canUploadPending = $canUpload && $readinessMessage === null;
$reclamations = $reclamations ?? null;
$reclamationDeadline = $reclamationDeadline ?? null;
$canWriteReclamation = $canWriteReclamation ?? false;
$claims = $ticketRegister['tickets'] ?? [];
$pendingClaims = count(array_filter($claims, static fn(array $item): bool => $item['days'] === null));
$plural = static function(int $n, string $single='день', string $few='дня', string $many='дней'): string {
    $word = match (true) {
        $n%100>=11 && $n%100<=14 => $many,
        $n%10===1 => $single,
        in_array($n%10,[2,3,4],true) => $few,
        default => $many,
    };
    return $n.' '.$word;
};
$pendingComposition = $pendingComposition ?? null;
$orderId = $confirmedOriginal['orderId'] ?? null;
$size = static fn (int $bytes): string => $bytes < 1024
    ? $bytes . ' Б'
    : number_format($bytes / 1024, $bytes < 10240 ? 1 : 0, ',', ' ') . ' КиБ';
$icon = static function (string $name): string {
    $extension = strtolower((string) pathinfo((string) parse_url($name, PHP_URL_PATH), PATHINFO_EXTENSION));
    return match ($extension) {
        'pdf' => 'file-pdf-default',
        'doc' => 'file-doc',
        'docx' => 'file-docx',
        'xls' => 'file-xls',
        'xlsx' => 'file-xlsx',
        'jpg', 'jpeg', 'png', 'gif', 'webp' => 'file-img',
        default => 'file-generic',
    };
};
$employment = static function (array $installer): array {
    return match ($installer['employmentStatus'] ?? null) {
        'employed' => ['Работает', 'shlz-status--bright-green'],
        'dismissed' => ['Уволен', 'shlz-status--neutral'],
    };
};
$documentRow = static function (array $document) use ($icon): string {
    $name = (string) $document['name'];
    $href = (string) $document['href'];
    $external = (bool) ($document['external'] ?? false);
    ob_start();
    ?>
    <article class="shlz-document-row">
        <div class="shlz-document-row__visual"><img src="/pilot/assets/shlz-file-types/<?= $icon($name ?: $href) ?>.svg" alt=""></div>
        <div class="shlz-document-row__content">
            <a class="shlz-document-row__title" href="<?= Html::encode($href) ?>"<?= $external ? ' rel="noopener noreferrer"' : '' ?>><?= Html::encode($name) ?></a>
            <span class="shlz-document-row__meta"><?= Html::encode((string) $document['meta']) ?></span>
        </div>
        <div class="shlz-document-row__actions">
            <a class="shlz-document-row__action" href="<?= Html::encode($href) ?>"<?= $external ? ' rel="noopener noreferrer"' : '' ?> aria-label="Скачать <?= Html::encode($name) ?>"><img src="/pilot/assets/shlz-icons/download.svg" alt=""></a>
        </div>
    </article>
    <?php
    return (string) ob_get_clean();
};
$folderCount = static function (int $count): string {
    $lastTwo = $count % 100;
    $last = $count % 10;
    $noun = $lastTwo >= 11 && $lastTwo <= 14
        ? 'папок'
        : ($last === 1 ? 'папка' : ($last >= 2 && $last <= 4 ? 'папки' : 'папок'));
    return $count . ' ' . $noun . ' в Битрикс24';
};
$registrationIdentity = trim((string) $registrationNumber) !== ''
    ? 'Регистрационный номер ' . $registrationNumber
    : 'Регистрационный номер не указан';
$liftTypeDisplay = $objectDetailsStatus === 'available' && isset($objectDetails['fields']['lift_type'])
    ? $technicalDisplay('lift_type', $objectDetails['fields']['lift_type'])
    : 'Не указано';
ViewSupport::begin($this, $registrationIdentity, $identity, null, '', $csrf);
?>
<nav class="fm2-breadcrumb" aria-label="Хлебные крошки">
    <a class="fm2-breadcrumb-link" href="/pilot/objects">Объекты монтажа</a>
    <span aria-hidden="true">/</span>
    <span aria-current="page"><?= Html::encode($registrationIdentity) ?></span>
</nav>
<article class="fm2-object-data" data-work-surface>
    <header class="fm2-card-header">
        <div class="fm2-object-title">
            <div class="fm2-object-title__line">
                <h1><?= Html::encode($address) ?> · подъезд <?= Html::encode($entrance) ?></h1>
                <span class="shlz-status <?= $statusClasses[$status] ?? 'shlz-status--neutral' ?>"><?= Html::encode($status) ?></span>
            </div>
            <p><?= trim((string) ($factoryNumber ?? '')) !== '' ? 'Заводской номер лифта ' . Html::encode($factoryNumber) : 'Заводской номер лифта не указан' ?></p>
            <p>Договор: <?= Html::encode($contractNumber ?? 'не указан') ?></p>
        </div>
        <div class="fm2-registration">
            <span>Регистрационный номер</span>
            <strong><?= trim((string) $registrationNumber) !== '' ? Html::encode($registrationNumber) : 'Не указан' ?></strong>
        </div>
        <?php if (($detailEditor['allowed'] ?? false) === true): ?><button class="shlz-button shlz-button--icon fm2-object-edit" type="button" data-object-details-edit aria-label="Редактировать данные объекта" title="Редактировать данные объекта"><svg data-shlz-icon="plus-alt-2" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg></button><?php endif ?>
    </header>
    <?php if (($detailEditor['allowed'] ?? false) === true): $persistedEditorValues=[
        'address'=>$address,'entrance'=>$entrance,'regnumber'=>$registrationNumber,'zavnumber'=>$factoryNumber,'contractNumber'=>$contractNumber??'',
        'floors'=>$objectDetails['fields']['floors']['raw']??'','stops'=>$objectDetails['fields']['stops']['raw']??'','weight'=>$objectDetails['fields']['weight']['raw']??'','speed'=>$objectDetails['fields']['speed']['raw']??'',
        'pittype'=>$objectDetails['fields']['pittype']['raw']??'','pitmaterial'=>$objectDetails['fields']['pitmaterial']['raw']??'','lift_type'=>$objectDetails['fields']['lift_type']['raw']??'','paired'=>$objectDetails['fields']['paired']['raw']??'',
    ];$persistedWireValues=array_map(static fn($value):string=>(string)($value??''),$persistedEditorValues);$editorValues=array_replace($persistedEditorValues,$detailEditor['values']??[]);$editorErrors=$detailEditor['errors']??[]; ?>
    <dialog class="shlz-modal fm2-object-details-modal" data-object-details-dialog <?= ($detailEditor['open']??false)?'data-object-details-invalid':'' ?> aria-labelledby="object-details-title"><form class="shlz-modal__surface" method="post" action="/pilot/objects/<?= (int)$id ?>/details" data-object-details-baseline="<?= Html::encode(json_encode($persistedWireValues,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)) ?>"><header class="shlz-modal__header"><h2 class="shlz-modal__title" id="object-details-title">Редактировать данные объекта</h2><button class="shlz-modal__close" type="button" data-object-details-close aria-label="Закрыть"><img src="/pilot/assets/shlz-icons/close.svg" width="20" height="20" alt=""></button></header><div class="shlz-modal__body">
        <?= Html::hiddenInput('_csrf',$csrf) ?><?= Html::hiddenInput('requestId',ViewSupport::uuid()) ?><?= Html::hiddenInput('expectedRevision',(int)$detailEditor['revision']) ?><?php foreach($reconciliationReturn??[]as$key=>$value)echo Html::hiddenInput($key,$value); ?>
        <?php if(isset($editorErrors['_form'])): ?><p class="fm2-problem" role="alert"><?= Html::encode($editorErrors['_form']) ?></p><?php endif ?>
        <fieldset>
            <legend>Идентификация и размещение</legend>
            <?php foreach (['address'=>'Адрес', 'entrance'=>'Подъезд', 'regnumber'=>'Регистрационный номер', 'zavnumber'=>'Заводской номер', 'contractNumber'=>'Договор'] as $name=>$label): $error=$editorErrors[$name]??null; ?>
                <label class="shlz-field">
                    <span class="shlz-field__label"><?= $label ?></span>
                    <span class="shlz-field__control">
                        <input class="shlz-input" name="<?= $name ?>" value="<?= Html::encode((string)($editorValues[$name]??'')) ?>"
                            <?= in_array($name,['address','entrance','contractNumber'],true)?'required':'' ?>
                            <?= $name==='zavnumber'?'maxlength="120"':'' ?>
                            <?= $name==='contractNumber'?'maxlength="255" placeholder="Номер договора ПЗЛД"':'' ?>
                            <?= $error!==null?'aria-invalid="true" aria-describedby="details-error-'.$name.'"':'' ?>>
                    </span>
                    <?php if ($error!==null): ?><span id="details-error-<?= $name ?>" role="alert"><?= Html::encode($error) ?></span><?php endif ?>
                </label>
            <?php endforeach ?>
        </fieldset>
        <fieldset><legend>Классификация оборудования</legend><?php foreach(['floors'=>'Этажность','stops'=>'Количество остановок','weight'=>'Грузоподъёмность','speed'=>'Скорость']as$name=>$label): $error=$editorErrors[$name]??null; ?><label class="shlz-field"><span class="shlz-field__label"><?= $label ?></span><span class="shlz-field__control"><input class="shlz-input" inputmode="decimal" name="<?= $name ?>" value="<?= Html::encode((string)($editorValues[$name]??'')) ?>" <?= $error!==null?'aria-invalid="true" aria-describedby="details-error-'.$name.'"':'' ?>></span><?php if($error!==null): ?><span id="details-error-<?= $name ?>" role="alert"><?= Html::encode($error) ?></span><?php endif ?></label><?php endforeach ?><?php foreach(['pittype'=>'Тип шахты','pitmaterial'=>'Материал шахты','lift_type'=>'Тип лифта']as$name=>$label): $error=$editorErrors[$name]??null;$selected=(string)($editorValues[$name]??'');$persistedSelected=(string)($persistedEditorValues[$name]??'');$options=[''=>'Не изменять']+ObjectDetailsReferenceCatalogue::options($name);foreach([$selected,$persistedSelected]as$available)if($available!==''&&!array_key_exists($available,$options))$options=[$available=>'Недопустимое значение: '.$available]+$options;$attributes=[];if($error!==null){$attributes['aria-invalid']='true';$attributes['aria-describedby']='details-error-'.$name;} ?><div class="fm2-details-field"><?= ViewSupport::choice($name,$selected,$options,$label,$attributes) ?><?php if($error!==null): ?><span id="details-error-<?= $name ?>" role="alert"><?= Html::encode($error) ?></span><?php endif ?></div><?php endforeach ?><div class="fm2-details-field"><?= ViewSupport::choice('paired',(string)($editorValues['paired']??''),[''=>'Не изменять','1'=>'Да','0'=>'Нет'],'Спаренность лифта') ?></div></fieldset>
    </div><footer class="shlz-modal__footer"><button class="shlz-button shlz-button--secondary" type="button" data-object-details-cancel>Отмена</button><button class="shlz-button shlz-button--primary" type="submit">Сохранить</button></footer></form></dialog>
    <?php endif ?>
    <div class="fm2-object-layout">
    <aside class="fm2-static-passport" aria-labelledby="object-context-heading">
        <div class="fm2-passport-heading"><h2 id="object-context-heading">Паспорт объекта</h2><span>Технические характеристики</span></div>
        <section class="fm2-passport-technical" aria-labelledby="object-technical-heading">
            <h3 class="fm2-visually-hidden" id="object-technical-heading">Технические характеристики</h3>
            <dl>
                <?php foreach ($detailLabels as $name => $label): if (!array_key_exists($name, $passportFields) && $name !== 'stops') continue; $value = $technicalDisplay($name, $passportFields[$name] ?? []); ?><div class="fm2-fact"><dt><?= Html::encode($label) ?></dt><dd><?= Html::encode($value) ?></dd></div><?php endforeach ?>
                <div class="fm2-fact"><dt>Тип лифта</dt><dd><?= Html::encode($liftTypeDisplay) ?></dd></div>
            </dl>
            <?php if ($objectDetailsStatus === 'available'): ?>
                <?php if ($objectDetails['fields'] === []): ?><div class="fm2-quiet-empty"><strong>Характеристики не указаны</strong><span>Дополнительные сведения об оборудовании отсутствуют.</span></div><?php endif ?>
            <?php else: ?>
                <div class="fm2-problem" role="status"><strong>Карточка технических данных <?= $objectDetailsStatus === 'corrupt' ? 'повреждена' : 'недоступна' ?></strong><span>Работа с объектом остаётся доступна.</span></div>
            <?php endif ?>
        </section>
        <?php $commentValue=(string)($comment??'');$commentFormValue=(string)($commentEditor['value']??$commentValue);$commentError=$commentEditor['error']??null;$canEditComment=($commentEditor['allowed']??false)===true; ?>
        <?php if($commentValue!==''||$canEditComment): ?>
        <details class="fm2-object-comment" id="object-comment"<?= $commentError!==null?' open':'' ?>>
            <summary><span class="fm2-object-comment__summary-title"><?= $commentValue!==''?'Комментарий':'Добавить комментарий' ?><?php if($commentValue!==''): ?><small><?= $canEditComment?'Изменить':'Подробнее' ?></small><?php endif ?></span><?php if($commentValue!==''): ?><span class="fm2-object-comment__excerpt"><?= Html::encode(mb_substr($commentValue,0,160).(mb_strlen($commentValue)>160?'…':'')) ?></span><?php endif ?></summary>
            <div class="fm2-object-comment__body">
            <?php if($commentValue!==''): ?><div class="fm2-object-comment__current" data-object-comment-current><?= nl2br(Html::encode($commentValue),false) ?></div><?php endif ?>
            <?php if(($commentUpdatedAt??null)!==null): ?><small class="fm2-object-comment__meta">Обновил: <?= Html::encode((string)($commentUpdatedBy??'Пользователь недоступен')) ?> · <time datetime="<?= Html::encode($commentUpdatedAt) ?>"><?= $date($commentUpdatedAt,true) ?></time> МСК</small><?php endif ?>
            <?php if(($commentEditor['allowed']??false)===true): ?><form method="post" action="/pilot/objects/<?= (int)$id ?>/details" data-object-comment-form>
                <?= Html::hiddenInput('_csrf',$csrf) ?><?= Html::hiddenInput('requestId',ViewSupport::uuid()) ?><?= Html::hiddenInput('expectedRevision',(int)$detailEditor['revision']) ?>
                <?php if($commentError!==null): ?><p class="fm2-problem" id="object-comment-error" role="alert"><?= Html::encode($commentError) ?></p><?php endif ?>
                <label class="shlz-field shlz-field--textarea"><span class="shlz-field__label">Комментарий</span><span class="shlz-field__control"><textarea class="shlz-textarea fm2-object-comment__textarea" name="comment" rows="5" maxlength="2000" placeholder="Укажите причину задержки или рабочую заметку"<?= $commentError!==null?' aria-invalid="true" aria-describedby="object-comment-error"':'' ?>><?= Html::encode($commentFormValue) ?></textarea></span><span class="shlz-field__secondary">До 2000 символов. Пустое значение удалит текущий комментарий.</span></label>
                <button class="shlz-button shlz-button--primary" type="submit">Сохранить комментарий</button>
            </form><?php endif ?>
            </div>
        </details>
        <?php endif ?>
    </aside>
    <main class="fm2-object-workspace" aria-label="Монтажное дело">
        <?php if (!$opened && $readinessMessage !== null): ?>
            <section class="fm2-next-action" aria-labelledby="next-action-heading">
                <div>
                    <h2 id="next-action-heading">Нельзя выпустить распоряжение и начать работы</h2>
                    <p><?= Html::encode($readinessMessage) ?></p>
                </div>
            </section>
        <?php elseif ($status === 'Требуется изменение'): ?>
            <section class="fm2-next-action" aria-labelledby="next-action-heading">
                <div><h2 id="next-action-heading">Требуется изменение</h2><p>Подготовьте новый состав распоряжения для дальнейшей работы.</p></div>
            </section>
        <?php elseif ($status === 'Работы завершены'): ?>
            <section class="fm2-next-action" aria-labelledby="next-action-heading">
                <div><h2 id="next-action-heading">Работы завершены</h2><p>Акт ПТО и декларация зафиксированы.</p></div>
            </section>
        <?php elseif ($status === 'Документарное закрытие' && $completion['pto_act'] === null): ?>
            <section class="fm2-next-action" aria-labelledby="next-action-heading">
                <div><h2 id="next-action-heading">Требуется акт ПТО</h2><p>Зафиксируйте акт ПТО для продолжения документарного закрытия.</p></div>
                <?php if ($canRecordPto): ?><a class="shlz-button shlz-button--primary" href="#completion">Перейти к акту ПТО</a><?php endif ?>
            </section>
        <?php elseif ($status === 'Документарное закрытие' && $completion['declaration'] === null): ?>
            <section class="fm2-next-action" aria-labelledby="next-action-heading">
                <div><h2 id="next-action-heading">Требуется декларация</h2><p>Зафиксируйте декларацию для завершения работ.</p></div>
                <?php if ($canRecordDeclaration): ?><a class="shlz-button shlz-button--primary" href="#completion">Перейти к декларации</a><?php endif ?>
            </section>
        <?php elseif ($status === 'Монтажные работы'): ?>
            <section class="fm2-next-action" aria-labelledby="next-action-heading">
                <div><h2 id="next-action-heading">Монтажные работы</h2><p>Фиксируйте выполненные работы, исполнителей и фотографии в чек-листе.</p></div>
                <?php if ($canReadChecklist): ?><a class="shlz-button shlz-button--primary" href="/pilot/objects/<?= (int) $id ?>/checklist">Перейти к чек-листу</a><?php endif ?>
            </section>
        <?php elseif (!$opened && !empty($confirmedOriginal)): ?>
            <section class="fm2-next-action" aria-labelledby="next-action-heading">
                <div><h2 id="next-action-heading">Завершить открытие работ</h2><p>Оригинал сохранён, но открытие не завершено. Повторите загрузку с тем же файлом и датами.</p></div>
                <?php if ($canUpload): ?><a class="shlz-button shlz-button--primary" href="/pilot/objects/<?= (int) $id ?>/assignment-orders/<?= (int) $confirmedOriginal['orderId'] ?>/originals/submit">Вернуться к оригиналу</a><?php endif ?>
            </section>
        <?php elseif ($pendingComposition !== null): ?>
            <section class="fm2-next-action" aria-labelledby="next-action-heading">
                <div><h2 id="next-action-heading">Подготовить распоряжение ФН<?= (int)$pendingComposition['orderId'] ?></h2><p>Проверьте состав и сформируйте PDF. Подписанный оригинал загрузите после согласования.</p></div>
                <?php if ($canSelect): ?><a class="shlz-button shlz-button--primary" href="/pilot/objects/<?= (int)$id ?>/assignment-order/selection">Продолжить подготовку</a><?php elseif ($canUpload): ?><a class="shlz-button shlz-button--primary" href="/pilot/objects/<?= (int)$id ?>/assignment-orders/<?= (int)$pendingComposition['orderId'] ?>/originals/submit">Загрузить оригинал</a><?php endif ?>
            </section>
        <?php else: ?>
            <section class="fm2-next-action" aria-labelledby="next-action-heading">
                <div><h2 id="next-action-heading">Требуется распоряжение</h2><p>Выберите монтажников. Текущее закрепление инженера будет добавлено в распоряжение автоматически.</p></div>
                <?php if ($canSelect): ?><a class="shlz-button shlz-button--primary" href="/pilot/objects/<?= (int)$id ?>/assignment-order/prepare">Подготовить распоряжение</a><?php endif ?>
            </section>
        <?php endif ?>
        <div class="shlz-tabs fm2-object-tabs" data-shlz-tabs>
            <div class="shlz-tabs__list" role="tablist" aria-label="Разделы карточки объекта">
                <button class="shlz-tabs__tab" id="object-tab-readiness" type="button" role="tab" aria-selected="<?= $initialTab === 'readiness' ? 'true' : 'false' ?>" aria-controls="object-panel-readiness"<?= $initialTab === 'readiness' ? '' : ' tabindex="-1"' ?>>Сроки и готовность</button>
                <?php if ($reclamations !== null): ?>
                <button class="shlz-tabs__tab" id="object-tab-claims" type="button" role="tab" aria-selected="<?= $initialTab==='claims'?'true':'false' ?>" aria-controls="object-panel-claims"<?= $initialTab==='claims'?'':' tabindex="-1"' ?>>Рекламации (<?= count($claims) ?>)</button>
                <?php endif ?>
                <button class="shlz-tabs__tab" id="object-tab-team" type="button" role="tab" aria-selected="<?= $initialTab === 'team' ? 'true' : 'false' ?>" aria-controls="object-panel-team"<?= $initialTab === 'team' ? '' : ' tabindex="-1"' ?>>Команда</button>
                <button class="shlz-tabs__tab" id="object-tab-documents" type="button" role="tab" aria-selected="false" aria-controls="object-panel-documents" tabindex="-1">Документы</button>
                <button class="shlz-tabs__tab" id="object-tab-rskr" type="button" role="tab" aria-selected="false" aria-controls="object-panel-rskr" tabindex="-1">РСКР</button>
                <button class="shlz-tabs__tab" id="object-tab-history" type="button" role="tab" aria-selected="false" aria-controls="object-panel-history" tabindex="-1">История</button>
            </div>
            <section class="shlz-tabs__panel fm2-object-tab-panel" id="object-panel-readiness" role="tabpanel" aria-labelledby="object-tab-readiness"<?= $initialTab === 'readiness' ? '' : ' hidden' ?>>
                <div class="fm2-tab-section fm2-readiness-timing">
                    <h2>Сроки монтажа</h2>
                    <div class="fm2-readiness-dates">
                        <section aria-labelledby="readiness-plan-title"><h3 id="readiness-plan-title">План</h3><dl>
                            <?php if(is_array($contractNorm??null)): ?><div data-contractual-period><dt>Договорный норматив монтажа</dt><dd><?= (int)$contractNorm['days'] ?> календарных дней</dd></div><?php else: ?><div data-contractual-period-missing><dt>Договорный норматив монтажа</dt><dd>Не указан</dd></div><?php endif ?>
                            <div><dt>Начало</dt><dd><?= $plannedStartDate ? '<time datetime="' . Html::encode($plannedStartDate) . '">' . $date($plannedStartDate) . '</time>' : 'Не указано' ?></dd></div>
                            <div><dt>Завершение</dt><dd><?= $plannedFinishDate ? '<time datetime="' . Html::encode($plannedFinishDate) . '">' . $date($plannedFinishDate) . '</time>' : 'Не указано' ?></dd></div>
                        </dl>
                        <?php if (!is_array($contractNorm ?? null)): ?><p data-contractual-period-help>Не указан в адресном перечне АП. Укажите договорный норматив вручную или загрузите его из АП, чтобы сформировать новый PDF, открыть работы и рассчитать премию.</p><?php endif ?>
                        <?php if (($detailEditor['allowed'] ?? false) === true): $normValues=$normForm??[]; ?>
                        <details class="fm2-contract-norm-editor" id="contract-norm" <?= $normForm!==null?'open':'' ?>>
                            <summary class="shlz-button shlz-button--secondary"><?= is_array($contractNorm??null)?'Изменить норматив':'Указать норматив вручную' ?></summary>
                            <form method="post" action="/pilot/objects/<?= (int)$id ?>/contract-norm">
                                <?= Html::hiddenInput('_csrf',$csrf) ?>
                                <?= Html::hiddenInput('requestId',$normValues['requestId']??ViewSupport::uuid()) ?>
                                <?= Html::hiddenInput('expectedRevision',$normValues['expectedRevision']??($contractNorm['revision']??0)) ?>
                                <?php if(isset($normValues['error'])): ?><p role="alert"><?= Html::encode($normValues['error']) ?></p><?php endif ?>
                                <label class="shlz-field"><span class="shlz-field__label">Норматив, календарных дней</span><input class="shlz-input" type="number" name="days" min="1" max="36600" step="1" required value="<?= Html::encode((string)($normValues['days']??$contractNorm['days']??'')) ?>"></label>
                                <label class="shlz-field"><span class="shlz-field__label">Номер договора</span><input class="shlz-input" name="contractNumber" maxlength="255" required value="<?= Html::encode($normValues['contractNumber']??$contractNumber??'') ?>"></label>
                                <label class="shlz-field"><span class="shlz-field__label">Основание или причина изменения</span><input class="shlz-input" name="reason" maxlength="200" required value="<?= Html::encode($normValues['reason']??'') ?>"></label>
                                <p>День начала входит в срок. Изменение применяется к новым документам и расчётам.</p>
                                <button class="shlz-button shlz-button--primary" type="submit">Сохранить норматив</button>
                            </form>
                        </details>
                        <?php endif ?>
                        <?php if(is_array($contractNorm??null)&&str_starts_with($contractNorm['sourceRow'],'Ручной ввод: ')): ?><p><?= Html::encode($contractNorm['sourceRow']) ?></p><?php endif ?>
                        </section>
                        <section aria-labelledby="readiness-fact-title"><h3 id="readiness-fact-title">Факт</h3><dl>
                            <?php if ($opened): ?><div><dt>Начало работ</dt><dd><time datetime="<?= Html::encode($actualStartDate) ?>"><?= $date($actualStartDate) ?></time></dd></div><?php endif ?>
                            <div><dt>Дата ПТО</dt><dd><?= $completion['pto_act'] !== null ? '<time datetime="' . Html::encode($completion['pto_act']['date']) . '">' . $date($completion['pto_act']['date']) . '</time>' : 'Не указана' ?></dd></div>
                        </dl><?php if (!$opened): ?><p>Работы ещё не открыты.</p><?php endif ?></section>
                    </div>
                    <?php if ($reclamations !== null): ?>
                    <div class="fm2-otiz-deadline">
                        <strong>Срок для ОТиЗ</strong>
                        <strong><?= $reclamationDeadline ? $date($reclamationDeadline['effectiveDeadline']) : 'Пока не определён' ?></strong>
                        <small>
                            <?php if ($normativeDeadline !== null): ?><span>По нормативу <?= $date($normativeDeadline) ?></span><?php endif ?>
                            <?php if (($reclamationDeadline['baseBasis']??null)==='certificate'): ?>
                                <?php if ($normativeDeadline!==null):
                                    $shift=\FMonitor2\Otiz\ReclamationDeadline::certificateShift($normativeDeadline,$reclamationDeadline['baseDeadline']); ?>
                                    <span>По справке <?= $shift===0?'без изменения':(($shift>0?'+':'−').$plural(abs($shift))) ?></span>
                                <?php else: ?><span>По справке <?= $date($reclamationDeadline['baseDeadline']) ?></span><?php endif ?>
                            <?php endif ?>
                            <?php if ($reclamations['totalDays']>0): ?><span>По рекламациям +<?= $plural($reclamations['totalDays']) ?></span><?php endif ?>
                        </small>
                    </div>
                    <?php endif ?>
                    <?php if ($canReadDeadlineCertificate): ?><section class="fm2-deadline-transfer" aria-labelledby="deadline-transfer-title"><div><h3 id="deadline-transfer-title">Перенос срока</h3><small>Для расчёта ОТиЗ</small></div><div class="fm2-deadline-transfer__value"><?php if ($deadlineCertificate !== null): ?><time datetime="<?= Html::encode($deadlineCertificate['newDeadline']) ?>"><?= $date($deadlineCertificate['newDeadline']) ?></time><a class="shlz-link" href="/pilot/objects/<?= (int) $id ?>/deadline-certificates/<?= (int) $deadlineCertificate['id'] ?>/pdf">Справка, редакция <?= (int) $deadlineCertificate['revisionNumber'] ?></a><?php else: ?><span>Перенос не оформлен</span><?php endif ?></div><a class="shlz-button shlz-button--secondary" href="/pilot/objects/<?= (int) $id ?>/deadline-certificates">Справки о переносе срока</a></section><?php endif ?>
                    <?php if ($reclamations!==null): ?>
                    <div class="fm2-claim-summary">
                        <a class="shlz-link" data-claims-open href="/pilot/objects/<?= (int)$id ?>?tab=claims#equipment-reclamations"><?= $plural(count($claims),'рекламация','рекламации','рекламаций') ?></a>
                        <?php if ($pendingClaims): ?><span>Не оценено: <?= $pendingClaims ?></span><?php endif ?>
                        <?php if (!empty($ticketRegister['sync']['failure'])): ?><span>Не удалось обновить osTicket</span><?php endif ?>
                        <span>Задержка: <strong><?= $plural($reclamations['totalDays']) ?></strong></span>
                    </div>
                    <?php endif ?>
                </div>
                <div class="fm2-tab-section fm2-readiness-summary">
                    <h2>Готовность</h2>
                    <div class="fm2-readiness-groups">
                        <section><h3>Процесс</h3><dl><div><dt>Монтажное дело</dt><dd><?= Html::encode($status) ?></dd></div><div><dt>Оригинал распоряжения</dt><dd><?= !empty($confirmedOriginal) ? 'Загружен' : 'Не загружен' ?></dd></div></dl><?php if ($opened): ?><p class="fm2-readiness-opening"><span>Открыл: <strong data-opening-actor><?= Html::encode($openedByName ?? 'Пользователь недоступен') ?></strong></span><span><time data-opening-time datetime="<?= Html::encode($openedAt) ?>"><?= $date($openedAt, true) ?> МСК</time></span></p><?php endif ?></section>
                        <section><h3>Оборудование</h3><dl><div><dt>Готовность</dt><dd><?= $equipmentFacts['readinessDate'] ? $date($equipmentFacts['readinessDate']) : 'Не указана' ?></dd></div><div><dt>Первое грузоместо</dt><dd><?= $equipmentFacts['firstShipmentDate'] ? $date($equipmentFacts['firstShipmentDate']) : 'Не указано' ?></dd></div><div><dt>Полная отгрузка</dt><dd><?= $equipmentFacts['fullShipmentDate'] ? $date($equipmentFacts['fullShipmentDate']) : 'Не указана' ?></dd></div></dl><?php if (in_array($equipmentFacts['status'],['failed_before_success','failed_after_success','unavailable'],true)): ?><p role="status">Сведения временно недоступны.</p><?php endif ?></section>
                    </div>
                </div>
                <?php if ($opened) require __DIR__ . '/completion.php'; ?>
            </section>
            <?php if ($reclamations!==null) require __DIR__.'/_object-reclamations.php'; ?>
            <section class="shlz-tabs__panel fm2-object-tab-panel" id="object-panel-team" role="tabpanel" aria-labelledby="object-tab-team"<?= $initialTab === 'team' ? '' : ' hidden' ?>>
                <div class="fm2-tab-section">
                    <h2>Монтажники</h2>
                    <?php if ($order === null && $pendingComposition === null): ?><div class="fm2-quiet-empty"><strong>Состав ещё не выбран</strong><span>Монтажники появятся здесь после подготовки распоряжения.</span></div>
                    <?php elseif ($order === null): ?><div class="fm2-installer-roster"><strong>Состав распоряжения ФН<?= (int)$pendingComposition['orderId'] ?></strong><?php foreach ($pendingComposition['installers'] as $installer): [$employmentLabel, $employmentClass] = $employment($installer); ?><div class="fm2-object-installer"><div><span class="fm2-team-role">Монтажник · ФН<?= (int)$pendingComposition['orderId'] ?></span><strong><?= Html::encode($installer['fullName']) ?></strong></div><span>Табельный № <?= Html::encode((string) $installer['tabId']) ?></span><span class="shlz-status <?= $employmentClass ?>"><?= $employmentLabel ?></span></div><?php endforeach ?></div>
                    <?php else: ?><div class="fm2-installer-roster"><?php foreach ($order['installers'] as $installer): [$employmentLabel, $employmentClass] = $employment($installer); ?><div class="fm2-object-installer"><div><span class="fm2-team-role">Монтажник</span><strong><?= Html::encode($installer['fullName']) ?></strong></div><span>Табельный № <?= Html::encode((string) ($installer['tabId'] ?? 'Не указан')) ?></span><span class="shlz-status <?= $employmentClass ?>"><?= $employmentLabel ?></span></div><?php endforeach ?></div>
                        <?php if ($canSelect): ?><div class="fm2-workspace-actions shlz-cluster"><a class="shlz-button shlz-button--secondary" href="/pilot/objects/<?= (int) $id ?>/assignment-order/selection">Изменить состав бригады</a></div><?php endif ?>
                    <?php endif ?>
                    <?php if ($order !== null && $pendingComposition !== null): ?><div class="fm2-installer-roster"><strong>Действующая бригада</strong><strong>Новый состав · ФН<?= (int)$pendingComposition['orderId'] ?></strong><?php foreach ($pendingComposition['installers'] as $installer): [$employmentLabel, $employmentClass] = $employment($installer); ?><div class="fm2-object-installer"><div><span class="fm2-team-role">Монтажник · ФН<?= (int)$pendingComposition['orderId'] ?></span><strong><?= Html::encode($installer['fullName']) ?></strong></div><span>Табельный № <?= Html::encode((string) $installer['tabId']) ?></span><span class="shlz-status <?= $employmentClass ?>"><?= $employmentLabel ?></span></div><?php endforeach ?></div><?php endif ?>
                </div>
                <div class="fm2-tab-section">
                    <?php if (!empty($inspectionPlans)): ?>
                        <h2>Запланированные выезды</h2>
                        <?php foreach ($inspectionPlans as $visit): ?>
                            <div class="fm2-person-row">
                                <time datetime="<?= Html::encode($visit['inspectionDate']) ?>"><?= $date($visit['inspectionDate']) ?></time>
                                <strong><?= Html::encode($visit['engineerName']) ?></strong>
                            </div>
                        <?php endforeach ?>
                    <?php endif ?>
                    <h2>Ответственные</h2>
                    <?php if (($currentEngineerAssignment['status'] ?? 'missing') === 'found'): ?><div class="fm2-person-row"><span class="fm2-team-role">Инженер строительного контроля</span><strong><?= Html::encode($currentEngineerAssignment['engineer']['fullName']) ?></strong><span><?= Html::encode((string) ($currentEngineerAssignment['engineer']['phone'] ?? 'Телефон не указан')) ?></span></div>
                    <?php else: ?><div class="fm2-quiet-empty"><strong>Инженер не назначен</strong><span>Выберите инженера в общем распоряжении и загрузите подписанный оригинал.</span></div><?php endif ?>
                    <?php if ($canAssignEngineer): ?>
                        <a class="shlz-button shlz-button--secondary" href="/pilot/objects/<?= (int) $id ?>/assignment-order/selection">Назначить или заменить распоряжением</a>
                    <?php endif ?>
                </div>
            </section>
            <section class="shlz-tabs__panel fm2-object-tab-panel" id="object-panel-documents" role="tabpanel" aria-labelledby="object-tab-documents" hidden>
                <div class="fm2-tab-section">
                    <h2>Распоряжения</h2>
                    <?php if ($opened && $readinessMessage !== null && ($canSelect || $canUpload)): ?>
                        <p class="fm2-problem">Нельзя выпустить новое распоряжение. <?= Html::encode($readinessMessage) ?></p>
                    <?php endif ?>
                    <?php if ($order === null && $pendingComposition !== null): ?>
                        <div class="fm2-quiet-empty">
                            <strong>Распоряжение ФН<?= (int) $pendingComposition['orderId'] ?></strong>
                            <?php if ($readinessMessage === null): ?><span>Выберите дату начала работ и сформируйте шаблон на экране состава.</span><?php endif ?>
                        </div>
                        <div class="fm2-document-actions shlz-cluster">
                            <?php if ($canSelect): ?><a class="shlz-button shlz-button--primary" href="/pilot/objects/<?= (int)$id ?>/assignment-order/selection">К составу и шаблону</a><?php endif ?>
                            <?php if ($canUploadPending): ?><a class="shlz-button shlz-button--secondary" href="/pilot/objects/<?= (int) $id ?>/assignment-orders/<?= (int) $pendingComposition['orderId'] ?>/originals/submit">Загрузить оригинал</a><?php endif ?>
                        </div>
                    <?php elseif ($order === null): ?><div class="fm2-quiet-empty"><strong>Документов пока нет</strong><span>Сначала выберите состав.</span></div><?php if ($canSelect): ?><div class="fm2-document-actions shlz-cluster"><a class="shlz-button shlz-button--primary" href="/pilot/objects/<?= (int) $id ?>/assignment-order/prepare">Выбрать состав</a></div><?php endif ?>
                    <?php else: ?><dl class="fm2-fact-grid"><div class="fm2-fact"><dt>Дата распоряжения</dt><dd><time datetime="<?= Html::encode($order['orderDate']) ?>"><?= $date($order['orderDate']) ?></time></dd></div>
                        <?php if ($canReadOriginal && ($order['externalDocumentNumber'] ?? '') !== ''): ?>
                            <div class="fm2-fact"><dt>Номер распоряжения в 1С ДО</dt><dd><?= Html::encode($order['externalDocumentNumber']) ?></dd></div>
                        <?php endif ?>
                        <?php if (($order['status'] ?? '') === 'applied'): ?>
                            <div class="fm2-fact"><dt>Форма организации труда</dt><dd><?= match ($order['organizationType'] ?? null) { 'individual' => 'Индивидуальная', 'brigade' => 'Бригадная', default => 'Не указана' } ?></dd></div>
                        <?php endif ?></dl>
                        <?php if ($canReadOriginal): ?><div class="shlz-document-list"><?php foreach ($order['artifacts'] as $artifact): ?><?= $documentRow(['name' => $artifact['filename'], 'href' => $artifact['href'], 'meta' => 'Редакция ' . (int) $artifact['revisionNumber'] . ' · ' . $size((int) $artifact['size'])]) ?><?php endforeach ?></div><?php endif ?>
                        <?php if ($orderId && ($canReadOriginal || $canCorrect || ($canSelect && $pendingComposition === null))): ?>
                            <div class="fm2-document-actions shlz-cluster">
                                <?php if ($canSelect && $pendingComposition === null): ?><a class="shlz-button shlz-button--primary" href="/pilot/objects/<?= (int) $id ?>/assignment-order/selection">Новое распоряжение</a><?php endif ?>
                                <?php if ($canReadOriginal): ?><a class="shlz-button shlz-button--secondary" href="/pilot/objects/<?= (int) $id ?>/assignment-orders/<?= (int) $orderId ?>/originals/history">История оригинала</a><?php endif ?>
                                <?php if ($canCorrect): ?><a class="shlz-button shlz-button--secondary" href="/pilot/objects/<?= (int) $id ?>/assignment-orders/<?= (int) $orderId ?>/originals/submit">Заменить скан</a><?php endif ?>
                            </div>
                        <?php endif ?>
                    <?php endif ?>
                    <?php if ($order !== null && $pendingComposition !== null): ?>
                        <div class="fm2-quiet-empty"><strong>Распоряжение ФН<?= (int)$pendingComposition['orderId'] ?> без оригинала</strong><span>Подписанный PDF ещё не загружен.</span></div>
                        <?php if ($canSelect || $canUploadPending): ?>
                            <div class="fm2-document-actions shlz-cluster">
                                <?php if ($canSelect): ?><a class="shlz-button shlz-button--primary" href="/pilot/objects/<?= (int) $id ?>/assignment-order/selection">Продолжить подготовку</a><?php endif ?>
                                <?php if ($canUploadPending): ?><a class="shlz-button shlz-button--secondary" href="/pilot/objects/<?= (int) $id ?>/assignment-orders/<?= (int) $pendingComposition['orderId'] ?>/originals/submit">Загрузить оригинал</a><?php endif ?>
                            </div>
                        <?php endif ?>
                    <?php endif ?>
                </div>
                <div class="fm2-tab-section fm2-technical-documents">
                    <div class="fm2-technical-documents__header">
                        <h2>Техническая документация</h2>
                        <?php if ($technicalDocuments['status'] === 'available'): ?><span><?= Html::encode($folderCount(count($technicalDocuments['links']))) ?></span><?php endif ?>
                    </div>
                    <?php if ($technicalDocuments['status'] === 'available'): ?>
                        <div class="fm2-technical-documents__list">
                            <?php foreach ($technicalDocuments['links'] as $link): ?>
                                <article class="fm2-technical-document">
                                    <div class="fm2-technical-document__visual" aria-hidden="true"><img src="/pilot/assets/shlz-file-types/file-generic.svg" alt=""></div>
                                    <div class="fm2-technical-document__content">
                                        <a href="<?= Html::encode($link['url']) ?>" rel="noopener noreferrer"><?= Html::encode($link['name']) ?></a>
                                        <span>Открывается в Битрикс24</span>
                                    </div>
                                    <a class="fm2-technical-document__action" href="<?= Html::encode($link['url']) ?>" rel="noopener noreferrer" aria-label="Открыть <?= Html::encode($link['name']) ?> в Битрикс24">Открыть <span aria-hidden="true">↗</span></a>
                                </article>
                            <?php endforeach ?>
                        </div>
                    <?php elseif ($technicalDocuments['status'] === 'order_number_missing'): ?>
                        <div class="fm2-technical-documents__state" role="status"><strong>Номер заказа не указан</strong><span>Документацию нельзя сопоставить с объектом.</span></div>
                    <?php elseif ($technicalDocuments['status'] === 'empty'): ?>
                        <div class="fm2-technical-documents__state" role="status"><strong>Техническая документация не найдена</strong><span>Проверьте номер заказа или повторите позже.</span></div>
                    <?php else: ?>
                        <div class="fm2-technical-documents__state" role="status"><strong>Техническая документация временно недоступна</strong><span>Данные объекта остаются доступны. Попробуйте открыть документы позже.</span></div>
                    <?php endif ?>
                </div>
            </section>
            <section class="shlz-tabs__panel fm2-object-tab-panel fm2-rskr-facts" id="object-panel-rskr" role="tabpanel" aria-labelledby="object-tab-rskr" hidden>
                <?php if (empty($rskrRow['design']) && empty($rskrRow['replacement']) && empty($rskrRow['reason']) && empty($rskrRow['unavailable'])): ?>
                    <div class="fm2-tab-section">Сведения из РСКР ещё не загружены.</div>
                <?php else: ?>
                    <?= $this->render('rskr-facts', ['row'=>$rskrRow,'compact'=>false]) ?>
                <?php endif ?>
            </section>
            <section class="shlz-tabs__panel fm2-object-tab-panel" id="object-panel-history" role="tabpanel" aria-labelledby="object-tab-history" hidden>
                <div class="fm2-tab-section">
                    <h2>История монтажного дела</h2>
                    <?php if ($events): ?><ol class="fm2-event-list"><?php foreach ($events as $event): ?><li class="fm2-event"><div><strong><?= Html::encode($eventLabels[$event['type']] ?? ($event['type'] === 'Состав применён' ? 'Состав распоряжения применён' : 'Событие монтажного дела')) ?></strong><small><time datetime="<?= Html::encode($event['occurredAt']) ?>"><?= $date($event['occurredAt'], true) ?></time> МСК · <?= Html::encode($event['actorName'] ?? 'Пользователь недоступен') ?></small><?php foreach($event['changes']??[]as$change): ?><span class="fm2-event-change"><?= Html::encode((string)$change['label']) ?>: <?= Html::encode((string)($change['old']['display']??'Не указано')) ?> → <?= Html::encode((string)($change['new']['display']??'Не указано')) ?></span><?php endforeach ?></div></li><?php endforeach ?></ol>
                    <?php else: ?><div class="fm2-quiet-empty"><strong>История пока пуста</strong><span>События монтажного дела появятся после первого действия.</span></div><?php endif ?>
                    <?php if(($historyNext??null)!==null): ?><a class="shlz-button shlz-button--secondary" href="/pilot/objects/<?= (int)$id ?>?history=<?= Html::encode($historyNext) ?>#history">Показать ещё</a><?php endif ?>
                </div>
            </section>
        </div>
    </main>
    </div>
</article>
<?php ViewSupport::end($this);
