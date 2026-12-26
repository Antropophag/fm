<?php
declare(strict_types=1);

use FMonitor2\YiiRuntime\Assets\ShellAssetBundle;
use FMonitor2\YiiRuntime\ViewSupport;
use yii\helpers\Html;

ShellAssetBundle::register($this);
ViewSupport::begin($this, 'Состояние интеграций', $identity, 'admin-integrations');
$tabs = ['documents'=>'Документация', 'workforce'=>'Кадры', 'equipment'=>'Оборудование', 'jobs'=>'Фоновые задания'];
$sources = compact('documents', 'workforce', 'equipment');
$names = ['documents'=>'Документация Битрикс', 'workforce'=>'Кадры Битрикс', 'equipment'=>'Оборудование ERP'];
$date = static function (?string $value): string {
    if (!$value) return 'Не регистрируется';
    try {
        return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Moscow'))->format('d.m.Y H:i');
    } catch (Throwable) {
        return 'Не регистрируется';
    }
};
$badge = static function (?string $status): string {
    [$text, $tone] = match ($status) {
        'completed' => ['Успешно', 'green'],
        'dead', 'failed' => ['Ошибка', 'pink'],
        'retry_scheduled' => ['Ожидает повтора', 'orange'],
        'expired' => ['Срок аренды истёк', 'orange'],
        'running', 'started' => ['Выполняется', 'source-blue'],
        'none' => ['Не запускалась', 'neutral'],
        'unavailable' => ['Данные недоступны', 'neutral'],
        default => ['Результат неизвестен', 'neutral'],
    };
    return Html::tag('span', $text, ['class'=>'shlz-status shlz-status--'.$tone]);
};
$url = static function (string $source, array $params = []) use ($pages): string {
    $query = ['tab'=>$source];
    foreach ($pages as $key=>$page) $query[$key.'Page'] = $page;
    return '/pilot/admin/integrations?'.http_build_query(array_replace($query, $params), '', '&', PHP_QUERY_RFC3986).'#integration-content';
};
$pager = static function (string $name, array $data, string $source, array $extra = []) use ($url, $pageSize): string {
    $page = (int) $data['page'];
    $last = (int) ceil($data['total'] / $pageSize);
    if ($last <= 1) return '';
    $items = '';
    foreach ([-1=>['Назад','Предыдущая страница'], 1=>['Далее','Следующая страница']] as $step=>[$label,$aria]) {
        if ($page + $step < 1 || $page + $step > $last) continue;
        $items .= '<li>'.Html::a($label, $url($source, [$name=>$page+$step] + $extra), ['class'=>'shlz-pagination__item','aria-label'=>$aria]).'</li>';
    }
    return '<nav class="shlz-pagination fm2-integration-pager" aria-label="Страницы списка"><ul class="shlz-pagination__list">'.$items.'</ul><span class="shlz-pagination__summary">Страница '.$page.' из '.$last.'</span></nav>';
};
?>
<header class="fm2-page-header"><div><h1>Состояние интеграций</h1><p>По результатам обмена. Время московское.</p></div></header>
<section class="fm2-integration-group fm2-monitor" aria-labelledby="monitor-title">
    <h2 id="monitor-title">Состояние сервисов</h2>
    <div class="fm2-processes">
        <?php foreach (['scheduler'=>'Планировщик', 'worker'=>'Обработчик заданий'] as $key=>$name): $signal = $processes[$key] ?? null; ?>
            <div><strong><?= $name ?></strong>
                <?php if (!$signal || !$signal['at']): ?>
                    <span class="shlz-status shlz-status--neutral">Нет данных</span>
                <?php else: ?>
                    <span class="shlz-status shlz-status--<?= $signal['fresh'] ? 'green' : 'orange' ?>"><?= $signal['fresh'] ? 'На связи' : 'Нет свежего сигнала' ?></span>
                    <small>Последний сигнал: <?= Html::encode($date($signal['at'])) ?></small>
                <?php endif ?>
            </div>
        <?php endforeach ?>
    </div>
    <div class="fm2-monitor-line" aria-hidden="true"><span>Сервис</span><span>Результат</span><span>Последняя попытка</span><span>Последний успех</span></div>
    <?php foreach ($sources as $key=>$data):
        $attempt = $data['attempt'];
        $success = $data['success'];
        $status = !$data['available'] ? 'unavailable' : ($attempt === null ? 'none' : ($attempt['status'] ?? $attempt['outcome'] ?? null));
        $started = $attempt['started_at'] ?? $attempt['observed_at'] ?? null;
        $finished = $success['finished_at'] ?? $success['completed_at'] ?? $success['observed_at'] ?? null;
    ?>
        <div class="fm2-monitor-line">
            <?= Html::a($names[$key], $url($key), ['class'=>'shlz-link']) ?>
            <?= $badge($status) ?>
            <span><small>Последняя попытка</small><?= $started ? Html::encode($date($started)) : '—' ?></span>
            <span><small>Последний успех</small><?= $finished ? Html::encode($date($finished)) : '—' ?></span>
        </div>
    <?php endforeach ?>
</section>
<div class="shlz-tabs fm2-integrations" data-shlz-tabs id="integration-content">
    <div class="shlz-tabs__list" role="tablist" aria-label="Интеграции и задания">
        <?php foreach ($tabs as $key=>$label): ?>
            <button type="button" class="shlz-tabs__tab" role="tab" id="tab-<?= $key ?>" aria-controls="panel-<?= $key ?>" aria-selected="<?= $key === $tab ? 'true' : 'false' ?>" <?= $key === $tab ? '' : 'tabindex="-1"' ?>><?= $label ?><?= $key === 'jobs' && $jobs['total'] ? ' ('.(int)$jobs['total'].')' : '' ?></button>
        <?php endforeach ?>
    </div>
    <?php foreach ($tabs as $source=>$label): ?>
        <div class="shlz-tabs__panel" role="tabpanel" id="panel-<?= $source ?>" aria-labelledby="tab-<?= $source ?>" <?= $tab === $source ? '' : 'hidden' ?>>
            <?php if ($tab === $source && $detail !== null): ?>
                <?= $this->render('integration-run', compact('detail','source','date','badge','pager','url')) ?>
            <?php elseif ($source === 'documents'): ?>
                <?= $this->render('integration-status-bitrix-documents', compact('documents','date','pager','url')) ?>
            <?php else: ?>
                <?= $this->render('integration-diagnostics', ['data'=>$sources[$source] ?? $jobs, 'history'=>$histories[$source] ?? null] + compact('source','date','badge','pager','url')) ?>
            <?php endif ?>
        </div>
    <?php endforeach ?>
</div>
<footer class="fm2-integration-footnote">Состояние настройки: Не регистрируется. Показаны сохранённые результаты, без проверки доступности сервисов в реальном времени.</footer>
<?php ViewSupport::end($this); ?>
