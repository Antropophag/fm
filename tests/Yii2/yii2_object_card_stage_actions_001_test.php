<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require __DIR__ . '/PreopeningFixture.php';

// YII2-OBJECT-CARD-STAGE-ACTIONS-001: public card facts and next action.
$fixture = null;
$failures = [];
$check = static function (mixed $expected, mixed $actual, string $message) use (&$failures): void {
    if ($expected !== $actual) $failures[] = $message . ' expected=' . var_export($expected, true) . ' actual=' . var_export($actual, true);
};
try {
    $fixture = new PreopeningFixture(dirname(__DIR__, 2));
    $fixture->start();
    $manager = [];
    $check(303, $fixture->login($manager, 97)['status'], 'manager login');
    $empty = $fixture->request('GET', '/pilot/objects/4512', [], $manager);
    foreach (['Требуется распоряжение', 'Выбрать состав'] as $text) $check(true, str_contains($empty['body'], $text), 'no-selection action ' . $text);
    $check(1, substr_count($empty['body'], 'class="fm2-next-action"'), 'no-selection one action');
    $emptyReaderCookies = [];
    $check(303, $fixture->login($emptyReaderCookies, 95)['status'], 'empty reader login');
    $emptyReader = $fixture->request('GET', '/pilot/objects/4512', [], $emptyReaderCookies);
    $check(true, str_contains($emptyReader['body'], 'Требуется распоряжение'), 'restricted no-selection state');
    $check(false, str_contains($emptyReader['body'], 'Выбрать состав') || str_contains($emptyReader['body'], '/assignment-order/prepare'), 'restricted no-selection command absent');
    $check(1, substr_count($emptyReader['body'], 'class="fm2-next-action"'), 'restricted no-selection one block');

    $details = json_decode($fixture->rows('fm2_pilot_object_details')[0]['payload_json'], true, flags: JSON_THROW_ON_ERROR);
    $complete = $details;
    unset($details['fields']['stops']);
    $payload = json_encode($details, JSON_THROW_ON_ERROR);
    $update = $fixture->db->prepare("UPDATE {$fixture->p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512");
    $update->execute([$payload, hash('sha256', $payload)]);
    $editor = [];
    $check(303, $fixture->login($editor, 18)['status'], 'FKR editor login');
    $missing = $fixture->request('GET', '/pilot/objects/4512', [], $editor);
    $warning = 'Нельзя выпустить распоряжение и начать работы';
    foreach ([$warning, 'Укажите количество остановок', 'data-object-details-edit', 'name="stops"', 'id="object-tab-history"'] as $text) {
        $check(true, str_contains($missing['body'], $text), 'missing stops: ' . $text);
    }
    $missingReader = $fixture->request('GET', '/pilot/objects/4512', [], $emptyReaderCookies);
    $check(true, str_contains($missingReader['body'], $warning), 'reader sees why work cannot start');
    $check(false, str_contains($missingReader['body'], 'data-object-details-edit'), 'no edit permission added');
    $check(303, $fixture->selection($manager)['status'], 'persist pending composition');
    $check([], $fixture->rows('fm2_assignment_order_original_revisions'), 'no original before card read');
    $check([], $fixture->rows('fm2_assignment_order_applications'), 'no application before card read');

    $checkBlocked = static function (string $code, string $message) use ($fixture, &$manager, $check, $warning): void {
        $card = $fixture->request('GET', '/pilot/objects/4512', [], $manager);
        foreach ([$warning, $message, '/assignment-order/selection', 'Монтажник 7001'] as $text) {
            $check(true, str_contains($card['body'], $text), $code . ' card: ' . $text);
        }
        $check(false, str_contains($card['body'], '/originals/submit'), $code . ' hides pending upload');
        $check(false, str_contains($card['body'], 'Загрузить оригинал'), $code . ' no invitation to start');
        $template = $fixture->form('/pilot/objects/4512/assignment-orders/81/template', [
            '_csrf' => $fixture->token($manager), 'appendixStartDate' => '2026-10-01',
        ], $manager);
        $check(422, $template['status'], $code . ' template rejected');
        $templateCode = $code === 'contract_norm_required' ? 'contract_norm_missing' : $code;
        $check($templateCode, $template['headers']['x-template-error'][0] ?? null, $code . ' template header');
        $check(true, str_contains($template['body'], $message), $code . ' template fallback');
        $check(true, str_contains($template['body'], 'href="/pilot/objects/4512"'), $code . ' fallback returns to card');
        $upload = $fixture->upload($manager, $fixture->metadata($manager));
        $check(422, $upload['status'], $code . ' original rejected');
        $check($code, json_decode($upload['body'], true)['reasonCode'] ?? null, $code . ' original reason');
    };
    $checkBlocked('stops_required', 'Укажите количество остановок в карточке объекта');
    foreach ([
        ['weight', null, 'capacity_required', 'Укажите грузоподъёмность лифта'],
        ['lift_type', 'Грузовой', 'cargo_lift_not_allowed', 'Для грузового лифта нельзя выпустить распоряжение'],
        ['weight', '510', 'premium_norm_unresolved', 'нет нормы премии пассажирского лифта'],
        ['pitmaterial', '9', 'shaft_coefficient_unresolved', 'Проверьте материал шахты'],
        [null, null, 'contract_norm_required', 'Укажите договорный норматив монтажа'],
    ] as [$field, $value, $code, $message]) {
        $snapshot = $complete;
        if ($field !== null) $snapshot['fields'][$field] = ['raw' => $value, 'display' => $value];
        $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        $update->execute([$json, hash('sha256', $json)]);
        $checkBlocked($code, $message);
    }
    FMonitor2\Tests\Support\ContractNormFixture::amend($fixture->db, $fixture->p, 62);
    $update->execute([$payload, hash('sha256', $payload)]);
    $saved = $fixture->form('/pilot/objects/4512/details', [
        '_csrf' => $fixture->token($editor), 'requestId' => '22222222-2222-4222-8222-222222222451',
        'expectedRevision' => '0', 'stops' => '12',
    ], $editor);
    $check(303, $saved['status'], 'editor can supply missing stops');
    $update->execute([$payload, str_repeat('0', 64)]);
    $checkBlocked('object_evidence_invalid', 'Не удалось проверить исходные данные объекта');
    $check([], $fixture->rows('fm2_assignment_order_original_starts'), 'readiness failures never create upload intents');
    $update->execute([$payload, hash('sha256', $payload)]);

    $before = $fixture->facts();
    foreach (['GET', 'HEAD', 'GET'] as $method) {
        $card = $fixture->request($method, '/pilot/objects/4512', [], $manager);
        $check(200, $card['status'], 'pending card ' . $method);
        if ($method === 'HEAD') {
            $check('', $card['body'], 'HEAD body');
            continue;
        }
        $body = $card['body'];
        $check(false, str_contains($body, $warning), 'saved stops clear the warning');
        foreach (['Подготовить распоряжение ФН81', 'Монтажник 7001', 'Загрузить оригинал', 'Подписанный оригинал загрузите после согласования'] as $text) {
            $check(true, str_contains($body, $text), 'pending copy ' . $text);
        }
        $check(1, substr_count($body, 'class="fm2-next-action"'), 'one primary action');
        $check(true, str_contains($body, '/pilot/objects/4512/assignment-orders/81/originals/submit'), 'exact pending upload href');
        foreach (['Состав ещё не выбран', 'Подписанный оригинал.pdf', 'Открыть работы', 'name="action" value="open_confirmed"'] as $forbidden) {
            $check(false, str_contains($body, $forbidden), 'pending card excludes ' . $forbidden);
        }
    }
    $check($before, $fixture->facts(), 'repeated card reads create no facts');

    $reader = [];
    $check(303, $fixture->login($reader, 95)['status'], 'reader login');
    $restricted = $fixture->request('GET', '/pilot/objects/4512', [], $reader);
    $check(200, $restricted['status'], 'reader sees pending state');
    foreach (['Подготовить распоряжение ФН81', 'Монтажник 7001', 'Подписанный оригинал загрузите после согласования'] as $text) {
        $check(true, str_contains($restricted['body'], $text), 'reader state ' . $text);
    }
    foreach (['/assignment-orders/81/originals/submit', 'Открыть работы'] as $forbidden) {
        $check(false, str_contains($restricted['body'], $forbidden), 'reader has no command ' . $forbidden);
    }
    $check(1, substr_count($restricted['body'], 'class="fm2-next-action"'), 'reader one informative primary block');

    $legacyOriginal=$fixture->nativeOriginal('2026-09-01');
    $ready = $fixture->request('GET', '/pilot/objects/4512', [], $manager);
    $check(200, $ready['status'], 'accepted original card');
    foreach (['Готов к открытию', 'Вернуться к оригиналу', 'Подписанный оригинал.pdf'] as $text) {
        $check(true, str_contains($ready['body'], $text), 'ready behavior preserved ' . $text);
    }
    foreach (['Подготовить распоряжение ФН81', 'Подписанный оригинал загрузите после согласования'] as $text) {
        $check(false, str_contains($ready['body'], $text), 'ready excludes pending copy ' . $text);
    }
    $readyReader = $fixture->request('GET', '/pilot/objects/4512', [], $reader);
    $check(true, str_contains($readyReader['body'], 'Готов к открытию'), 'restricted opening state visible');
    $check(false, str_contains($readyReader['body'], 'name="action" value="open_confirmed"') || str_contains($readyReader['body'], 'Открыть работы</button>'), 'restricted opening command absent');
    $check(1, substr_count($readyReader['body'], 'class="fm2-next-action"'), 'restricted opening one block');

    $legacyRequest=(string)$fixture->rows('fm2_assignment_order_original_revisions')[0]['request_id'];$fixture->insert($fixture->p.'fm2_assignment_order_original_starts',['request_id'=>$legacyRequest,'installation_case_id'=>6101,'object_id'=>4512,'assignment_order_id'=>81,'actor_user_id'=>18,'mode'=>'initial','document_date'=>'2026-09-01','appendix_start_date'=>'2026-09-02','external_document_number'=>'FIXTURE-1C-DO','pdf_sha256'=>str_repeat('a',64),'byte_size'=>327,'semantic_fingerprint'=>str_repeat('b',64),'created_at_utc'=>'2026-09-01 09:00:00.000000']);
    $metadata=array_replace($fixture->metadata($manager,'22222222-2222-4222-8222-000000000002'),['mode'=>'correction','appendixStartDate'=>'2026-09-02','externalDocumentNumber'=>'FIXTURE-1C-DO','rootOriginalId'=>$legacyOriginal->rootOriginalId(),'targetRevisionId'=>$legacyOriginal->currentRevisionId(),'expectedCurrentRevisionId'=>$legacyOriginal->currentRevisionId(),'correctionReason'=>'Заменён ошибочный скан']);
    $check(201,$fixture->upload($manager,$metadata,FMonitor2\Tests\Support\OriginalStartFixture::otherPdf())['status'],'correction preserves signed metadata and uses distinct scan bytes');
    $check(303, $fixture->selection($manager, '44444444-4444-4444-8444-000000000001', [7002], 'new_order', 1)['status'], 'prepare later order while work is open');
    $duringBefore = $fixture->facts();
    $duringWork = $fixture->request('GET', '/pilot/objects/4512', [], $manager);
    $check(200, $duringWork['status'], 'opened card with pending replacement');
    $check(true, str_contains($duringWork['body'], '<dt>Форма организации труда</dt><dd>Индивидуальная</dd>'), 'form comes from applied order, not pending replacement');
    foreach (['Действующая бригада', 'Монтажник 7001', 'Распоряжение ФН82 без оригинала', 'Монтажник 7002'] as $text) {
        $check(true, str_contains($duringWork['body'], $text), 'applied and pending are separate ' . $text);
    }
    $check(true, str_contains($duringWork['body'], '/assignment-orders/82/originals/submit'), 'later pending order upload href');
    $check(false, str_contains($duringWork['body'], '/assignment-orders/81/originals/submit">Загрузить оригинал'), 'applied order is not pending upload target');
    $check(true, str_contains($duringWork['body'], 'Монтажные работы'), 'opened pending keeps working stage');
    $check(true, str_contains($duringWork['body'], 'Перейти к чек-листу'), 'opened pending keeps checklist primary action');
    $check(1, substr_count($duringWork['body'], 'class="fm2-next-action"'), 'opened pending one primary block');
    $check(true, str_contains($duringWork['body'], 'Подписанный оригинал.pdf'), 'applied original document remains visible');
    $check(false, str_contains($duringWork['body'], 'Открыть работы'), 'opened pending never reopens work');
    $check($duringBefore, $fixture->facts(), 'opened pending read creates no facts');

    $update->execute([$payload, str_repeat('0', 64)]);
    $blockedReplacement = $fixture->request('GET', '/pilot/objects/4512', [], $manager);
    foreach (['Нельзя выпустить новое распоряжение', 'Перейти к чек-листу', 'Подписанный оригинал.pdf', 'Заменить скан'] as $text) {
        $check(true, str_contains($blockedReplacement['body'], $text), 'blocked replacement preserves work and history: ' . $text);
    }
    $check(false, str_contains($blockedReplacement['body'], '/assignment-orders/82/originals/submit'), 'later pending order cannot be uploaded');
    $fixture->noLegacy();
    if ($failures) throw new TestFailure('INTENDED_RED stage actions: ' . implode(' | ', $failures));
    echo "PASS: YII2-OBJECT-CARD-STAGE-ACTIONS-001 pending/rights/ready/stage matrix\n";
} finally {
    if ($fixture instanceof PreopeningFixture) $fixture->close();
}
