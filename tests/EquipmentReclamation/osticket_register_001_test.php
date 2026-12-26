<?php
declare(strict_types=1);
use FMonitor2\EquipmentReclamation\{EquipmentReclamations,OsTicketCsv,OsTicketRegister,OsTicketSync};
use FMonitor2\Otiz\{MariaDbPremiumInputRows,ReclamationDeadline};
use FMonitor2\Tests\Support\DeadlineCertificateFixture;
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/PreopeningFixture.php';

$f=new PreopeningFixture(dirname(__DIR__,2));
try {
    $db=$f->db;$p=$f->p;
    DeadlineCertificateFixture::grants($db,$p);
    $owner=new EquipmentReclamations($db,$p,static fn()=>'2026-03-05T00:00:00Z');
    $register=new OsTicketRegister($db,$p);
    $records=OsTicketCsv::read(__DIR__.'/fixtures/OsTicketSource.csv');
    $clock=new DateTimeImmutable('-1 hour');
    $remote=new class {
        public array $records=[];
        public array $windows=[];
        public ?string $failure=null;
        public function changes($from,$until):array {
            $this->windows[]=[$from,$until];
            if ($this->failure) throw new DomainException($this->failure);
            return $this->records;
        }
        public function findByNumber(string $number):?array {
            if ($this->failure) throw new DomainException($this->failure);
            foreach ($this->records as $record) if ($record['number']===$number) return $record;
            return null;
        }
        public function byId($id):array {return $this->records[0];}
        public function close():void {}
    };
    $sync=new OsTicketSync($db,$p,'','',static fn()=>$remote);
    assertSameValue(false,$sync->canEnable(),'missing history blocks activation');
    assertSameValue(1,$sync->importHistory([...$records,...$records],$clock)['count'],'duplicates and general inquiries excluded');
    assertSameValue(true,$sync->canEnable(),'history ready for activation');
    assertSameValue(0,$sync->importHistory($records,$clock)['count'],'reimport');
    $read=static fn(int $id)=>$owner->readRegister(18,$id);
    $refuse=static function(callable $run,string $expected):void {
        try {$run();throw new TestFailure('expected '.$expected);} catch(DomainException $e){assertSameValue($expected,$e->getMessage(),'safe refusal');}
    };
    $refuse(fn()=>$register->ingest([array_replace($records[0],['number'=>'TEST']),array_replace($records[0],['status'=>'другая версия'])],'csv'),'OSTICKET_VERSION_CONFLICT');
    assertSameValue(1,count($f->rows('fm2_osticket_versions')),'no partial history');
    assertSameValue('missing',$read(6101)['binding'],'missing factory number');
    $db->query("UPDATE {$p}fm_maintable SET zavnumber='00002.01' WHERE id=4512");
    $db->query("INSERT INTO {$p}fm_maintable(id,zavnumber) VALUES(4513,'00002.01')");
    $db->query("INSERT INTO {$p}fm2_installation_cases(id,legacy_installation_object_id,process_state,created_at,updated_at,lock_version) SELECT 6102,4513,process_state,created_at,updated_at,lock_version FROM {$p}fm2_installation_cases WHERE id=6101");
    assertSameValue('ambiguous',$read(6101)['binding'],'duplicate factory number');
    $db->query("UPDATE {$p}fm_maintable SET zavnumber='00001.02' WHERE id=4513");
    $ticket=$read(6101)['tickets'][0];
    assertSameValue([$ticket],$read(6102)['tickets'],'one source ticket on two cases');
    assertSameValue(null,$ticket['days'],'no automatic delay');
    $remote->records=[array_replace($records[0],['status'=>'Открыта','closedAt'=>null,'ticketId'=>51,'reason'=>'<script>test</script>','updatedAt'=>'2026-03-04 10:00:00'])];
    assertSameValue(1,$sync->run()['count'],'reopened');
    assertSameValue(0,$sync->importHistory($records,$clock)['count'],'older snapshot ignored');
    assertSameValue(0,$sync->run()['count'],'overlapping updates idempotent');
    assertSameValue(true,$remote->windows[1][0]<$remote->windows[0][1],'overlapping windows');
    $other=$f->base->selection->schema->source->connect();
    $lock=hash('sha256','osticket:'.$db->query('SELECT DATABASE()')->fetch_column().':'.$p);
    try {
        assertSameValue(1,(int)$other->query("SELECT GET_LOCK('$lock',0)")->fetch_column(),'concurrent reader');
        assertSameValue('busy',$sync->run()['status'],'no second worker');
    } finally {$other->close();}
    $old=$f->rows('fm2_osticket_sync')[0]['through_at'];
    $remote->failure='OSTICKET_INCOMPLETE';
    $refuse(fn()=>$sync->run(),'OSTICKET_SYNC_FAILED');
    assertSameValue($old,$f->rows('fm2_osticket_sync')[0]['through_at'],'no checkpoint on failure');
    $remote->failure='OSTICKET_AUTH_FAILED';
    $refuse(fn()=>$sync->run(),'OSTICKET_AUTH_FAILED');
    assertSameValue(false,$sync->canEnable(),'activation cannot clear authentication lock');
    $attempts=count($remote->windows);
    assertSameValue('paused',$sync->run()['status'],'bad password pauses automation');
    assertSameValue('paused',$sync->linkHistory($p)['status'],'no lookup during login pause');
    assertSameValue($attempts,count($remote->windows),'no subsequent login');
    $sync=new OsTicketSync($db,$p,'replacement','',static fn()=>$remote);
    $sync->resume();$remote->failure=null;$sync->run();
    $version=$read(6101)['tickets'][0]['version'];
    $command=['requestId'=>'51515151-0000-4000-8000-000000000022','installationCaseId'=>6101,'actorId'=>18,'versionId'=>$version,'expectedRevision'=>0,'delayDays'=>4,'note'=>'Ожидание поставки'];
    $refuse(fn()=>$owner->assess($command),'FORBIDDEN');
    DeadlineCertificateFixture::grantReclamationAdmin($db,$p);
    $refuse(fn()=>$owner->assess(array_replace($command,['versionId'=>$ticket['version']])),'OPERATION_CONFLICT');
    $refuse(fn()=>$owner->assess(array_replace($command,['installationCaseId'=>999999])),'CASE_NOT_FOUND');
    $owner->add(['requestId'=>'51515151-0000-4000-8000-000000000021','installationCaseId'=>6101,'actorId'=>18,'number'=>'00a7','delayDays'=>2]);
    assertSameValue('assessed',$owner->assess($command)['status'],'administrator decision');
    assertSameValue('replayed',$owner->assess($command)['status'],'idempotent decision');
    $refuse(fn()=>$owner->assess(array_replace($command,['requestId'=>'51515151-0000-4000-8000-000000000023'])),'OPERATION_CONFLICT');
    assertSameValue(0,$owner->currentEvidence(6102)['totalDays'],'other lift unaffected');
    $financial=new MariaDbPremiumInputRows($db,$p);$financial->loadDeadlines([6101]);
    assertSameValue($owner->currentEvidence(6101),$financial->reclamations(6101),'card and premium use same decision');
    assertSameValue('2027-01-03',ReclamationDeadline::resolve('2026-12-30',null,$financial->reclamations(6101))['effectiveDeadline'],'manual duplicate counted only once');
    $f->start();$cookies=[];$f->login($cookies);
    $path='/pilot/objects/4512/reclamations/assess';
    $form=['_csrf'=>$f->token($cookies),'requestId'=>'51515151-0000-4000-8000-000000000024','versionId'=>(string)$version,'expectedRevision'=>'1','impact'=>'no','note'=>'Работы не останавливались'];
    assertSameValue(400,$f->form($path,array_replace($form,['_csrf'=>'invalid']),$cookies)['status'],'CSRF');
    assertSameValue(422,$f->form($path,array_replace($form,['impact'=>'yes','delayDays'=>'0']),$cookies)['status'],'no implicit zero');
    $reader=[];$f->login($reader,96);
    assertSameValue(403,$f->form($path,array_replace($form,['_csrf'=>$f->token($reader)]),$reader)['status'],'read-only actor');
    $page=$f->request('GET','/pilot/objects/4512?tab=claims',[],$cookies);
    assertSameValue(200,$page['status'],'ticket tab available');
    foreach (['id="object-tab-claims"','tickets.php?id=51','&lt;script&gt;test&lt;/script&gt;','4 дня','data-assess='] as $s) assertSameValue(true,str_contains($page['body'],$s),'card '.$s);
    assertSameValue(false,str_contains($f->request('GET','/pilot/objects/4512',[],$reader)['body'],'data-assess='),'read-only view');
    assertSameValue(303,$f->form($path,$form,$cookies)['status'],'explicit zero accepted');
    assertSameValue(0,$owner->currentEvidence(6101)['totalDays'],'zero supersedes previous decision, no fallback to manual');
    assertSameValue(2,count($read(6101)['tickets'][0]['history']),'previous assessment retained');
    $db->query("UPDATE {$p}fm_maintable SET zavnumber='00002.010' WHERE id=4512");
    assertSameValue(false,$read(6101)['tickets'][0]['matched'],'case history retained without fuzzy match');
    $remote->records[0]['category']='Общий вопрос';$remote->records[0]['updatedAt']='2026-03-05 10:00:00';$sync->run();
    assertSameValue([],$read(6102)['tickets'],'recategorization removes automatic link');
    $second=array_replace($records[0],['number'=>'00A8']);
    $register->ingest([$second,array_replace($second,['number'=>'00A9'])],'csv');
    assertSameValue(2,count($read(6102)['tickets']),'multiple tickets on one lift');
    assertSameValue(4,$financial->reclamations(6101)['totalDays'],'loaded financial snapshot unchanged');
    $before=$f->rows('fm2_osticket_sync');
    $remote->records=[array_replace($second,['ticketId'=>78,'reason'=>'not a refresh','factoryNumbers'=>[]])];
    $links=$sync->linkHistory($p);
    assertSameValue([2,1,null],[$links['checked'],$links['count'],$links['next']],'only one of two numbers confirmed');
    $linked=array_column($read(6102)['tickets'],null,'number');
    assertSameValue([78,$second['reason'],null],[(int)$linked['00A8']['ticketId'],$linked['00A8']['reason'],$linked['00A9']['ticketId']],'append id without changing other fields');
    assertSameValue(0,$sync->linkHistory($p)['count'],'idempotent backfill');
    assertSameValue($before,$f->rows('fm2_osticket_sync'),'no changes to synchronization window');
    echo "PASS osTicket: history, refresh, decisions, card and financial inputs\n";
} finally {$f->close();}
