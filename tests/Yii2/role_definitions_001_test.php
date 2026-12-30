<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/UserAccessFixture.php';
use FMonitor2\IdentityAccess\MariaDbPilotAccessPolicy as Policy;

$f = new UserAccessFixture(dirname(__DIR__, 2));
try {
    $owner = $f->owner();
    $rights = fn() => Policy::forUser($f->db, $f->p, 9401);
    $editor = fn(int $id) => $owner->roleEditor(9402, $id);
    $save = fn(string $action, array $row, array $permissions, string $name='Смена') => $owner->saveRole(9402,$action,$row['id'],$row['revision'],$name,'Работа с объектами',$permissions);
    $new = ['id'=>0, 'revision'=>''];
    assertSameValue('access_denied', $owner->saveRole(9101,'create',0,'','Подмена','',[])['status'], 'ordinary administrator cannot change definitions');
    foreach ([9210,9211,9201,9213] as $protected) {
        $role = $editor($protected)['role'];
        foreach (['edit','archive','copy'] as $action) assertSameValue('access_denied', $save($action,$role,[])['status'], 'protected role');
    }
    foreach (['access.superadminister','access.administer','access.audit.read','unknown'] as $key) {
        assertSameValue('invalid', $save('create',$new,[$key])['status'], 'no delegation of '.$key);
    }
    $created = $save('create',$new,['objects.read']);
    assertSameValue('changed', $created['status'], 'new role');
    $id = $created['id'];
    $role = $editor($id)['role'];
    assertSameValue('duplicate', $save('create',$new,[])['status'], 'duplicate name');
    assertSameValue('changed', $owner->changeRole(9101,9401,$id,'attach')['status'], 'assign custom role');
    assertSameValue(['objects.read'], $rights(), 'effective permission');
    assertSameValue('conflict', $save('edit',$role,[])['status'], 'membership changed since review');
    $role = $editor($id)['role'];
    $copy = $save('copy',$role,$role['permissions'],'Другая смена');
    assertSameValue(0, $editor($copy['id'])['role']['userCount'], 'copy excludes assignments');
    assertSameValue('changed', $save('edit',$role,['checklist.read'])['status'], 'edit');
    assertSameValue(['checklist.read'], $rights(), 'old right withdrawn, new one effective');
    assertSameValue('conflict', $save('archive',$role,[])['status'], 'stale archive refused');
    $role = $editor($id)['role'];
    assertSameValue('unchanged', $save('edit',$role,['checklist.read'])['status'], 'no duplicate history');
    assertSameValue('changed', $save('archive',$role,[])['status'], 'archive');
    assertSameValue([], $rights(), 'archived role no longer grants');
    assertSameValue(1, $editor($id)['role']['userCount'], 'membership preserved');
    assertSameValue([], $editor($id)['events'], 'history requires audit permission');
    $f->db->query("INSERT INTO {$f->p}fm2_pilot_role_permissions VALUES(9211,'access.audit.read')");
    $events = $editor($id)['events'];
    assertSameValue(['archive','edit','create'], array_column($events,'action'), 'append-only events');
    assertSameValue(['objects.read'], $events[1]['before']['permissions'], 'prior rights');
    assertSameValue(['checklist.read'], $events[1]['after']['permissions'], 'new rights');
    $before = $f->facts();
    $f->db->query("CREATE TRIGGER `{$f->p}fail_event` BEFORE INSERT ON `{$f->p}fm2_pilot_role_definition_events` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test rollback'");
    try { $save('edit',$editor(9212)['role'],['objects.read'],'Изменение'); throw new TestFailure('event insert must fail'); }
    catch (yii\db\Exception $e) { assertSameValue(true, str_contains($e->getMessage(),'test rollback'), 'expected failure'); }
    assertSameValue($before, $f->facts(), 'failed history rolls back all facts');
    echo "PASS role definitions\n";
} finally { $f->close(); }
