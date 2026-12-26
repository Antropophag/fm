<?php
declare(strict_types=1);

use FMonitor2\YiiRuntime\Assets\ShellAssetBundle;
use FMonitor2\YiiRuntime\ViewSupport;
use yii\helpers\Html;

ShellAssetBundle::register($this);
ViewSupport::begin($this, $title, $identity, 'admin-integrations');
$links = [
    '/pilot/admin/integrations' => 'Интеграции',
    '/pilot/otiz/reconciliation' => 'Сверка свидетельств',
    '/pilot/otiz/reconciliation/quarantine' => 'Карантин',
    '/pilot/otiz/active-baselines' => 'Исходные данные',
    '/pilot/otiz/historical-replay' => 'История расчётов',
];
?>
<div class="fm2-evidence">
    <header class="fm2-page-header"><h1><?= Html::encode($title) ?></h1></header>
    <nav class="fm2-otiz-subnav" aria-label="Техническая диагностика">
        <?php foreach ($links as $path => $label): ?>
            <a class="shlz-link" href="<?= $path ?>"<?= Yii::$app->request->pathInfo === ltrim($path, '/') ? ' aria-current="page"' : '' ?>><?= $label ?></a>
        <?php endforeach ?>
    </nav>
    <?= $content ?>
</div>
<?php ViewSupport::end($this); ?>
