<?php declare(strict_types=1);
use FMonitor2\YiiRuntime\ViewSupport;use FMonitor2\YiiRuntime\Assets\AssetVersion;use yii\helpers\Html;
$sections=[1=>['Демонтаж старого оборудования',[[28,'Зачистка шахты, переделка кабины',2],[29,'Демонтаж направляющих',2],[30,'Демонтаж кронштейнов',2],[31,'Демонтаж ДШ',2],[32,'Демонтаж МП (СУ; СПЧ; ВУ)',1],[33,'Демонтаж каркаса кабины',1],[34,'Демонтаж противовеса',2],[35,'Демонтаж приямка, НУ',1],[36,'Демонтаж лебёдки, ОС',2]]],2=>['Монтаж направляющих',[[37,'Монтаж основных кронштейнов',3],[38,'Монтаж кронштейнов противовеса',3],[39,'Монтаж основных направляющих',3],[40,'Монтаж направляющих противовеса',3],[41,'Выверка направляющих, зачистка стыков',2]]],3=>['Монтаж кабины и противовеса',[[1,'Монтаж каркаса кабины',2],[2,'Монтаж противовеса',2],[3,'Загрузка противовеса',1],[4,'Сборка купе кабины',2],[5,'Установка привода и ДК',1],[6,'Монтаж буферов',1]]],4=>['Монтаж ДШ',[[7,'Сборка порталов',2],[8,'Монтаж ДШ',5],[9,'Установка фартуков',1],[10,'Монтаж вызывных постов и этажных указателей',1]]],5=>['Монтаж в МП',[[11,'Монтаж лебёдки',3],[12,'Запасовка канатов',2],[13,'Монтаж ОС; НУ (запасовка)',2],[14,'Монтаж СУЛ с ПЧ; ВУ',1],[15,'Разварка контура МП; шахты; приямка',2]]],6=>['ПНР',[[16,'Электромонтаж по шахте',4],[17,'Электроразводка по МП',4],[18,'Наладка ДШ',3],[19,'Установка шунтов и датчиков',3],[20,'Пуск лифта в «нормальную» работу',3],[21,'Диспетчеризация',2]]],7=>['Стройотделка',[[22,'Установка ОДШЛ; порогов (покраска)',3],[23,'СОР МП; шахты; приямка',2],[24,'Примыкания ДШ (в шахте)',1],[25,'Покраска сварных соединений, контура, шахты',1],[26,'Освещение МП; шахты',1],[27,'Установка противопожарных дверей; люков',1]]]];
$enabled=(bool)$access['opened']&&((bool)$access['roleAccess']||(bool)$access['itemComplete']);$legacy=(bool)$access['opened']&&(bool)$access['roleAccess'];$assigned=(bool)$access['opened']&&(bool)$access['assigned'];
$technicalDocuments=$access['technicalDocuments']??['status'=>'unavailable','links'=>[]];$technicalDocument=$technicalDocuments['status']==='available'?($technicalDocuments['links'][0]??null):null;$orderNumber=$access['orderNumber']??null;
$offlineCache=base64_encode(json_encode(['userId'=>(int)$identity->getId(),'objectId'=>(int)$id,'address'=>(string)$access['address'],'entrance'=>(string)$access['entrance'],'registrationNumber'=>(string)$access['registrationNumber'],'completed'=>(int)$progressCap===100,'checklistUrl'=>'/pilot/construction-control/objects/'.(int)$id.'/checklist'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
ViewSupport::begin($this,'Чек-лист объекта № '.$id,$identity);?>
<div class="fm2-check-page" data-checklist data-field-ready="false" data-user-id="<?= (int)$identity->getId()?>" data-object-id="<?= $id?>" data-offline-cache="<?=Html::encode($offlineCache)?>" data-csrf="<?=Html::encode($csrf)?>" data-projection="<?=Html::encode(base64_encode(json_encode($projection,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)))?>" data-item-completion-enabled="<?=$enabled?'true':'false'?>" data-legacy-operations-enabled="<?=$legacy?'true':'false'?>" data-assigned-correction-enabled="<?=$assigned?'true':'false'?>" data-photo-revoke-enabled="<?=$assigned&&$access['photoRevoke']?'true':'false'?>" data-enabled="<?=$enabled?'true':'false'?>">
<header class="fm2-check-hero">
<div class="fm2-check-topline">
<a class="fm2-back-link" href="<?=$fromControl?'/pilot/construction-control':'/pilot/objects/'.$id?>">
<?=$fromControl?'Стройконтроль':'Карточка объекта'?>
</a>
<div class="fm2-sync-banner" data-sync-banner role="status">
<span class="fm2-sync-dot" aria-hidden="true"></span>
<span data-sync-copy>Загрузка…</span>
<progress data-sync-progress max="100" value="0" hidden></progress>
</div>
</div>
<div class="fm2-check-object">
<h1>
<?=Html::encode($access['address'])?>, подъезд <?=Html::encode($access['entrance'])?>
</h1>
<p>Рег. № <?=Html::encode($access['registrationNumber'])?>
</p>
</div>
<div class="fm2-progress-summary">
<?php if($orderNumber!==null&&$orderNumber!==''):?>
<?php if(is_array($technicalDocument)):?><a class="fm2-check-order-link" href="<?=Html::encode($technicalDocument['url'])?>" target="_blank" rel="noopener noreferrer" aria-label="Открыть техническую документацию заказа <?=Html::encode($orderNumber)?>" title="Открыть техническую документацию"><?=Html::encode($orderNumber)?></a><?php else:?><span class="fm2-check-order-number"><?=Html::encode($orderNumber)?></span><?php endif?>
<?php endif?>
<strong>
<span data-total-progress data-progress-cap="<?=$progressCap?>">0</span>%</strong>
<span>
<span data-total-items>0</span> из 41 монтажной работы</span>
</div>
</header>
<?php if($access['ready']??false):?><section class="shlz-surface fm2-check-gate fm2-check-opening" role="status"><div><strong>Открытие работ не завершено</strong><span>Вернитесь к оригиналу распоряжения и повторите загрузку с тем же файлом и датами.</span></div><?php if(is_array($opening)&&isset($opening['orderId'])):?><a class="shlz-button shlz-button--primary" href="/pilot/objects/<?=$id?>/assignment-orders/<?=(int)$opening['orderId']?>/originals/submit">К оригиналу</a><?php endif?></section>
<?php elseif(!$enabled):?>
<div class="shlz-surface fm2-check-gate" role="status">
<strong>Чек-лист недоступен</strong>
<span>Для действий требуются открытые работы и полномочия.</span>
</div>
<?php endif?>
<div class="fm2-check-layout">
<div class="fm2-check-content">
<?php foreach($sections as$sectionId=>[$title,$items]):$weight=array_sum(array_column($items,2));?>
<section class="fm2-check-section<?=$sectionId===1?' is-open':''?>" data-check-section="<?=$sectionId?>" data-section-weight="<?=$weight?>">
<button class="fm2-check-section-head fm2-section-toggle" type="button" aria-expanded="false">
<span class="fm2-section-title">
<strong>
<?=Html::encode($title)?>
</strong>
<small>
<span data-section-count>0 из <?=count($items)?>
</span> · <span data-section-progress>0 из <?=$weight?>%</span>
<span data-section-state>Не начат</span>
</small>
</span>
</button>
<div class="fm2-check-section-body">
<div class="fm2-check-items">
<button class="fm2-check-all" type="button" data-check-all<?=$legacy?'':' disabled'?>>
<span class="fm2-check-box">
</span>
<span>Отметить все работы раздела</span>
</button>
<?php foreach($items as[$item,$name,$share]):?>
<div class="fm2-check-item" data-check-item="<?=$item?>" data-weight="<?=$share?>">
<button class="fm2-check-toggle" type="button" role="checkbox" aria-checked="false"<?=$enabled?'':' disabled'?>>
<span class="fm2-check-box">
</span>
<span class="fm2-check-label">
<?=Html::encode($name)?>
<small data-item-sync>Не отмечено</small>
</span>
<span class="fm2-check-weight">+<?=$share?>%</span>
</button>
<button class="fm2-item-installers" type="button" data-installer-edit<?=$legacy?'':' disabled'?>>
<span data-installer-summary>Все монтажники объекта</span>
<small>Изменить исполнителей</small>
</button>
</div>
<?php endforeach?>
</div>
<div class="fm2-photo-zone">
<div class="fm2-photo-copy">
<strong>Фото раздела</strong>
<span>Минимум одно фото для завершения</span>
</div>
<div class="fm2-photo-actions">
<label class="shlz-button fm2-camera-action">Снять фото<input type="file" accept="image/*" capture="environment" data-photo-input<?=$legacy?'':' disabled'?>>
</label>
<label class="fm2-file-action">Выбрать с устройства<input type="file" accept="image/jpeg,image/png,image/webp" multiple data-photo-input<?=$legacy?'':' disabled'?>>
</label>
</div>
<div class="fm2-photo-strip" data-photo-strip>
<span class="fm2-photo-empty">Фотографий пока нет</span>
</div>
</div>
</div>
</section>
<?php endforeach?>
<section class="fm2-check-section fm2-check-section--completion" data-check-section="8">
<div class="fm2-check-closeout">
<div class="fm2-check-closeout__copy">
<strong>Документарное закрытие</strong>
<p>Последние 15% закрываются актом ПТО и декларацией.</p>
</div>
</div>
</section>
</div>
</div>
<section class="fm2-general-photos" data-general-photos>
<span class="fm2-general-photos__label">Фото объекта</span>
<div class="fm2-general-photos__actions">
<label class="shlz-button fm2-camera-action">Снять<input type="file" accept="image/*" capture="environment" data-photo-input aria-label="Снять фото объекта"<?=$legacy?'':' disabled'?>>
</label>
<label class="fm2-file-action">Выбрать<input type="file" accept="image/jpeg,image/png,image/webp" multiple data-photo-input aria-label="Выбрать фото объекта"<?=$legacy?'':' disabled'?>>
</label>
<button class="fm2-all-photos" type="button" data-open-gallery>Все фото <span data-photo-total>0</span></button>
</div>
<div class="fm2-photo-strip" data-photo-strip><span class="fm2-photo-empty">Фотографий пока нет</span></div>
</section>
<section class="fm2-gallery-page" data-gallery hidden>
<button type="button" data-close-gallery>К чек-листу</button>
<div data-gallery-content>
</div>
</section>
<dialog class="shlz-modal fm2-confirm-dialog" data-bulk-dialog aria-labelledby="bulk-title">
<div class="shlz-modal__surface"><header class="shlz-modal__header"><h2 class="shlz-modal__title" id="bulk-title">Отметить весь раздел?</h2></header><div class="shlz-modal__body"><p>Все работы в разделе <strong data-bulk-section-name></strong> будут отмечены.</p></div><footer class="shlz-modal__footer"><button class="shlz-button shlz-button--secondary" type="button" data-bulk-cancel>Отмена</button><button class="shlz-button shlz-button--primary" type="button" data-bulk-confirm>Отметить все</button></footer>
</div>
</dialog>
<dialog class="shlz-modal fm2-confirm-dialog" data-reason-dialog aria-labelledby="reason-title">
<form class="shlz-modal__surface" method="dialog"><header class="shlz-modal__header"><h2 class="shlz-modal__title" data-reason-title id="reason-title">Подтвердите действие</h2></header><div class="shlz-modal__body"><p data-reason-copy></p><label class="shlz-field shlz-field--textarea"><span class="shlz-field__label">Причина</span><span class="shlz-field__control"><textarea class="shlz-textarea" data-reason-input aria-describedby="reason-error" required maxlength="1000"></textarea></span></label><p class="fm2-installer-error" data-reason-error id="reason-error" role="alert" hidden>Укажите причину.</p></div><footer class="shlz-modal__footer"><button class="shlz-button shlz-button--secondary" type="button" data-reason-cancel>Отмена</button><button class="shlz-button shlz-button--primary" type="button" data-reason-confirm>Подтвердить</button></footer>
</form>
</dialog>
<dialog class="shlz-modal fm2-installer-dialog" data-installer-dialog aria-labelledby="crew-title" aria-describedby="crew-item">
<div class="shlz-modal__surface fm2-installer-dialog__surface">
<header class="shlz-modal__header">
<div><h2 class="shlz-modal__title" id="crew-title">Исполнители работы</h2>
<p id="crew-item" data-installer-item-name></p></div>
<button class="shlz-modal__close" type="button" data-installer-cancel aria-label="Закрыть"><img src="/pilot/assets/shlz-icons/close.svg" width="20" height="20" alt=""></button>
</header>
<div class="shlz-modal__body fm2-installer-dialog__body" data-installer-options>
</div>
<footer class="shlz-modal__footer"><p class="fm2-installer-error" role="alert" data-installer-error hidden>Выберите хотя бы одного монтажника.</p><button class="shlz-button shlz-button--secondary" type="button" data-installer-cancel>Отмена</button><button class="shlz-button shlz-button--primary" type="button" data-installer-save>Сохранить состав</button></footer>
</div>
</dialog>
<div class="shlz-alert fm2-feedback-toast" role="status" data-toast hidden>
</div>
</div>
<script src="/pilot/assets/<?=Html::encode(AssetVersion::file('field-offline-sync.js'))?>" defer></script>
<script src="/pilot/assets/<?=Html::encode(AssetVersion::file('field-offline-photo.js'))?>" defer></script>
<script src="/pilot/assets/<?=Html::encode(AssetVersion::file('field-offline.js'))?>" defer></script>
<script src="/pilot/assets/<?=Html::encode(AssetVersion::file('checklist.js'))?>" defer>
</script>
<?php ViewSupport::end($this);
