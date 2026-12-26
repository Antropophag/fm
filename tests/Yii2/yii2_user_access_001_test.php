<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require __DIR__.'/PasswordAccessFixture.php';
// Existing YII2-USER-ACCESS-001 RBAC/status guarantees under EMAIL-FIRST-PASSWORD-RECOVERY-001.
$pf=new PasswordAccessFixture();$f=$pf->web;
try {
$f->start();$admin=[];$recipient=[];assertSameValue(303,$f->login($admin)['status'],'admin login');
$owner=$pf->owner();$created=$owner->provision(9101,'new.person@shlz.ru','New Person');assertSameValue('created',$created['status'],'provision');$id=$created['userId'];
assertSameValue('activated',$owner->setInitialPassword('new.person@shlz.ru',PasswordAccessFixture::PASSWORD,PasswordAccessFixture::PASSWORD)['status'],'initial password');
$f->db->query("INSERT INTO {$f->p}fm2_password_events(user_id,action,occurred_at_utc) VALUES
    (9401,'login_succeeded','2026-09-10 22:35:12.000001'),
    (9401,'login_succeeded','2026-09-09 07:10:00'),
    (9401,'password_reset','2026-09-15 10:30:00')");
$loginLabel=static function(int $userId)use($f,&$admin):string{
    $response=$f->page($admin);
    assertSameValue(200,$response['status'],'admin directory response');
    $document=new DOMDocument();
    $document->loadHTML($response['body'],LIBXML_NOERROR|LIBXML_NOWARNING);
    $xpath=new DOMXPath($document);
    return $xpath->evaluate("normalize-space(//tr[@data-user-id='$userId']/td[@data-label='Статус']/small)");
};
assertSameValue('Последний вход: Нет данных',$loginLabel($id),'setting a password is not a login');
assertSameValue('Последний вход: 11.09.2026 01:35 МСК',$loginLabel(9401),'latest successful login by user and time, not insertion order or reset');
assertSameValue(303,$f->login($recipient,'new.person@shlz.ru',PasswordAccessFixture::PASSWORD)['status'],'recipient login');
$loginUtc=$f->db->query("SELECT occurred_at_utc FROM {$f->p}fm2_password_events WHERE user_id=$id AND action='login_succeeded'")->fetch_column();
assertSameValue(true,is_string($loginUtc),'successful password login recorded for the recipient');
$loginMoscow=(new DateTimeImmutable($loginUtc,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Moscow'));
assertSameValue('Последний вход: '.$loginMoscow->format('d.m.Y H:i').' МСК',$loginLabel($id),'recipient login shown to administrator');
// Real forms have the same owner semantics as direct commands; events are literal independent oracles.
assertSameValue(303,$f->post("/pilot/admin/users/$id/roles",['roleId'=>'9212','action'=>'attach'],$admin)['status'],'attach form');assertSameValue(303,$f->post("/pilot/admin/users/$id/roles/9212",['action'=>'detach'],$admin)['status'],'alternate detach route');$events=$f->db->query("SELECT action,actor_user_id FROM {$f->p}fm2_pilot_user_role_events WHERE user_id=$id ORDER BY id")->fetch_all(MYSQLI_ASSOC);assertSameValue(['role_attached','role_detached'],array_column($events,'action'),'append-only role history');assertSameValue([9101,9101],array_map('intval',array_column($events,'actor_user_id')),'role event actors');
assertSameValue(303,$f->post("/pilot/admin/users/$id/status",['action'=>'block'],$admin)['status'],'block');assertSameValue(303,$f->page($recipient)['status'],'blocked old session invalid');assertSameValue(303,$f->post("/pilot/admin/users/$id/status",['action'=>'unblock'],$admin)['status'],'unblock');assertSameValue(3,(int)$f->user($id)['session_version'],'two invalidations');assertSameValue(303,$f->page($recipient)['status'],'old session not revived');$events=$f->db->query("SELECT action,actor_user_id FROM {$f->p}fm2_pilot_user_status_events WHERE user_id=$id ORDER BY id")->fetch_all(MYSQLI_ASSOC);assertSameValue(['user_blocked','user_unblocked'],array_column($events,'action'),'status history');
$owner=$f->owner();$before=$f->facts();assertSameValue('access_denied',$owner->provision(9401,'forbidden@shlz.ru','Forbidden')['status'],'direct owner enforces authority');assertSameValue($before,$f->facts(),'direct denied unchanged');
foreach([static fn()=>$owner->provision(9401,'denied.second@shlz.ru','Denied'),static fn()=>$owner->changeRole(9401,$id,9212,'attach'),static fn()=>$owner->changeStatus(9401,$id,'block')]as$operation){$before=$f->facts();assertSameValue('access_denied',$operation()['status'],'each owner command denies unprivileged actor');assertSameValue($before,$f->facts(),'owner denial no facts');}
$denied=false;try{$owner->directory(9401);}catch(DomainException $e){$denied=$e->getMessage()==='ACCESS_DENIED';}assertSameValue(true,$denied,'directory owner rejects absent permission');
foreach([[9210,'detach','invalid'],[9213,'attach','invalid'],[9211,'attach','access_denied'],[99999,'attach','invalid']]as[$role,$action,$status]){$before=$f->facts();assertSameValue($status,$owner->changeRole(9101,$id,$role,$action)['status'],'role invariant');assertSameValue($before,$f->facts(),'role rejection no facts');}
assertSameValue('changed',$owner->changeRole(9101,$id,9212,'attach')['status'],'direct attach');$before=$f->facts();assertSameValue('unchanged',$owner->changeRole(9101,$id,9212,'attach')['status'],'role replay');assertSameValue($before,$f->facts(),'role replay no event');
foreach([[9101,'block','access_denied'],[9402,'block','invalid'],[99999,'block','invalid'],[$id,'unblock','invalid']]as[$target,$action,$status]){$before=$f->facts();assertSameValue($status,$owner->changeStatus(9101,$target,$action)['status'],'status invariant');assertSameValue($before,$f->facts(),'status rejection no facts');}
$f->db->query("INSERT INTO {$f->p}fm2_pilot_role_permissions(role_id,permission) VALUES(9201,'access.superadminister')");$before=$f->facts();assertSameValue('invalid',$owner->changeRole(9101,9402,9211,'detach')['status'],'last super role protected');assertSameValue($before,$f->facts(),'last super preserved');
$before=$f->facts();assertSameValue('invalid',$owner->provision(9101,'new.person@shlz.ru','Duplicate')['status'],'duplicate invalid');assertSameValue('invalid',$owner->reissue(9101,$id)['status'],'retired reissue rejected');assertSameValue($before,$f->facts(),'duplicate/reissue no facts');
// Failure injection targets a write after projection mutation; all rows must roll back.
$f->db->query("CREATE TRIGGER {$f->p}reject_role_event BEFORE INSERT ON {$f->p}fm2_pilot_user_role_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture audit reject'");$before=$f->facts();$r=$f->post("/pilot/admin/users/$id/roles/9212",['action'=>'detach'],$admin);assertSameValue(503,$r['status'],'write fault safe503');assertSameValue($before,$f->facts(),'role+audit rollback');assertSameValue(false,isset($r['headers']['location']),'503 no redirect');assertSameValue(false,isset($r['headers']['set-cookie']),'503 no cookie');foreach(['fixture audit reject',$f->dmlPassword,'SQLSTATE']as$secret)assertSameValue(false,str_contains(json_encode($r),$secret),'no infrastructure disclosure');$f->db->query("DROP TRIGGER {$f->p}reject_role_event");
$f->noLegacy();echo "PASS: YII2-USER-ACCESS-001 preserved user role/status invariants and rollback\n";
}finally{$pf->close();}
