<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/Yii2/PreopeningFixture.php';

use FMonitor2\InstallationProcess\ObjectDetailsEditCommand;
use FMonitor2\InstallationProcess\ProductionObjectDetailsEditFactory;

$f=null;try{
 $f=new PreopeningFixture(dirname(__DIR__,2));$p=$f->p;
 if(getenv('FMONITOR_FIXTURE_REACHABILITY')==='object-details-mariadb-fixture'){assertSameValue(1,(int)$f->db->query("SELECT COUNT(*) FROM {$p}fm2_installation_cases WHERE legacy_installation_object_id=4512")->fetch_column(),'case fixture');assertSameValue(1,(int)$f->db->query("SELECT COUNT(*) FROM {$p}fm2_pilot_users WHERE user_id=18 AND status=1")->fetch_column(),'actor fixture');echo"FIXTURE_REACHABLE: object-details-mariadb-fixture\n";exit(0);}
 assertSameValue(true,class_exists(ProductionObjectDetailsEditFactory::class),'INTENDED_RED OBJECT-DETAILS-EDITING-001 production owner factory exists');
 $owner=ProductionObjectDetailsEditFactory::create($f->db,$p,static fn():string=>'2026-09-21T15:42:00Z');
 $edit=static fn(string$id,int$actor,int$revision,array$patch)=>new ObjectDetailsEditCommand($id,4512,$actor,$revision,$patch);
 $details=FMonitor2\InstallationProcess\MariaDbEffectiveObjectDetails::create($f->db,$p,$p);
 $snapshot=json_decode($f->db->query("SELECT payload_json FROM {$p}fm2_pilot_object_details WHERE object_id=4512")->fetch_column(),true,flags:JSON_THROW_ON_ERROR);
 $snapshot['contract']=['number'=>'ПЗЛД-000013-25'];
 $bytes=json_encode($snapshot,JSON_THROW_ON_ERROR);
 $seed=$f->db->prepare("UPDATE {$p}fm2_pilot_object_details SET payload_json=?,content_sha256=? WHERE object_id=4512");
 $seed->execute([$bytes,hash('sha256',$bytes)]);
 assertSameValue('ПЗЛД-000013-25',$details->read(4512)['contractNumber']['value'],'contract independent of norm');
 $first=$owner->edit($edit('22222222-2222-4222-8222-222222222221',18,0,['zavnumber'=>'00123-А','floors'=>'12','pitmaterial'=>'9']));
 assertSameValue(['applied',1],[$first['status'],$first['revision']],'A7 atomic multi-field winner');
 assertSameValue(1,(int)$f->db->query("SELECT COUNT(*) FROM {$p}fm2_object_detail_edit_events")->fetch_column(),'one grouped event');
 $event=json_decode((string)$f->db->query("SELECT changes_json FROM {$p}fm2_object_detail_edit_events")->fetch_column(),true,flags:JSON_THROW_ON_ERROR);
 assertSameValue(['zavnumber','floors','pitmaterial'],array_column($event,'field'),'event has complete ordered diff');
 assertSameValue('replayed',$owner->edit($edit('22222222-2222-4222-8222-222222222221',18,0,['zavnumber'=>'00123-А','floors'=>'12','pitmaterial'=>'9']))['status'],'A6 exact replay');
 assertSameValue('conflict',$owner->edit($edit('22222222-2222-4222-8222-222222222221',18,1,['floors'=>'13']))['status'],'request content conflict');
 assertSameValue('conflict',$owner->edit($edit('22222222-2222-4222-8222-222222222222',18,0,['floors'=>'13']))['status'],'stale revision');
 assertSameValue('noop',$owner->edit($edit('22222222-2222-4222-8222-222222222223',18,1,['floors'=>'12']))['status'],'normalized no-op');
 $firstEventBytes=(string)$f->db->query("SELECT changes_json FROM {$p}fm2_object_detail_edit_events WHERE revision=1")->fetch_column();
 $second=$owner->edit($edit('22222222-2222-4222-8222-222222222224',18,1,['floors'=>'13','contractNumber'=>'ПЗЛД-000016-25']));assertSameValue(['applied',2],[$second['status'],$second['revision']],'second correction');
 $edited=$details->read(4512)['contractNumber'];
 assertSameValue(['ПЗЛД-000016-25','manual'],[$edited['value'],$edited['source']],'contract correction takes precedence');
 $changes=json_decode($f->db->query("SELECT changes_json FROM {$p}fm2_object_detail_edit_events WHERE object_id=4512 AND revision=2")->fetch_column(),true,flags:JSON_THROW_ON_ERROR);
 $contract=array_column($changes,null,'field')['contractNumber'];
 assertSameValue(['ПЗЛД-000013-25','ПЗЛД-000016-25'],[$contract['old']['value'],$contract['new']['value']],'contract change history');
 assertSameValue($bytes,$f->db->query("SELECT payload_json FROM {$p}fm2_pilot_object_details WHERE object_id=4512")->fetch_column(),'original contract snapshot untouched');
 assertSameValue($firstEventBytes,(string)$f->db->query("SELECT changes_json FROM {$p}fm2_object_detail_edit_events WHERE revision=1")->fetch_column(),'first event immutable after second edit');
 assertSameValue([2,2],[(int)$f->db->query("SELECT COUNT(*) FROM {$p}fm2_object_detail_edit_events")->fetch_column(),(int)$f->db->query("SELECT COUNT(*) FROM {$p}fm2_object_detail_edit_requests")->fetch_column()],'accepted request and event counts');
 $f->db->query("DELETE rp FROM {$p}fm2_pilot_role_permissions rp JOIN {$p}fm2_pilot_roles r ON r.role_id=rp.role_id WHERE BINARY r.code='fkr_operator' AND BINARY rp.permission='objects.details.edit'");$replayDenied=$owner->edit($edit('22222222-2222-4222-8222-222222222221',18,0,['zavnumber'=>'00123-А','floors'=>'12','pitmaterial'=>'9']));assertSameValue(['rejected','authorization_denied'],[$replayDenied['status'],$replayDenied['reasonCode']],'revoked permission denies replay');FMonitor2\InstallationProcess\ObjectDetailsEditPermissionProvisioning::apply($f->db,$p);
 $race=sys_get_temp_dir().'/fm222-race-'.bin2hex(random_bytes(5));mkdir($race,0700);$processes=[];foreach([14,15]as$floor){$pipes=[];$processes[$floor]=[$process=proc_open([PHP_BINARY,dirname(__DIR__).'/Support/object_details_edit_race_worker.php',$f->database,$p,(string)$floor,$race.'/ready-'.$floor,$race.'/release',$race.'/result-'.$floor],[0=>['file','/dev/null','r'],1=>['file',$race.'/out-'.$floor,'w'],2=>['file',$race.'/err-'.$floor,'w']],$pipes,dirname(__DIR__,2)),$pipes];if(!is_resource($process))throw new TestFailure('SETUP_FAILURE race worker');}while(count(glob($race.'/ready-*')?:[])<2)usleep(1000);touch($race.'/release');$raceResults=[];foreach($processes as$floor=>[$process,$pipes]){assertSameValue(0,proc_close($process),'race worker '.$floor);$raceResults[]=json_decode((string)file_get_contents($race.'/result-'.$floor),true,flags:JSON_THROW_ON_ERROR);}sort($raceResults);assertSameValue([['applied',null],['conflict','object_details_changed']],$raceResults,'A6 simultaneous two-connection one winner');assertSameValue([3,3],[(int)$f->db->query("SELECT COUNT(*) FROM {$p}fm2_object_detail_edit_events")->fetch_column(),(int)$f->db->query("SELECT COUNT(*) FROM {$p}fm2_object_detail_edit_requests")->fetch_column()],'race loser writes no accepted facts');foreach(glob($race.'/*')?:[]as$file)unlink($file);rmdir($race);
 foreach([[95,['address'=>'Denied']], [18,['address'=>'Allowed','shaftBp'=>'11500']]]as$i=>$case){[$actor,$patch]=$case;$before=$f->facts();$result=$owner->edit($edit(sprintf('22222222-2222-4222-8222-%012d',300+$i),$actor,1,$patch));assertSameValue(in_array($result['status'],['rejected','invalid'],true),true,'A3/A5 denial');assertSameValue($before,$f->facts(),'denial writes no facts');}
 $f->db->query("UPDATE {$p}fm2_pilot_users SET status=0 WHERE user_id=18");assertSameValue('rejected',$owner->edit(new ObjectDetailsEditCommand('22222222-2222-4222-8222-000000000401',4512,18,3,['floors'=>'16']))['status'],'inactive actor denied');$f->db->query("UPDATE {$p}fm2_pilot_users SET status=1 WHERE user_id=18");
 $f->db->query("DELETE rp FROM {$p}fm2_pilot_role_permissions rp JOIN {$p}fm2_pilot_roles r ON r.role_id=rp.role_id WHERE BINARY r.code='fkr_operator' AND BINARY rp.permission='objects.read'");assertSameValue('rejected',$owner->edit(new ObjectDetailsEditCommand('22222222-2222-4222-8222-000000000402',4512,18,3,['floors'=>'16']))['status'],'missing exact read denied');$f->db->query("INSERT INTO {$p}fm2_pilot_role_permissions(role_id,permission) SELECT role_id,'objects.read' FROM {$p}fm2_pilot_roles WHERE BINARY code='fkr_operator'");
 assertSameValue(['rejected','authorization_denied'],array_values($owner->edit(new ObjectDetailsEditCommand('22222222-2222-4222-8222-000000000403',999999,18,0,['floors'=>'16']))),'unknown object indistinguishable authorization denial');
 $f->db->query("CREATE TRIGGER {$p}object_edit_fault BEFORE INSERT ON {$p}fm2_object_detail_edit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fault'");try{$before=$f->facts();assertSameValue('failed',$owner->edit($edit('22222222-2222-4222-8222-222222222399',18,3,['floors'=>'16']))['status'],'A7 persistence failure');assertSameValue($before,$f->facts(),'override and event rollback');}finally{$f->db->query("DROP TRIGGER {$p}object_edit_fault");}
 echo "PASS: OBJECT-DETAILS-EDITING-001 MariaDB authorization replay atomic history\n";
}finally{if($f instanceof PreopeningFixture)$f->close();}
