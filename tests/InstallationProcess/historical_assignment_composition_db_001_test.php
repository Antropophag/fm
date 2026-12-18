<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__,2).'/app/AssignmentOrderOriginal/AssignmentOrderOriginalRuntime.php';
use FMonitor2\Tests\Support\SelectedOriginalFixture as F;
use FMonitor2\Tests\Support\SelectionNativeFixture as SF;
use FMonitor2\AssignmentOrderOriginal as O;
use FMonitor2\InstallationProcess as I;
$f=new F('historical_');
try {
 $db=$f->selection->db;$p=$f->prefix;
 assertSameValue('selected',$f->selection->app()->selectAssignmentOrderComposition(SF::command())->status()->value,'ordinary selection fixture');
 $original=$f->app()->submitAssignmentOrderOriginal(F::command(new O\AssignmentOrderOriginalMemoryStream(F::pdf()),'2026-09-01'));
 assertSameValue('accepted',$original->status()->value,'real stored original');
 I\AssignmentOrderSelectionUnknownEmploymentSchemaMigration::apply($db,$p);
 $before=$db->query("SELECT * FROM `{$p}fm2_assignment_order_selection_members` ORDER BY installer_tab_id")->fetch_all(MYSQLI_ASSOC);
 assertSameValue(true,I\AssignmentOrderSelectionHistoricalEmploymentSchemaMigration::apply($db,$p)['applied'],'upgrade47');
 assertSameValue($before,$db->query("SELECT * FROM `{$p}fm2_assignment_order_selection_members` ORDER BY installer_tab_id")->fetch_all(MYSQLI_ASSOC),'upgrade preserves old member facts');
 assertSameValue(false,I\AssignmentOrderSelectionHistoricalEmploymentSchemaMigration::apply($db,$p)['applied'],'idempotent upgrade47');
 $schema=$db->query("SHOW CREATE TABLE `{$p}fm2_assignment_order_selection_members`")->fetch_row()[1];
 assertSameValue(true,str_contains($schema,'fm2_aosm_ck_historical'),'historical physical constraint');
 $ref=$db->query("SELECT revision_id,pdf_sha256,document_date FROM `{$p}fm2_assignment_order_original_revisions`")->fetch_assoc();
 $proof=['installationCaseId'=>4512,'assignmentOrderId'=>81,'installerTabId'=>7001,'originalRevisionId'=>$ref['revision_id'],'originalSha256'=>$ref['pdf_sha256'],'orderDate'=>$ref['document_date']];
 $update=$db->prepare("UPDATE `{$p}fm2_assignment_order_selection_members` SET employment_status_snapshot='dismissed',employed_from_snapshot=NULL,employed_to_snapshot=NULL,employment_proof_kind='historical_order',full_snapshot_json=? WHERE assignment_order_id=81 AND installer_tab_id=7001");$update->execute([json_encode($proof,JSON_THROW_ON_ERROR)]);
 $db->query("UPDATE `{$p}fm2_workforce_catalog` SET employment_status='dismissed' WHERE installer_tab_id=7001");
 assertSameValue(true,I\MariaDbAssignmentOrderSelectionSchemaProof::read($db,$p)!==null,'global proof accepts genuine historical selection');
 $reader=O\AssignmentOrderRegisteredCompositionReaderFactory::create($db,$p);$found=$reader->find(4512,81);assertSameValue('found',$found->status->value,'public registered composition reader');assertSameValue([7001],$found->installerIds,'dismissed person preserved');
 $reference=O\AssignmentOrderOriginalApplicationReferenceFactory::create($db,$p)->readCurrent(4512,81);
 assertSameValue('found',$reference->status->value,'original reference/download source readable');
 $state=$db->query("SELECT employment_status_snapshot,employed_from_snapshot FROM `{$p}fm2_assignment_order_selection_members` WHERE assignment_order_id=81")->fetch_assoc();assertSameValue(['employment_status_snapshot'=>'dismissed','employed_from_snapshot'=>null],$state,'honest status and unknown date');
 $old=$db->query("SELECT actual_start_date,opened_at,opened_by_user_id FROM `{$p}fm2_installation_cases` WHERE id=4512")->fetch_row();assertSameValue([null,null,null],$old,'historical read does not open work');
 $bad=$proof;$bad['originalSha256']=str_repeat('f',64);$update->execute([json_encode($bad,JSON_THROW_ON_ERROR)]);assertSameValue('unavailable',$reader->find(4512,81)->status->value,'tampered backing proof rejected');assertSameValue(null,I\MariaDbAssignmentOrderSelectionSchemaProof::read($db,$p),'global proof rejects tampered evidence');$update->execute([json_encode($proof,JSON_THROW_ON_ERROR)]);
 $denied=false;try{$db->query("UPDATE `{$p}fm2_assignment_order_selection_members` SET employment_proof_kind=NULL WHERE assignment_order_id=81");}catch(mysqli_sql_exception){$denied=true;}assertSameValue(true,$denied,'DB does not accept bare dismissed NULL proof');
 assertSameValue('dismissed',$db->query("SELECT employment_status FROM `{$p}fm2_workforce_catalog` WHERE installer_tab_id=7001")->fetch_column(),'workforce not relabelled');
 echo "historical_assignment_composition_db_001_test: PASS\n";
} finally {$f->close();}
