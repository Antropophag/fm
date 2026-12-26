<?php
declare(strict_types=1);

use FMonitor2\YiiRuntime\Assets\ShellAssetBundle;
use FMonitor2\YiiRuntime\ViewSupport;
use yii\helpers\Html;

ShellAssetBundle::register($this);
ViewSupport::begin($this, 'Состояние интеграций', $identity, 'admin-integrations');
$sources = compact('documents', 'workforce', 'equipment') + $histories + ['osticket'=>$osticket];
$tabs = $names = [];
foreach (\FMonitor2\YiiRuntime\IntegrationMonitor::SOURCES as $key=>[$title,$name]) {
    $tabs[$key]=$title;
    $names[$key]=$name;
}
$tabs['jobs']='Фоновые задания';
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
        'published' => ['Опубликовано', 'green'],
        'unchanged' => ['Без изменений', 'green'],
        'replayed' => ['Повторная сверка', 'source-blue'],
        'conflict' => ['Данные изменились', 'orange'],
        'delivered' => ['Принято сервером', 'green'],
        'pending', 'ready' => ['В очереди', 'source-blue'],
        'dead', 'failed', 'permanent' => ['Ошибка', 'pink'],
        'retry_scheduled', 'retryable' => ['Ожидает повтора', 'orange'],
        'expired' => ['Результат не подтверждён', 'orange'],
        'running', 'started', 'leased' => ['Выполняется', 'source-blue'],
        'disabled' => ['Отключена', 'neutral'],
        'bootstrap' => ['Нужен импорт CSV', 'orange'],
        'imported' => ['История загружена', 'source-blue'],
        'auth-paused' => ['Вход заблокирован', 'pink'],
        'stale' => ['Данные устарели', 'orange'],
        'none' => ['Не запускалась', 'neutral'],
        'unavailable' => ['Данные недоступны', 'neutral'],
        default => ['Результат неизвестен', 'neutral'],
    };
    return Html::tag('span', $text, ['class'=>'shlz-status shlz-status--'.$tone]);
};
$base = '/pilot/admin/integrations';
$query = ['pageSize'=>$pageSize];
foreach ($pages as $key=>$page) $query[$key.'Page'] = $page;
$url = static fn(string $source, array $params = []): string => $base.'?'.http_build_query(
    ['tab'=>$source] + $params + $query, '', '&', PHP_QUERY_RFC3986
).'#integration-content';
$pager = static function (string $name, array $data, string $source, array $extra = []) use ($base, $query, $pageSize, $tabs): string {
    if (!$data['total']) return '';
    $page = (int)$data['page'];
    $last = (int)ceil($data['total'] / $pageSize);
    $label = $tabs[$source].' · '.match ($name) {
        'detailPage'=>'Подробности', 'equipmentPage','workforcePage'=>'Диагностика', default=>'История',
    };
    $params = ['tab'=>$source] + $extra + $query;
    $nav = ViewSupport::pagination($base, $page, $last, (int)$data['total'], $pageSize, $params, $label, $name, 'integration-content');
    $summary = $last > 1 ? 'Страница '.$page.' из '.$last : 'Всего: '.(int)$data['total'];
    return '<div class="fm2-integration-pager">'.$nav.'<span class="shlz-pagination__summary">'.$summary.'</span></div>';
};
?>
<header class="fm2-page-header"><div><h1>Состояние интеграций</h1>
    <p>Проверено <?= $date($infrastructure['checkedAt']) ?> МСК<?= $infrastructure['build'] ? ' · Сборка '.Html::encode($infrastructure['build']) : '' ?></p></div>
    <?php $refresh = isset($detail['run']) ? ['run'=>$detail['run']['id'], 'detailPage'=>$detail['page']] : []; ?>
    <a class="shlz-button shlz-button--secondary" href="<?= Html::encode($base.'?'.http_build_query(['tab'=>$tab] + $refresh + $query)) ?>">Обновить</a>
</header>
<section class="fm2-integration-group fm2-monitor" aria-labelledby="monitor-title">
    <h2 id="monitor-title">Состояние сервисов</h2>
    <div class="fm2-docs__summary">
        <?php foreach ($infrastructure['services'] as $name=>[$tone,$state,$info]): ?>
            <div class="fm2-docs__card"><h3><?= Html::encode($name) ?></h3>
                <span class="shlz-status shlz-status--<?= $tone ?>"><?= Html::encode($state) ?></span>
                <p><?= Html::encode($info) ?></p>
            </div>
        <?php endforeach ?>
    </div>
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
    <div class="fm2-monitor-line" aria-hidden="true"><span>Интеграция</span><span>Результат</span><span>Последняя попытка</span><span>Последний успех</span></div>
    <?php foreach ($sources as $key=>$data):
        $attempt = $data['attempt'];
        $success = $data['success'];
        $status = !$data['available'] ? 'unavailable' : ($attempt === null ? 'none' : ($attempt['status'] ?? $attempt['outcome'] ?? null));
        $started = $attempt['started_at'] ?? $attempt['observed_at'] ?? null;
        $finished = $success['finished_at'] ?? $success['completed_at'] ?? $success['observed_at'] ?? null;
    ?>
        <div class="fm2-monitor-line" data-monitor="<?= Html::encode($key) ?>">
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
    <?php foreach ($tabs as $source=>$label): $inDetail = $tab === $source && $detail !== null; ?>
        <div class="shlz-tabs__panel" role="tabpanel" id="panel-<?= $source ?>" aria-labelledby="tab-<?= $source ?>" <?= $tab === $source ? '' : 'hidden' ?>>
            <?php if ($source !== 'osticket' && (!$inDetail || !empty($detail['rows']))): ?>
                <form method="get" action="<?= $base ?>#integration-content" class="fm2-size" aria-label="Размер страницы: <?= $label ?>">
                    <?= Html::hiddenInput('tab', $source) ?>
                    <?php if ($inDetail): ?>
                        <?= Html::hiddenInput('run', $detail['run']['id']) ?>
                        <?php foreach ($pages as $key=>$value): ?><?= Html::hiddenInput($key.'Page', $value) ?><?php endforeach ?>
                    <?php endif ?>
                    <?= ViewSupport::choice('pageSize', (string)$pageSize, [25=>'25',50=>'50',100=>'100'], 'На странице') ?>
                    <button class="shlz-button shlz-button--secondary" type="submit">Применить</button>
                </form>
            <?php endif ?>
            <?php if ($inDetail): ?>
                <?= $this->render('integration-run', compact('detail','source','date','badge','pager','url')) ?>
            <?php elseif ($source === 'osticket'): ?>
                <?php $state = $osticket['attempt']['status'] ?? 'unavailable'; ?>
                <h2>osTicket · Рекламации</h2>
                <?= $badge($state) ?>
                <?php if ($osticket['available']): ?>
                    <p>Заявок в истории: <?= $osticket['count'] ?>. Изменения проверены по: <?= $osticket['through'] ? Html::encode($date($osticket['through'])).' МСК' : '—' ?>.</p>
                    <p><?= match ($state) {
                        'disabled'=>'Автоматическая загрузка отключена. История и оценки сохранены.',
                        'bootstrap'=>'Загрузите начальную выгрузку заявок перед первым запуском.',
                        'auth-paused'=>'Проверьте учётную запись osTicket и возобновите синхронизацию. Автоматические входы остановлены.',
                        'failed'=>'Не удалось получить изменения. Проверьте фоновое задание и доступ к osTicket.',
                        'stale'=>'Отставание больше двух часов. Проверьте планировщик и обработчик заданий.',
                        default=>'Изменения загружаются каждый час. Успешная загрузка включает первичный импорт CSV.',
                    } ?></p>
                <?php endif ?>
            <?php elseif ($source === 'documents'): ?>
                <?= $this->render('integration-status-bitrix-documents', compact('documents','date','pager','url')) ?>
            <?php else: ?>
                <?= $this->render('integration-diagnostics', ['data'=>$sources[$source] ?? $jobs, 'history'=>$histories[$source] ?? null] + compact('source','date','badge','pager','url')) ?>
            <?php endif ?>
        </div>
    <?php endforeach ?>
</div>
<footer class="fm2-integration-footnote">Результаты обмена показаны по журналу запусков. Доступность внешних систем в реальном времени не проверяется. Состояние настройки обмена: Не регистрируется.</footer>
<?php ViewSupport::end($this); ?>
