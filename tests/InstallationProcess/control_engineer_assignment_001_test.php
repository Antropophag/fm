<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/PreopeningFixture.php';
use FMonitor2\InstallationProcess\{ControlEngineerAssignmentClock,ControlEngineerAssignmentCommand,MariaDbControlEngineerAssignmentReader,ProductionControlEngineerAssignmentFactory};

final class FixedAssignmentClock implements ControlEngineerAssignmentClock
{
    public int $calls=0;
    public function now():string{$this->calls++;return '2026-09-15T09:30:00Z';}
}
$f=null;
try {
    $f=new PreopeningFixture(dirname(__DIR__,2));$p=$f->p;
    $clock=new FixedAssignmentClock();$owner=ProductionControlEngineerAssignmentFactory::create($f->db,$p,$clock);
    $f->insert($p.'fm2_pilot_role_permissions',['role_id'=>1,'permission'=>'control_engineer.assign']);
    $reader=new MariaDbControlEngineerAssignmentReader($f->db,$p);$facts=$f->facts();
    assertSameValue(['found',73,'standalone'],[$reader->read(4512)['status'],$reader->read(4512)['engineer']['userId'],$reader->read(4512)['provenance']],'historical assignment preserved');
    foreach([18,95] as $actor){
        $command=new ControlEngineerAssignmentCommand('52525252-0001-4525-8525-000000000001',4512,73,1,$actor);
        assertSameValue(['status'=>'rejected','reasonCode'=>'assignment_order_required','assignment'=>null],$owner->assign($command),'direct writer permanently disabled including old permission');
        assertSameValue($facts,$f->facts(),'denial leaves all facts untouched');
    }
    assertSameValue(0,$clock->calls,'disabled writer does not allocate time or write');
    foreach([['bad',4512,73,0,18],['52525252-0001-4525-8525-000000000099',4512,0,0,18],['52525252-0001-4525-8525-000000000099',4512,73,-1,18]] as $args){$thrown=false;try{new ControlEngineerAssignmentCommand(...$args);}catch(InvalidArgumentException){$thrown=true;}assertSameValue(true,$thrown,'typed compatibility boundary validates malformed input');}
    $table=$p.'fm2_control_engineer_assignments';
    $f->db->query("UPDATE $table SET previous_engineer_user_id=74");assertSameValue('unavailable',$reader->read(4512)['status'],'old corrupt lineage still fails closed');$f->db->query("UPDATE $table SET previous_engineer_user_id=NULL");
    $f->db->query("ALTER TABLE $table DROP INDEX uq_control_request");try{assertSameValue('unavailable',$reader->read(4512)['status'],'old schema drift fails closed');}finally{$f->db->query("ALTER TABLE $table ADD UNIQUE KEY uq_control_request(request_id)");}
    assertSameValue($facts,$f->facts(),'historical fixture restored byte-equivalent');
    $f->db->query("DELETE FROM $table");assertSameValue('missing',$reader->read(4512)['status'],'missing assignment never invents engineer');
    echo "PASS control engineer historical reader and retired writer\n";
} finally {if($f)$f->close();}
