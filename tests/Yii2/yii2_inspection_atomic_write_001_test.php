<?php
declare(strict_types=1);

use FMonitor2\InspectionEvidence\MariaDbYiiChecklist;
use FMonitor2\InstallationProcess\InspectionHistoryAppendSchemaMigration as Append;
use FMonitor2\InstallationProcess\InspectionHistoryVersionSchemaMigration as History;

require dirname(__DIR__).'/bootstrap.php';
require __DIR__.'/InspectionFixture.php';

if (($argv[1]??null)==='photo-worker') {
    $object=(int)$argv[2];
    $db=new class(getenv('FMONITOR_DB_HOST'),getenv('FMONITOR_DB_USER'),getenv('FMONITOR_DB_PASSWORD'),
        getenv('FMONITOR_DB_NAME'),(int)getenv('FMONITOR_DB_PORT')) extends mysqli {
        public bool $failCommit;

        public function commit(int $flags=0,?string $name=null):bool
        {
            $gate=$this->prepare('SELECT GET_LOCK(?,10)');
            $gate->execute([getenv('PHOTO_GATE')]);
            assertSameValue(1,(int)$gate->get_result()->fetch_column(),'commit gate');
            if ($this->failCommit) throw new RuntimeException('forced photo rollback');
            return parent::commit($flags,$name);
        }
    };
    $db->failCommit=$object===4512;
    $p=getenv('FMONITOR_PROCESS_TABLE_PREFIX');
    $writer=new MariaDbYiiChecklist($db,$p,$p,getenv('FMONITOR_ARTIFACT_STORAGE_ROOT'),date(DATE_ATOM));
    $bytes=InspectionFixture::png(79);
    $command=InspectionFixture::operation($object);
    unset($command['itemId'],$command['installerTabIds']);
    $command['type']='photo_uploaded';
    $command+=['mime'=>'image/png','size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'originalName'=>'shared.png'];
    try {
        $result=$writer->accept($object,73,$command,$bytes);
        assertSameValue([4514,'accepted'],[$object,$result['status']],'second case commits');
    } catch (RuntimeException $e) {
        assertSameValue([4512,'forced photo rollback'],[$object,$e->getMessage()],'first case rolls back');
    }
    exit(0);
}

$fixture = new InspectionFixture(dirname(__DIR__,2));
$http = $fixture->http;
$db = $http->db;
$p = $http->p;
$schema = $http->database;
$account = "'{$http->dmlUser}'@'%'";
$owner = 'atomic_'.bin2hex(random_bytes(6));
$definer = "'$owner'@'localhost'";
$name = $p.'fm2_append_inspection';
$revision = $p.'fm2_checklist_revisions';
$previous = getenv('FMONITOR_INSPECTION_WRITE_MODE');
try {
    $fixture->open();
    $csrf = InspectionFixture::csrf($fixture->page());
    $state = static fn()=>[
        $http->rows('fm2_checklist_revisions'), $http->rows('fm2_checklist_operations'),
        $http->rows('fm2_checklist_operation_installers'), $http->rows('fm2_checklist_photos'),
    ];
    $mode = ['FMONITOR_INSPECTION_WRITE_MODE'=>'atomic'];
    $http->start($mode,null,true);
    $op = InspectionFixture::operation(1,0,28);
    $before = $state();
    // Direct INSERT would still work. Missing CALL must not silently select it.
    InspectionFixture::result($fixture->send($op,$csrf),503,'retryable');
    assertSameValue($before,$state(),'no fallback on missing routine');
    History::apply($db,$p);
    $db->query("CREATE USER $definer ACCOUNT LOCK");
    $db->query("GRANT SELECT ON `$schema`.{$p}fm2_installation_cases TO $definer");
    $db->query("GRANT SELECT, INSERT(installation_case_id,revision_no,updated_at), UPDATE(revision_no,updated_at,history_version) ON `$schema`.$revision TO $definer");
    foreach (['operations','operation_installers'] as $suffix) {
        $db->query("GRANT INSERT ON `$schema`.{$p}fm2_checklist_$suffix TO $definer");
    }
    $db->query(Append::definition($p,$owner));
    $db->query("GRANT EXECUTE ON PROCEDURE `$schema`.$name TO $definer,$account");
    $db->query("REVOKE INSERT,UPDATE,DELETE ON `$schema`.* FROM $account");
    $db->query("GRANT INSERT,UPDATE(revoked_at) ON `$schema`.{$p}fm2_checklist_photos TO $account");
    $http->start($mode,null,true);
    $accept = static function(array $command,?string $bytes=null)use($fixture,$csrf,$state):void {
        $result=InspectionFixture::result($fixture->send($command,$csrf,bytes:$bytes),200,'accepted');
        assertSameValue($command['baseRevision']+1,$result['revision'],'single revision');
        $saved=$state();
        InspectionFixture::result($fixture->send($command,$csrf,bytes:$bytes),200,'duplicate');
        assertSameValue($saved,$state(),'exact replay');
    };
    $accept($op);
    [, $events, $crew]=$state();
    $event=$events[0];
    $audit=json_decode($event['payload_json'],true,512,JSON_THROW_ON_ERROR);
    assertSameValue([$op['deviceTime'],$op['deviceInstallationId'],'73','0','1'],
        [$event['device_time'],$event['device_installation_id'],$event['actor_user_id'],$event['base_revision'],$event['accepted_revision']],
        'original device, actor and revisions');
    assertSameValue(73,$audit['assignedControlEngineerUserIdAtReceipt'],'assigned engineer at receipt');
    assertSameValue($op['deviceInstallationId'],json_decode($audit['normalizedPayload'],true,512,JSON_THROW_ON_ERROR)['deviceInstallationId'],'normalized audit');
    assertSameValue(['7001','7002'],array_column($crew,'installer_tab_id'),'normalized crew');
    assertSameValue(['completion','completion'],array_column($crew,'assignment_source'),'completion source');
    $db->query("UPDATE `$revision` SET history_version=10");
    $change=InspectionFixture::operation(2,1,28);
    $change['type']='item_installers_changed';
    $change['installerTabIds']=[7001];
    $accept($change);
    $version=static fn()=>(int)$db->query("SELECT history_version FROM `$revision`")->fetch_column();
    assertSameValue(12,$version(),'Yii correction');
    $env=$http->environment();
    $native=new mysqli($env['FMONITOR_DB_HOST'],$http->dmlUser,$http->dmlPassword,$schema,(int)$env['FMONITOR_DB_PORT']);
    $native->set_charset('utf8mb4');
    putenv('FMONITOR_INSPECTION_WRITE_MODE=atomic');
    $ownerPath=new MariaDbYiiChecklist($native,$p,$p,$http->artifacts,date(DATE_ATOM));
    $other=InspectionFixture::operation(3,2,28);
    $other['type']='item_installers_changed';
    $other['installerTabIds']=[7002];
    foreach (['accepted','duplicate'] as $status) {
        assertSameValue($status,$ownerPath->accept(4512,73,$other)['status'],'mysqli correction');
        assertSameValue(14,$version(),'mysqli only bumps once');
    }
    $native->close();
    $corrections=$db->query("SELECT installer_tab_id,assignment_source FROM {$p}fm2_checklist_operation_installers WHERE assignment_source='correction' ORDER BY client_operation_id")->fetch_all();
    assertSameValue([['7001','correction'],['7002','correction']],$corrections,'both adapters preserve correction provenance');
    $bytes=InspectionFixture::png(17);
    $photo=array_replace(InspectionFixture::operation(4,3),['type'=>'photo_uploaded','mime'=>'image/png',
        'size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'originalName'=>'fixture.png']);
    unset($photo['itemId'],$photo['installerTabIds']);
    $before=$state();
    $db->query("REVOKE EXECUTE ON PROCEDURE `$schema`.$name FROM $account");
    InspectionFixture::result($fixture->send($photo,$csrf,bytes:$bytes),503,'retryable');
    assertSameValue($before,$state(),'photo row rolled back');
    assertSameValue(false,is_file($env['FMONITOR_ARTIFACT_STORAGE_ROOT'].'/checklist/'.$photo['sha256'].'.bin'),'no orphan file');
    $db->query("GRANT EXECUTE ON PROCEDURE `$schema`.$name TO $account");
    $accept($photo,$bytes);
    $revoke=InspectionFixture::operation(5,4);
    unset($revoke['itemId'],$revoke['installerTabIds']);
    $revoke+=['photoId'=>(int)$http->rows('fm2_checklist_photos')[0]['id'],'reason'=>'Замена'];
    $revoke['type']='photo_revoked';
    $before=$state();
    $db->query("REVOKE INSERT ON `$schema`.{$p}fm2_checklist_operations FROM $definer");
    InspectionFixture::result($fixture->send($revoke,$csrf),503,'retryable');
    assertSameValue($before,$state(),'routine rollback also restores photo');
    $db->query("GRANT INSERT ON `$schema`.{$p}fm2_checklist_operations TO $definer");
    $accept($revoke);
    $undo=InspectionFixture::operation(6,5,28);
    unset($undo['installerTabIds']);
    $undo['type']='completion_retracted';
    $undo['originalClientOperationId']=$op['clientOperationId'];
    $undo['reason']='Исправление';
    $accept($undo);
    assertSameValue(17,$version(),'photo, revoke and retraction');
    foreach (range(28,36) as $item) $accept(InspectionFixture::operation($item,$item-22,$item));
    $photo['clientOperationId']=InspectionFixture::operation(37)['clientOperationId'];
    $photo['baseRevision']=15;
    $accept($photo,$bytes);
    $section=InspectionFixture::operation(38,16);
    unset($section['itemId'],$section['installerTabIds']);
    $section['type']='section_completed';
    $accept($section);
    assertSameValue(46,$version(),'all nine completions and section');
    $case=$http->rows('fm2_installation_cases')[0];
    $case['id']=6103;
    $case['legacy_installation_object_id']=4514;
    $http->insert($p.'fm2_installation_cases',$case);
    $association=$http->rows('fm2_checklist_template_associations')[0];
    unset($association['id']);
    $association['subject_id']='6103';
    $http->insert($p.'fm2_checklist_template_associations',$association);
    $workers=[];
    try {
        // Before the fix both writers reach commit. With serialization the second waits
        // for the shared content lock instead, until the creator has finished rollback.
        foreach ([4512,4514] as $object) {
            $gate=$owner.'_'.$object;
            assertSameValue(1,(int)$db->query("SELECT GET_LOCK('$gate',0)")->fetch_column(),'hold commit gate');
            $worker=proc_open([PHP_BINARY,__FILE__,'photo-worker',(string)$object],[],$pipes,null,
                $env+$mode+['PHOTO_GATE'=>$gate]);
            if (!is_resource($worker)) throw new TestFailure('photo worker failed to start');
            $workers[$gate]=$worker;
            $deadline=microtime(true)+5;
            do {
                $waiting=(int)$db->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST
                    WHERE DB=DATABASE() AND USER='{$http->dmlUser}' AND STATE='User lock'")->fetch_column();
                if ($waiting===count($workers)) break;
                usleep(10000);
            } while (microtime(true)<$deadline);
            assertSameValue(count($workers),$waiting,'both uploads in flight before rollback');
        }
        foreach ($workers as $gate=>$worker) {
            $db->query("SELECT RELEASE_LOCK('$gate')");
            $exit=proc_close($worker);
            unset($workers[$gate]);
            assertSameValue(0,$exit,'photo worker '.$gate);
        }
    } finally {
        foreach ($workers as $gate=>$worker) {
            $db->query("SELECT RELEASE_LOCK('$gate')");
            proc_terminate($worker);
            proc_close($worker);
        }
    }
    $shared=InspectionFixture::png(79);
    $sha=hash('sha256',$shared);
    assertSameValue([['6103']],$db->query("SELECT installation_case_id FROM {$p}fm2_checklist_photos WHERE sha256='$sha'")->fetch_all(),'only second case committed');
    $path=$env['FMONITOR_ARTIFACT_STORAGE_ROOT'].'/checklist/'.$sha.'.bin';
    assertSameValue(true,is_file($path),'creator rollback preserves concurrent upload');
    assertSameValue($shared,file_get_contents($path),'shared photo content intact');
    echo "PASS atomic HTTP and mysqli inspection writes, replay, denied and concurrent photo rollback\n";
} finally {
    putenv($previous===false?'FMONITOR_INSPECTION_WRITE_MODE':'FMONITOR_INSPECTION_WRITE_MODE='.$previous);
    $db->query("DROP USER IF EXISTS $definer");
    $fixture->close();
}
