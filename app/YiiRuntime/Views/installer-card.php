<?php

declare(strict_types=1);

use FMonitor2\YiiRuntime\Assets\InstallerDirectoryAssetBundle;
use FMonitor2\YiiRuntime\ViewSupport;
use yii\helpers\Html;

InstallerDirectoryAssetBundle::register($this);
$zone = new DateTimeZone('Europe/Moscow');
$date = static fn(?string $value): string => $value === null ? 'Нет данных' :
    ($value === 'now' ? 'Сейчас' : (new DateTimeImmutable($value, $zone))->setTimezone($zone)->format('d.m.Y'));
$employed = $installer['employment_status'] === 'employed';
$employment = $installer['employment'];
$count = count($installer['assignments']);
$load = match ($installer['load']) {
    'free' => $employed ? 'Свободен' : 'Нет текущих работ',
    'assigned' => '1 активное закрепление',
    'overloaded' => $count . match (true) {
        $count % 100 >= 11 && $count % 100 <= 14 => ' текущих работ',
        $count % 10 === 1 => ' текущая работа',
        $count % 10 >= 2 && $count % 10 <= 4 => ' текущие работы',
        default => ' текущих работ',
    },
    default => 'Нет достоверных данных',
};
$today = (new DateTimeImmutable('today', $zone))->format('Y-m-d');
$day = static fn(string $value): int => (int) floor((new DateTimeImmutable($value, new DateTimeZone('UTC')))->getTimestamp() / 86400);
if ($periods) {
    $from = min(array_column($periods, 'start'));
    $visibleEnd = static fn(array $p) => max($p['start'], min($p['end'] ?? $today, $today));
    $to = max(array_map($visibleEnd, $periods));
    $span = max(1, $day($to) - $day($from) + 1);
    $middle = (new DateTimeImmutable($from))->modify('+'.intdiv($span, 2).' days')->format('Y-m-d');
}
$tab = (int) $installer['installer_tab_id'];
$return = parse_url($returnUrl, PHP_URL_QUERY);
ViewSupport::begin($this, (string)$installer['fio'], $identity, 'installers', '', $csrf);
?>
<main class="installer-card" data-installer-tab-id="<?= $tab ?>">
    <div class="fm2-page-header">
        <div><h1><?= Html::encode($installer['fio']) ?></h1>
            <p>Таб. № <?= str_pad((string)$tab, 6, '0', STR_PAD_LEFT) ?> · <?= Html::encode($installer['position']) ?></p>
        </div>
        <a class="shlz-button shlz-button--secondary" href="<?= Html::encode($returnUrl) ?>">К списку монтажников</a>
    </div>
    <section class="shlz-panel fm2-installer-profile">
        <h2>Кадровая история</h2>
        <span class="shlz-status <?= $employed ? 'shlz-status--bright-green' : 'shlz-status--neutral' ?>"><span><?= $employed ? 'Трудоустроен' : 'Уволен' ?></span></span>
        <dl>
            <div><dt>Дата приёма</dt><dd><?= $date($employment['hired']) ?></dd></div>
            <div><dt>Первая кадровая запись в FMonitor</dt><dd><?= $date($employment['first']) ?></dd></div>
            <?php foreach ($employment['events'] as $index => $event): ?>
                <?php if ($event['status'] === 'dismissed'): ?>
                    <div><dt>Дата увольнения</dt><dd><?= $date($event['effective']) ?></dd>
                        <?php if ($event['seen']): ?><dd>Статус «Уволен» зафиксирован <?= $date($event['seen']) ?></dd><?php endif ?>
                    </div>
                <?php elseif ($index > 0): ?>
                    <div><dt>Снова в статусе «Трудоустроен»</dt><dd><?= $date($event['seen']) ?></dd></div>
                <?php endif ?>
            <?php endforeach ?>
            <div><dt>Загрузка сейчас</dt><dd><?= $load ?></dd></div>
            <?php if ($count): ?><div><dt>Позднейшее плановое окончание</dt><dd><?= $date($installer['planned_release']) ?></dd></div><?php endif ?>
        </dl>
    </section>
    <section class="shlz-panel fm2-work-history">
        <h2>История участия</h2>
        <p>Загрузка по закреплениям на <?= $date($today) ?>. Полосы показывают периоды до сегодняшнего дня, а не отработанные часы.</p>
        <?php if (!$periods): ?><p>История закреплений отсутствует</p>
        <?php else: ?>
            <div class="fm2-period fm2-period-axis" aria-hidden="true">
                <span>Объект</span><span>Период</span>
                <div><span><?= $date($from) ?></span><?php if ($span > 2): ?><span><?= $date($middle) ?></span><?php endif ?><?php if ($span > 1): ?><span><?= $date($to) ?></span><?php endif ?></div>
            </div>
            <ol data-utilization-timeline>
            <?php foreach ($periods as $p):
                $start = $day($p['start']);
                $future = $p['start'] > $today;
                $active = !$future && ($p['end'] === null || $p['end'] >= $today);
                $finish = $day($visibleEnd($p));
                $x = ($start - $day($from)) * 100 / $span;
                $width = max(1, $finish - $start + 1) * 100 / $span;
                ?>
                <li class="fm2-period" data-history-period data-object-id="<?= (int)$p['object_id'] ?>" data-start="<?= Html::encode($p['start']) ?>">
                    <div><a class="shlz-link" href="/pilot/objects/<?= (int)$p['object_id'] ?>"><?= Html::encode($p['registration_number']) ?></a><br><?= Html::encode($p['address']) ?></div>
                    <div><?= $date($p['start']) ?> — <?= $p['end'] ? $date($p['end']) : ($future ? 'предстоит' : 'продолжается') ?>
                        <?php if ($active && $p['end']): ?><br>Действует сейчас<?php endif ?>
                    </div>
                    <svg aria-hidden="true" class="fm2-period-track <?= $active ? 'is-current' : '' ?>" width="100%" height="16">
                        <line x2="100%" y1="8" y2="8" stroke="var(--fm2-border)" />
                        <?php if (!$future): ?><rect x="<?= $x ?>%" width="<?= $width ?>%" y="3" height="10" rx="2" fill="currentColor" stroke="currentColor" stroke-width="2" /><?php endif ?>
                    </svg>
                </li>
            <?php endforeach ?>
            </ol>
        <?php endif ?>
        <?= ViewSupport::pagination('/pilot/installers/'.$tab, $history['page'], $history['pages'], $history['total'], 50, ['return'=>$return], 'Страницы истории закреплений', 'historyPage') ?>
    </section>
    <section class="shlz-panel fm2-work-plan">
        <div data-current-work-count="<?= count($installer['assignments']) ?>">
            <h2>Текущая работа</h2>
            <?php if ($installer['load'] === 'unknown'): ?><p>Нет достоверных данных о загрузке</p><?php elseif (!$installer['assignments']): ?><p>Нет текущих работ</p><?php endif ?>
            <?php foreach ($installer['assignments'] as $a): ?>
                <p><a class="shlz-link" href="/pilot/objects/<?= (int)$a['object_id'] ?>"><?= Html::encode($a['registration_number']) ?></a> · <?= Html::encode($a['address']) ?></p>
            <?php endforeach ?>
        </div>
        <div><h2><?= $installer['upcomingAssignments'] ? 'Предстоящее назначение' : 'Будущая загрузка' ?></h2>
            <?php if (!$installer['upcomingAssignments']): ?><p>Нет будущих назначений</p><?php endif ?>
            <?php foreach ($installer['upcomingAssignments'] as $a): ?>
                <p><a class="shlz-link" href="/pilot/objects/<?= (int)$a['object_id'] ?>"><?= Html::encode($a['registration_number']) ?></a> · <?= Html::encode($a['address']) ?> · <?= $a['planned_start'] === null ? 'Дата начала неизвестна' : $date($a['planned_start']) ?></p>
            <?php endforeach ?>
        </div>
    </section>
</main>
<?php ViewSupport::end($this);
