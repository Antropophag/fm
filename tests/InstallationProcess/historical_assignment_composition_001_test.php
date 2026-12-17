<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__,2).'/app/AssignmentOrderOriginal/AssignmentOrderOriginalRuntime.php';
use FMonitor2\AssignmentOrderOriginal\AssignmentOrderRegisteredSelectionComposition as Reader;
use FMonitor2\InstallationProcess\AssignmentOrderSelectionSchemaComposition as SchemaProof;

// HISTORICAL-ASSIGNMENT-COMPOSITION-001: same snapshot at reader and readiness boundaries.
function fixtureHistorical():array {
 $identity='composition-81-v1';$hash=hash('sha256',json_encode(['caseId'=>4512,'compositionIdentity'=>$identity,'engineerUserId'=>73,'installers'=>[7001],'orderId'=>81],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
 $registry=['assignment_order_id'=>'81','installation_case_id'=>'4512','order_version'=>'1','source_kind'=>'selection','allocated_at_utc'=>'2026-12-17 12:00:00.000000'];
 $header=['assignment_order_id'=>'81','installation_case_id'=>'4512','order_version'=>'1','selection_revision'=>'1','mode'=>'new_order','previous_selection_order_id'=>null,'replaces_selection_order_id'=>null,'control_engineer_user_id'=>'73','control_engineer_fio_snapshot'=>'Инженер Исходный','control_engineer_position_snapshot'=>'Инженер строительного контроля','composition_identity'=>$identity,'composition_sha256'=>$hash,'selection_date'=>'2026-12-17','selected_at_utc'=>'2026-12-17 12:00:00.000000','selected_by_user_id'=>'18'];
 $proof=['installationCaseId'=>4512,'assignmentOrderId'=>81,'installerTabId'=>7001,'originalRevisionId'=>'revision-'.str_repeat('a',32),'originalSha256'=>str_repeat('b',64),'orderDate'=>'2026-10-08'];
 $member=['assignment_order_id'=>'81','installer_tab_id'=>'7001','fio_snapshot'=>'Исторический Монтажник','position_snapshot'=>'Монтажник','employment_status_snapshot'=>'dismissed','employed_from_snapshot'=>null,'employed_to_snapshot'=>null,'workforce_source_snapshot'=>'one_c_zup_via_bitrix','workforce_source_updated_at_snapshot'=>'2026-12-17T11:00:00Z','employment_proof_kind'=>'historical_order','authority_system_snapshot'=>'1c_zup','delivery_system_snapshot'=>'bitrix24','delivery_person_id_snapshot'=>'10932','reconciliation_state_snapshot'=>'delivered','full_snapshot_json'=>json_encode($proof,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)];
 $original=['installation_case_id'=>'4512','assignment_order_id'=>'81','composition_identity'=>$identity,'composition_sha256'=>$hash,'revision_id'=>$proof['originalRevisionId'],'pdf_sha256'=>$proof['originalSha256'],'document_date'=>$proof['orderDate']];
 return[$registry,$header,$member,[$original],$proof];
}
function acceptHistorical(array $fixture):void {[$registry,$header,$member,$originals]=$fixture;$before=serialize($fixture);$found=Reader::read($registry,$header,[$member],4512,81,1,$originals);assertSameValue('found',$found->status->value,'original download composition read');assertSameValue([7001],$found->installerIds,'historical member retained');$proof=SchemaProof::prove([$header],[$member],[$registry],$originals);assertSameValue([7001],$proof[81]['installerIds'],'global readiness accepts same historical fact');assertSameValue($before,serialize($fixture),'read does not mutate status or dates');}
function rejectHistorical(array $fixture,string $label):void {[$registry,$header,$member,$originals]=$fixture;foreach(['reader','schema']as$boundary){$rejected=false;try{if($boundary==='reader')Reader::read($registry,$header,[$member],4512,81,1,$originals);else SchemaProof::prove([$header],[$member],[$registry],$originals);}catch(Throwable){$rejected=true;}assertSameValue(true,$rejected,$label.' '.$boundary);}}
$passed=0;$failed=0;
function histCase(string $name,callable $test):void{global$passed,$failed;try{$test();$passed++;echo"PASS $name\n";}catch(Throwable$e){$failed++;echo"FAIL $name: ".$e->getMessage()."\n";}}
histCase('dismissed with signed original and unknown employment dates',fn()=>acceptHistorical(fixtureHistorical()));
histCase('retained old revision survives later original correction',function(){ $f=fixtureHistorical();$later=$f[3][0];$later['revision_id']='revision-'.str_repeat('c',32);$later['pdf_sha256']=str_repeat('d',64);$later['document_date']='2026-10-09';$f[3][]=$later;acceptHistorical($f); });
histCase('currently employed historical participant',function(){ $f=fixtureHistorical();$f[2]['employment_status_snapshot']='employed';acceptHistorical($f); });
foreach(['installationCaseId'=>4513,'assignmentOrderId'=>82,'installerTabId'=>7002,'originalRevisionId'=>'revision-'.str_repeat('e',32),'originalSha256'=>str_repeat('f',64),'orderDate'=>'2026-10-09']as$key=>$value)histCase('wrong proof '.$key,function()use($key,$value){$f=fixtureHistorical();$f[4][$key]=$value;$f[2]['full_snapshot_json']=json_encode($f[4],JSON_THROW_ON_ERROR);rejectHistorical($f,'binding mismatch');});
foreach(['installation_case_id'=>'4513','assignment_order_id'=>'82','composition_identity'=>'composition-82-v1','composition_sha256'=>str_repeat('f',64),'revision_id'=>'revision-'.str_repeat('e',32),'pdf_sha256'=>str_repeat('f',64),'document_date'=>'2026-10-09']as$key=>$value)histCase('wrong original '.$key,function()use($key,$value){$f=fixtureHistorical();$f[3][0][$key]=$value;rejectHistorical($f,'original mismatch');});
histCase('missing original fails closed',function(){$f=fixtureHistorical();$f[3]=[];rejectHistorical($f,'missing evidence');});
histCase('ambiguous backing revision fails closed',function(){$f=fixtureHistorical();$f[3][]=$f[3][0];rejectHistorical($f,'duplicate evidence');});
histCase('malformed historical payload fails closed',function(){$f=fixtureHistorical();$f[2]['full_snapshot_json']='{"partial":true}';rejectHistorical($f,'bad payload');});
histCase('dismissed without explicit historical proof fails',function(){$f=fixtureHistorical();$f[2]['employment_proof_kind']='full_current';rejectHistorical($f,'no historical kind');});
histCase('unknown employment not silently accepted',function(){$f=fixtureHistorical();$f[2]['employment_status_snapshot']='unknown';rejectHistorical($f,'unknown status');});
histCase('ordinary known-period employed composition unchanged',function(){$f=fixtureHistorical();$f[2]['employment_status_snapshot']='employed';$f[2]['employment_proof_kind']=null;$f[2]['employed_from_snapshot']='2026-01-01';$f[2]['full_snapshot_json']=null;$f[3]=[];acceptHistorical($f);});
histCase('ordinary known-period dismissed still rejected',function(){$f=fixtureHistorical();$f[2]['employment_proof_kind']=null;$f[2]['employed_from_snapshot']='2026-01-01';$f[2]['full_snapshot_json']=null;$f[3]=[];rejectHistorical($f,'native admission unchanged');});
echo"$passed passed, $failed failed\n";exit($failed?1:0);
