<?php declare(strict_types=1);
use yii\helpers\Html;
use FMonitor2\YiiRuntime\MainNavigation;
FMonitor2\YiiRuntime\Assets\ShellAssetBundle::register($this);
$roles = $directory['roles'];
$parts=preg_split('/\s+/u',trim($identity->displayName),-1,PREG_SPLIT_NO_EMPTY)?:[];$initials='';foreach(array_slice($parts,0,2)as$part)$initials.=mb_strtoupper(mb_substr($part,0,1));
$this->beginPage();
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Роли · FMonitor 2.0</title><link rel="icon" type="image/svg+xml" href="/pilot/assets/favicon.svg"><script src="/pilot/assets/<?=Html::encode(\FMonitor2\YiiRuntime\Assets\AssetVersion::file('sidebar-bootstrap.js'))?>"></script><script src="/pilot/assets/<?=Html::encode(\FMonitor2\YiiRuntime\Assets\AssetVersion::file('field-offline-store.js'))?>" defer></script><script src="/pilot/assets/<?=Html::encode(\FMonitor2\YiiRuntime\Assets\AssetVersion::file('field-offline-lifecycle.js'))?>" defer></script><?php $this->head()?></head><body class="shlz-scope" data-authenticated-user-id="<?=(int)$identity->getId()?>"><?php $this->beginBody()?>
<a class="fm2-skip shlz-link" href="#main-content">Перейти к содержанию</a><div class="fm2-shell"><aside class="fm2-sidebar"><div class="fm2-nav-body"><a class="fm2-logo" href="/pilot/objects" aria-label="FMonitor 2.0 — объекты монтажа"><svg class="fm2-logo-mark" viewBox="0 0 32 32" aria-hidden="true"><rect class="fm2-logo-rail" x="5" y="4" width="4" height="24"/><rect class="fm2-logo-rail" x="23" y="4" width="4" height="24"/><rect class="fm2-logo-progress" x="11" y="10" width="10" height="12"/></svg><span class="fm2-logo-name">FMonitor 2.0</span></a><?=MainNavigation::render($identity,"admin-roles")?></div><div class="fm2-sidebar-user"><span class="shlz-avatar shlz-avatar--32 fm2-sidebar-avatar" aria-hidden="true"><?=Html::encode($initials)?></span><span class="fm2-sidebar-user-copy"><strong><?=Html::encode($identity->displayName)?></strong><small><?=Html::encode($identity->email)?></small></span><form method="post" action="/pilot/logout" class="fm2-logout-form"><input type="hidden" name="<?=Html::encode(Yii::$app->request->csrfParam)?>" value="<?=Html::encode(Yii::$app->request->csrfToken)?>"><button class="fm2-logout" type="submit"><?=MainNavigation::icon('logout','fm2-user-logout-icon')?><span class="fm2-logout-text">Выйти</span></button></form></div><?=MainNavigation::collapseControl()?></aside>
<div class="fm2-workspace"><main class="fm2-main" id="main-content" tabindex="-1">
  <?php if ($editor !== null): ?>
    <?= $this->render('@app/app/YiiRuntime/Views/role-editor', $editor) ?>
  <?php elseif ($membership !== null): ?>
    <?= $this->render('@app/app/YiiRuntime/Views/role-members', $membership) ?>
  <?php else: ?>
  <div class="fm2-page-header"><div><h1>Роли</h1><p>Права всех активных ролей пользователя складываются.</p></div>
    <?php if ($canManage): ?><a href="/pilot/admin/roles?create=0" class="shlz-button shlz-button--primary">Создать роль</a><?php endif ?>
  </div>
  <section class="fm2-list-surface fm2-role-surface" aria-label="Список ролей">
    <?php if (!$roles): ?><p class="fm2-role-body">Ролей пока нет.</p><?php endif ?>
    <?php foreach ($roles as $role): ?>
      <details class="fm2-role-entry" id="role-<?= (int)$role['id'] ?>" <?= Yii::$app->request->get('role') === (string)$role['id'] ? 'open' : '' ?>>
        <summary>
          <span><strong class="fm2-role-name"><?= Html::encode($role['name']) ?></strong>
            <?php if ($role['description'] !== ''): ?><span class="fm2-role-description"><?= Html::encode($role['description']) ?></span><?php endif ?>
          </span>
          <span class="fm2-employment fm2-employment--<?= $role['active'] ? 'active' : 'dismissed' ?>"><?= $role['active'] ? 'Активна' : 'Архивная' ?></span>
          <span>Полномочий: <b><?= count($role['permissions']) ?></b></span>
          <span>Пользователей: <b><?= (int)$role['userCount'] ?></b></span>
        </summary>
        <div class="fm2-role-body">
          <nav class="fm2-role-actions" aria-label="<?= Html::encode($role['name']) ?>">
            <?php if ($canManage): ?><a class="shlz-link" href="/pilot/admin/roles?edit=<?= (int)$role['id'] ?>">Настройки роли</a><?php endif ?>
            <a class="shlz-link" href="/pilot/admin/roles?members=<?= (int)$role['id'] ?>">Пользователи и назначения</a>
          </nav>
          <?php if (!$role['permissions']): ?><p>Полномочия не назначены.</p><?php endif ?>
          <div class="fm2-role-groups">
            <?php foreach (\FMonitor2\YiiRuntime\RolePermissionLabels::groups($role['permissions']) as $title => $labels): ?>
              <section><h2><?= Html::encode($title) ?></h2><ul>
                <?php foreach ($labels as $label): ?><li><?= Html::encode($label) ?></li><?php endforeach ?>
              </ul></section>
            <?php endforeach ?>
          </div>
        </div>
      </details>
    <?php endforeach ?>
  </section>
  <?php endif ?>
</main></div></div>
<?php $this->endBody()?></body></html><?php $this->endPage()?>
