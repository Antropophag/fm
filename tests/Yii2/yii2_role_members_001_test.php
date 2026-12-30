<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/UserAccessFixture.php';
$f = new UserAccessFixture(dirname(__DIR__, 2));
try {
    $f->start();
    $cookies = [];
    assertSameValue(303, $f->login($cookies)['status'], 'admin login');
    $page = function (string $query) use ($f, &$cookies): string {
        $response = $f->request('GET', '/pilot/admin/roles?members='.$query, [], $cookies);
        assertSameValue(200, $response['status'], 'membership directory');
        return $response['body'];
    };
    $path = '/pilot/admin/users/9401/roles/9212';
    $before = count($f->rows('fm2_pilot_user_role_events'));
    foreach (['attach' => 'Роль назначена.', 'detach' => 'Роль снята.'] as $action => $notice) {
        $html = $page('9212&q=ORDINARY.person');
        assertSameValue(true, str_contains($html, $path), 'matching employee');
        assertSameValue(false, str_contains($html, 'other.person@'), 'unrelated employee');
        assertSameValue(true, str_contains($html, 'name="action" value="'.$action.'"'), 'available action');
        $fields = ['action'=>$action, 'returnTo'=>'members'];
        assertSameValue(400, $f->request('POST', $path, $fields, $cookies)['status'], 'CSRF required');
        $response = $f->request('POST', $path, $fields + ['_csrf'=>$f->csrf($html)], $cookies);
        assertSameValue(303, $response['status'], 'post redirect');
        assertSameValue('/pilot/admin/roles?members=9212', parse_url($response['headers']['location'][0], PHP_URL_PATH).'?'.parse_url($response['headers']['location'][0], PHP_URL_QUERY), 'same role');
        $updated = $page('9212');
        assertSameValue(true, str_contains($updated, $notice), 'feedback');
        assertSameValue($action === 'attach', str_contains($updated, 'ordinary.person@'), 'current member list');
    }
    assertSameValue($before + 2, count($f->rows('fm2_pilot_user_role_events')), 'both actions audited');
    foreach (['9210', '9211&q=ordinary', '9213&q=ordinary'] as $role) {
        assertSameValue(false, str_contains($page($role), 'name="returnTo"'), 'protected action unavailable');
    }
    echo "PASS role members\n";
} finally { $f->close(); }
