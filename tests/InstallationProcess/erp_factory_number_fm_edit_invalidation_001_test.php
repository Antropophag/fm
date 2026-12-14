<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/vendor/autoload.php';require dirname(__DIR__).'/Support/FactoryNumberPreviewFixture.php';
use FMonitor2\InstallationProcess\FactoryNumberMatchInvalidation as Invalidation;
use FMonitor2\InstallationProcess\ProductionFactoryNumberReconciliationFactory as Reconciliation;
use FMonitor2\InstallationProcess\ProductionObjectDetailsEditFactory as Details;
use FMonitor2\InstallationProcess\ObjectDetailsEditCommand as Command;
assertSameValue(true,class_exists(Invalidation::class),'INTENDED_RED ERP-FM-EDIT-INVALIDATION collaborator absent');
require dirname(__DIR__).'/Yii2/PreopeningFixture.php';$f=new PreopeningFixture(dirname(__DIR__,2));$db=$f->db;$p=$f->p;
$clock=static fn():string=>'2026-12-14T12:00:00Z';$id=static fn(int$n):string=>sprintf('88888888-8888-4888-8888-%012d',$n);
$snapshot=static function()use($db,$p):array{$out=[];foreach(['fm2_object_detail_edits','fm2_object_detail_edit_events','fm2_object_detail_edit_requests','fm2_factory_match_heads','fm2_factory_match_rematch']as$t)$out[$t]=$db->query("SELECT * FROM `{$p}{$t}`")->fetch_all(MYSQLI_ASSOC);return$out;};
try{
 $input=factoryFixture();$input['targets']['objects'][0]['objectId']=4512;$publisher=Reconciliation::publisher($db,$p,$clock);$scopes=[hash('sha256','one'),hash('sha256','two')];sort($scopes);
 foreach($scopes as$i=>$scope)assertSameValue('applied',$publisher->publish($scope,$id($i+1),0,$input)['status'],'scoped publication');
 // One scope has an existing leased demand, the other has no demand row at all.
 $db->query("DELETE FROM {$p}fm2_factory_match_rematch");$db->prepare("INSERT INTO {$p}fm2_factory_match_rematch(scope_key,requested_revision,completed_revision,lease_owner,lease_until_utc) VALUES(?,1,1,?,'2026-12-14 12:01:00')")->execute([$scopes[0],$id(90)]);
 $before=$snapshot();$failed=false;try{Invalidation::afterObjectChange($db,$p);}catch(Throwable){$failed=true;}assertSameValue(true,$failed,'collaborator requires owner transaction');assertSameValue($before,$snapshot(),'no standalone mutation');
 $runs=$db->query("SELECT * FROM {$p}fm2_factory_match_runs")->fetch_all(MYSQLI_ASSOC);$chunks=$db->query("SELECT * FROM {$p}fm2_factory_match_chunks")->fetch_all(MYSQLI_ASSOC);
 $owner=Details::create($db,$p,$clock);$command=new Command($id(10),4512,18,0,['floors'=>'12']);$saved=$owner->edit($command);assertSameValue('applied',$saved['status'],'existing authorized edit');
 $heads=$db->query("SELECT revision FROM {$p}fm2_factory_match_heads ORDER BY scope_key")->fetch_all(MYSQLI_NUM);assertSameValue([[2],[2]],array_map(static fn(array$r):array=>array_map('intval',$r),$heads),'every current scope invalidated once');
 $demand=$db->query("SELECT scope_key,requested_revision,completed_revision,lease_owner,lease_until_utc FROM {$p}fm2_factory_match_rematch ORDER BY scope_key")->fetch_all(MYSQLI_ASSOC);
 assertSameValue([2,2],array_map(static fn(array$r):int=>(int)$r['requested_revision'],$demand),'demand created for scope without prior correction');assertSameValue([1,0],array_map(static fn(array$r):int=>(int)$r['completed_revision'],$demand),'completion frontier retained');assertSameValue([$id(90),'2026-12-14 12:01:00.000000'],[$demand[0]['lease_owner'],$demand[0]['lease_until_utc']],'existing lease retained for CAS worker');
 assertSameValue($runs,$db->query("SELECT * FROM {$p}fm2_factory_match_runs")->fetch_all(MYSQLI_ASSOC),'no rewriting old publications');assertSameValue($chunks,$db->query("SELECT * FROM {$p}fm2_factory_match_chunks")->fetch_all(MYSQLI_ASSOC),'no rewriting old evidence');
 $after=$snapshot();assertSameValue('replayed',$owner->edit($command)['status'],'exact FM edit replay');assertSameValue($after,$snapshot(),'replay no invalidation');
 foreach([new Command($id(11),4512,18,1,['floors'=>'12']),new Command($id(12),4512,95,1,['floors'=>'13']),new Command($id(13),4512,18,0,['floors'=>'13'])]as$i=>$noChange){assertSameValue(['noop','rejected','conflict'][$i],$owner->edit($noChange)['status'],'nonmutation outcome');assertSameValue($after,$snapshot(),'nonmutation no rematch demand');}
 $db->query("CREATE TRIGGER `{$p}test_rematch_failure` BEFORE UPDATE ON `{$p}fm2_factory_match_rematch` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SYNTHETIC_REMATCH_FAILURE'");
 try{assertSameValue('failed',$owner->edit(new Command($id(14),4512,18,1,['floors'=>'13']))['status'],'invalidation failure aborts entire owner change');}finally{$db->query("DROP TRIGGER `{$p}test_rematch_failure`");}
 assertSameValue($after,$snapshot(),'details values/events/receipt/heads/demand all roll back');
 assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_factory_paid_attempts")->fetch_column(),'FM edit never attempts paid normalization');
 $db->query("DELETE FROM {$p}fm2_factory_match_heads");$db->query("DELETE FROM {$p}fm2_factory_match_rematch");assertSameValue('applied',$owner->edit(new Command($id(14),4512,18,1,['floors'=>'13']))['status'],'ordinary FM edit still works without reconciliation scopes');assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_factory_match_heads")->fetch_column(),'no phantom scopes');
 echo "ERP-FM-EDIT-INVALIDATION PASS\n";
}finally{$f->close();}
