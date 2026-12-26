<?php
declare(strict_types=1);

$history = feedbackFacts($f);
$resultPath = '/pilot/admin/feedback/'.$history[0][0]['id'].'/result';
$f->start();
foreach (['guest', 'ordinary', 'admin'] as $actor) {
    $cookies = [];
    if ($actor !== 'guest') {
        $email = $actor === 'ordinary' ? 'ordinary.person@shlz.ru' : $f->auth->email;
        assertSameValue(303, $f->login($cookies, $email)['status'], "$actor login");
    }

    // Use real session tokens so a CSRF rejection cannot stand in for route removal.
    $page = $f->request('GET', $actor === 'admin' ? '/pilot/admin/users' : '/pilot/login?reauth=1', [], $cookies);
    assertSameValue(200, $page['status'], "$actor CSRF source");
    $csrf = $f->csrf($page['body']);
    if ($actor === 'admin') {
        $roles = $f->request('GET', '/pilot/admin/roles', [], $cookies);
        assertSameValue(200, $roles['status'], 'adjacent roles page remains available');
        foreach ([$page, $roles] as $response) {
            foreach (['/pilot/feedback', '/pilot/admin/feedback', 'fm2-feedback-fab', 'Обратная связь'] as $marker) {
                assertSameValue(false, str_contains($response['body'], $marker), 'removed navigation: '.$marker);
            }
        }
        $f->noLegacy();
    }

    $submission = ['_csrf'=>$csrf, 'requestId'=>'f0000000-0000-4000-8000-000000000003',
        'pagePath'=>'/pilot/objects/1450', 'description'=>'Новое обращение'];
    $result = ['_csrf'=>$csrf, 'requestId'=>'f0000000-0000-4000-8000-000000000004', 'result'=>'Новый результат'];
    foreach (['/pilot/feedback'=>$submission, '/pilot/admin/feedback'=>$result, $resultPath=>$result] as $path=>$fields) {
        foreach (['GET', 'HEAD', 'POST', 'PUT'] as $method) {
            $response = $f->request($method, $path, in_array($method, ['POST', 'PUT'], true) ? $fields : [], $cookies);
            assertSameValue(404, $response['status'], "$actor $method $path no longer routed");
            if ($method !== 'HEAD') {
                assertSameValue(['ok'=>false, 'reason'=>'NOT_FOUND'], json_decode($response['body'], true),
                    "$actor $method $path does not expose history");
            }
        }
    }
    assertSameValue($history, feedbackFacts($f), "$actor requests leave archived submissions and results unchanged");
}
