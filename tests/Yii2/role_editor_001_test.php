<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/UserAccessFixture.php';
$f = new UserAccessFixture(dirname(__DIR__,2));
try {
    $f->db->query("INSERT INTO {$f->p}fm2_pilot_role_permissions VALUES(9211,'access.audit.read')");
    $f->start();
    $cookies = [];
    $base = '/pilot/admin/roles';
    $get = function(string $suffix) use ($f, &$cookies, $base): array {
        return $f->request('GET', $base.$suffix, [], $cookies);
    };
    assertSameValue(303,$f->login($cookies)['status'],'administrator');
    assertSameValue(403,$get('?create=0')['status'],'privileged administration required');
    $cookies = [];
    assertSameValue(303,$f->login($cookies,'super.person@shlz.ru',$f->password)['status'],'superadministrator');
    assertSameValue(true,str_contains($get('')['body'],'Создать роль'),'editor entry');
    $save = function(string $suffix, string $name, array $permissions) use ($f, &$cookies, $base, $get): int {
        $page = $get($suffix);
        assertSameValue(200,$page['status'],'role editor '.$suffix);
        $html = $page['body'];
        assertSameValue(false,str_contains($html,'value="access.superadminister"'),'no privileged grants');
        assertSameValue(1,preg_match('/name="revision" value="([^"]*)"/',$html,$matches),'revision rendered');
        $fields = ['name'=>$name,'permissions'=>$permissions,'revision'=>$matches[1],'_csrf'=>$f->csrf($html)];
        assertSameValue(400,$f->request('POST',$base.$suffix,$fields,$cookies)['status'],'explicit confirmation required');
        $result = $f->request('POST',$base.$suffix,$fields+['confirm'=>'yes'],$cookies);
        assertSameValue(303,$result['status'],'save '.$suffix);
        assertSameValue(1,preg_match('/roles\?edit=(\d+)$/',$result['headers']['location'][0],$target),'redirect to role');
        return (int)$target[1];
    };
    $id = $save('?create=0','Диспетчер',['objects.read']);
    $copy = $save('?copy='.$id,'Вторая смена',['objects.read']);
    assertSameValue(true,$copy !== $id,'independent copy');
    assertSameValue($id,$save('?edit='.$id,'Диспетчер <ночь>',['checklist.read']),'edit in place');
    $html = $get('?edit='.$id)['body'];
    foreach (['Диспетчер &lt;ночь&gt;','История изменений','Fixture 9402','Сняты: Просмотр объектов монтажа','Добавлены: Просмотр чек-листов'] as $label) {
        assertSameValue(true,str_contains($html,$label),'history '.$label);
    }
    $save('?archive='.$id,'',[]);
    assertSameValue(true,str_contains($get('?edit='.$id)['body'],'Роль в архиве'),'archive');
    assertSameValue(403,$get('?copy=9211')['status'],'protected role');
    echo "PASS role editor\n";
} finally { $f->close(); }
