<?php
declare(strict_types=1);
use yii\helpers\Html;
$id = (int)$role['id'];
$result = Yii::$app->session->getFlash('roleResult');
?>
<a class="shlz-link" href="/pilot/admin/roles">Все роли</a>
<div class="fm2-page-header"><div><h1><?= Html::encode($role['name']) ?></h1>
<p><?= Html::encode($role['description']) ?></p></div></div>
<section class="fm2-role-surface fm2-role-members" aria-label="Назначения роли">
  <nav aria-label="Разделы роли"><a class="shlz-link" href="/pilot/admin/roles?role=<?= $id ?>#role-<?= $id ?>">Полномочия</a> <strong aria-current="page">Пользователи (<?= (int)$role['userCount'] ?>)</strong></nav>
  <?php if ($result): ?><p role="status"><?= Html::encode($result) ?></p><?php endif ?>
  <?php if (!$canAssign): ?><p>Эту роль может назначать и снимать только суперадминистратор.</p>
  <?php elseif (!$role['active']): ?><p>Роль в архиве. Новые назначения недоступны.</p>
  <?php elseif ($privileged && $activeMembers <= 1): ?><p>Нельзя снять роль с последнего активного суперадминистратора.</p>
  <?php elseif ($role['code'] === 'user'): ?><p>Базовую роль нельзя снять.</p><?php endif ?>
  <form method="get" action="/pilot/admin/roles">
    <input type="hidden" name="members" value="<?= $id ?>">
    <label>Имя или почта сотрудника<input class="shlz-input" type="search" name="q" value="<?= Html::encode($query) ?>"></label>
    <button class="shlz-button shlz-button--primary">Найти</button>
    <?php if ($query !== ''): ?><a class="shlz-link" href="/pilot/admin/roles?members=<?= $id ?>">Сбросить</a><?php endif ?>
  </form>
  <?php foreach (['detach' => $members, 'attach' => $candidates] as $action => $users):
      $attach = $action === 'attach';
      if ($attach && (!$canAssign || !$role['active'] || $query === '')) continue;
      $button = $attach ? 'Назначить роль' : 'Снять роль'; ?>
    <h2><?= $attach ? 'Можно назначить' : 'С этой ролью' ?></h2>
    <?php if (!$users): ?><p><?= $query === '' ? 'Назначений пока нет.' : 'Сотрудники не найдены.' ?></p><?php endif ?>
    <?php foreach ($users as $user): ?>
      <div class="fm2-role-person">
        <div><strong><?= Html::encode($user['name']) ?></strong>
          <span class="fm2-role-description"><?= Html::encode($user['email']) ?><?= $user['active'] ? '' : ($user['invited'] ? ' · Приглашён' : ' · Доступ заблокирован') ?></span>
        </div>
        <?php if ($canAssign && ($attach || ($role['code'] !== 'user' && (!$privileged || $activeMembers > 1)))): ?>
          <form method="post" action="/pilot/admin/users/<?= (int)$user['id'] ?>/roles/<?= $id ?>">
            <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->csrfToken) ?>
            <input type="hidden" name="action" value="<?= $action ?>">
            <input type="hidden" name="returnTo" value="members">
            <button class="shlz-button shlz-button--secondary" aria-label="<?= Html::encode($button.': '.$user['name']) ?>"><?= $button ?></button>
          </form>
        <?php endif ?>
      </div>
    <?php endforeach ?>
  <?php endforeach ?>
</section>
