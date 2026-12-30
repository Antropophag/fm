<?php
declare(strict_types=1);
use FMonitor2\YiiRuntime\RolePermissionLabels;
use yii\helpers\Html;

$id = (int)($role['id'] ?? 0);
$archive = $mode === 'archive';
$title = match ($mode) {
    'create' => 'Новая роль', 'copy' => 'Копия роли «'.$role['name'].'»',
    'archive' => 'Перенести в архив «'.$role['name'].'»?', default => $role['name'],
};
$notice = Yii::$app->session->getFlash('definitionResult');
$cancel = $id ? '/pilot/admin/roles?role='.$id.'#role-'.$id : '/pilot/admin/roles';
?>
<a class="shlz-link" href="/pilot/admin/roles">Все роли</a>
<div class="fm2-page-header"><h1><?= Html::encode($title) ?></h1></div>
<section class="fm2-role-surface fm2-role-editor" aria-label="Настройки роли">
  <?php if ($notice): ?><p role="status"><?= Html::encode($notice) ?></p><?php endif ?>
  <?php if ($error): ?><p role="alert"><?= Html::encode($error) ?></p><?php endif ?>
  <?php if ($mode === 'edit'): ?>
    <nav class="fm2-role-actions" aria-label="Разделы роли">
      <strong aria-current="page">Полномочия</strong>
      <a class="shlz-link" href="/pilot/admin/roles?members=<?= $id ?>">Пользователи (<?= (int)$role['userCount'] ?>)</a>
      <?php if ($editable): ?>
        <a class="shlz-link" href="/pilot/admin/roles?copy=<?= $id ?>">Создать копию</a>
        <a class="shlz-link" href="/pilot/admin/roles?archive=<?= $id ?>">В архив</a>
      <?php endif ?>
      <?php if ($events): ?><a class="shlz-link" href="#history">История изменений</a><?php endif ?>
    </nav>
  <?php endif ?>
  <?php if (!$editable): ?>
    <p><?= $role['active'] ? 'Состав этой роли защищён от изменений.' : 'Роль в архиве и больше не даёт прав.' ?></p>
    <a class="shlz-link" href="<?= Html::encode($cancel) ?>">Посмотреть полномочия</a>
  <?php else: ?>
    <form method="post" action="/pilot/admin/roles?<?= $mode ?>=<?= $id ?>">
      <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->csrfToken) ?>
      <?= Html::hiddenInput('revision', $role['revision'] ?? '') ?>
      <?php if ($archive): ?>
        <p>Пользователи потеряют права этой роли. Права других ролей, назначения и история сохранятся. Назначить роль заново будет нельзя.</p>
      <?php else: ?>
        <?php if ($mode === 'copy'): ?><p>Полномочия скопированы. Сотрудники останутся у исходной роли.</p><?php endif ?>
        <div class="fm2-role-fields">
          <label>Название роли<?= Html::textInput('name', $form['name'], ['class'=>'shlz-input','maxlength'=>300,'required'=>true]) ?></label>
          <label>Описание<?= Html::textarea('description', $form['description'], ['class'=>'shlz-input','maxlength'=>500,'rows'=>2]) ?></label>
        </div>
        <p>Права не заменяют распоряжение и не отменяют ограничения по объектам.</p>
        <div class="fm2-role-groups">
          <?php foreach (RolePermissionLabels::choices($allowed) as $group => $options): ?>
            <fieldset><legend><?= Html::encode($group) ?></legend>
              <?php foreach ($options as $key => $label): ?>
                <label class="shlz-choice"><input class="shlz-checkbox" type="checkbox" name="permissions[]" value="<?= Html::encode($key) ?>" <?= in_array($key,$form['permissions'],true) ? 'checked' : '' ?>> <?= Html::encode($label) ?></label>
              <?php endforeach ?>
            </fieldset>
          <?php endforeach ?>
        </div>
      <?php endif ?>
      <div class="fm2-role-confirm">
        <label class="shlz-choice"><input class="shlz-checkbox" type="checkbox" name="confirm" value="yes" required>
          <?= match ($mode) {
              'archive' => 'Подтверждаю перенос в архив. Назначений: '.(int)$role['userCount'],
              'edit' => 'Применить изменения ко всем пользователям роли. Назначений: '.(int)$role['userCount'],
              default => 'Создать роль с выбранными полномочиями',
          } ?>
        </label>
        <div class="fm2-role-actions">
          <button type="submit" class="shlz-button shlz-button--primary"><?= $archive ? 'Перенести в архив' : ($mode === 'edit' ? 'Сохранить изменения' : 'Создать роль') ?></button>
          <a class="shlz-link" href="<?= Html::encode($cancel) ?>">Отмена</a>
        </div>
      </div>
    </form>
  <?php endif ?>
  <?php if ($events && $mode === 'edit'): ?>
    <h2 id="history">История изменений</h2>
    <?php foreach ($events as $event):
        $before = $event['before']; $after = $event['after'];
        $action = ['create'=>'Создание','copy'=>'Создание копии','edit'=>'Изменение','archive'=>'Перенос в архив'][$event['action']]; ?>
      <details class="fm2-role-event"><summary><?= Html::encode($action.' · '.(new DateTimeImmutable($event['occurred_at']))->format('d.m.Y H:i').' · '.($event['full_name'] ?? 'Пользователь не найден')) ?></summary>
        <?php foreach (['name'=>'Название','description'=>'Описание'] as $field => $caption): ?>
          <?php if (($before[$field] ?? '') !== $after[$field]): ?><p><?= $caption ?>: <?= Html::encode(($before ? $before[$field].' → ' : '').$after[$field]) ?></p><?php endif ?>
        <?php endforeach ?>
        <?php foreach (['Добавлены'=>array_diff($after['permissions'],$before['permissions'] ?? []), 'Сняты'=>array_diff($before['permissions'] ?? [],$after['permissions'])] as $caption => $keys): ?>
          <?php if ($keys): ?><p><?= $caption ?>: <?= Html::encode(implode(', ',array_merge(...array_values(RolePermissionLabels::groups($keys))))) ?></p><?php endif ?>
        <?php endforeach ?>
      </details>
    <?php endforeach ?>
  <?php endif ?>
</section>
