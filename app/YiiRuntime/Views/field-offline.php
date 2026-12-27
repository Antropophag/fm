<?php
// This boot document is shared by all sessions. Never render account data into it.
declare(strict_types=1);
use FMonitor2\YiiRuntime\Assets\AssetVersion;
use yii\helpers\Html;
?>
<!doctype html>
<html lang="ru"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#173b57"><title>Стройконтроль · FMonitor 2.0</title>
<link rel="manifest" href="/pilot/assets/manifest.webmanifest">
<?php foreach (['shlz.css', 'pilot.css', 'preopening.css', 'field-offline.css'] as $file): ?>
<link rel="stylesheet" href="/pilot/assets/<?= Html::encode(AssetVersion::file($file)) ?>">
<?php endforeach ?>
</head><body class="shlz-scope"><main class="fm2-main" id="main-content">
<?php
$offline = true;
$objects = [];
$filters = ['ownership' => 'mine', 'completed' => '0', 'query' => ''];
require __DIR__ . '/construction-control.php';
?>
</main>
<?php foreach (['field-offline-store.js', 'fuse.min.js', 'field-offline-address-search.js', 'field-offline-queue.js', 'field-offline-preparation.js'] as $file): ?>
<script src="/pilot/assets/<?= Html::encode(AssetVersion::file($file)) ?>" defer></script>
<?php endforeach ?>
</body></html>
