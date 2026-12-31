<?php
declare(strict_types=1);
use FMonitor2\Otiz\{ChecklistWorkRevision, MariaDbOtizDisplayPreparation, MariaDbOtizSettlementV2Access,
    OtizAdmissionTemplate, OtizDisplayProjection};
use yii\db\Connection;
require __DIR__.'/otiz-history-matrix.php';

// Synthetic admission evidence only: no alteration of production accounts or financial commands.
function paidCases(PreopeningFixture $http): void
{
    $db=$http->db;
    $p=$http->p.'fm2_';
    $template=$db->query("SELECT t.payload_json,t.content_sha256 FROM {$p}checklist_template_snapshots t
        JOIN {$p}checklist_template_associations a ON a.template_snapshot_id=t.id WHERE a.subject_id='6101'")->fetch_assoc();
    $shares=(new OtizAdmissionTemplate($template['payload_json']))->definitions($template['content_sha256']);
    $db->begin_transaction();
    for ($i=0;$i<17;$i++) {
        $case=6101+$i;
        $object=4512+$i;
        if ($i) {
            $db->query("INSERT INTO {$p}otiz_recipient_obligations(calculation_id,object_id,employee_id,tab_number,full_name,amount_cents)
                SELECT calculation_id,$object,employee_id,tab_number,full_name,amount_cents FROM {$p}otiz_recipient_obligations WHERE object_id=4512");
            $db->query("INSERT INTO {$p}otiz_payment_allocations(payment_id,obligation_id,amount_cents)
                SELECT f.id,b.id,b.amount_cents FROM {$p}otiz_payment_facts f JOIN {$p}otiz_recipient_obligations b
                ON f.calculation_id=b.calculation_id WHERE b.object_id=$object");
        }
        $ops=$db->query("SELECT item_id,client_operation_id FROM {$p}checklist_operations
            WHERE installation_case_id=$case AND operation_type='item_completed' ORDER BY item_id")->fetch_all(MYSQLI_ASSOC);
        foreach (array_slice($ops,0,$i<7?9:8) as $op) {
            $item=(int)$op['item_id'];
            $client=$op['client_operation_id'];
            $source="case-$case-item-$item";
            $right="$object|checklist|$source|progress";
            $db->prepare("UPDATE {$p}checklist_operation_installers SET assignment_source='payroll_historical_reconstruction'
                WHERE client_operation_id=?")->execute([$client]);
            $rows=$db->query("SELECT * FROM {$p}checklist_operation_installers WHERE client_operation_id='$client' ORDER BY installer_tab_id")->fetch_all(MYSQLI_ASSOC);
            $hash=ChecklistWorkRevision::hash($case,$item,$shares[$item],$client,$client,$rows);
            $binding=['classification'=>'OWNER_AUTHORIZED_PAYROLL_ATTRIBUTION_RECONSTRUCTION','rightKey'=>$right,'sourceRevisionAfter'=>$hash];
            $db->prepare("UPDATE {$p}checklist_operations SET payload_json=JSON_SET(payload_json,'$.payrollAttributionCorrection',JSON_EXTRACT(?,'$'))
                WHERE client_operation_id=?")->execute([json_encode($binding,JSON_THROW_ON_ERROR),$client]);
            if (!$i) {
                $db->prepare("UPDATE {$p}otiz_entitlement_claims SET source_revision=? WHERE source_id=?")->execute([$hash,$source]);
            } else {
                $db->prepare("INSERT INTO {$p}otiz_entitlement_claims(calculation_id,object_id,source_kind,source_id,source_revision,entitlement_kind,recognition_date,gross_cents)
                    SELECT calculation_id,?,source_kind,?,?,entitlement_kind,recognition_date,gross_cents FROM {$p}otiz_entitlement_claims WHERE source_id=?")
                    ->execute([$object,$source,$hash,"case-6101-item-$item"]);
                $db->prepare("INSERT INTO {$p}otiz_entitlement_frontiers(right_key,claimed_cents,updated_at)
                    SELECT ?,claimed_cents,updated_at FROM {$p}otiz_entitlement_frontiers WHERE right_key=?")
                    ->execute([$right,"4512|checklist|case-6101-item-$item|progress"]);
            }
        }
    }
    $db->query("UPDATE {$p}checklist_revisions SET history_version=1 WHERE installation_case_id BETWEEN 6101 AND 6117");
    $db->commit();
}

function paidSpeed(Connection $db,InspectionFixture $fixture,int $depth,string $root,array $names,OtizDisplayProjection $projection):void
{
    $http=$fixture->http;
    paidCases($http);
    $ids=range(4512,4754);
    $expected=fullSnapshot($db,$http->p,$ids);
    assertSameValue(243,count(array_filter($expected,static fn($r)=>$r['decision']==='allow')),'fully proven cases');
    $preparation=new MariaDbOtizDisplayPreparation($db,$http->p);
    assertSameValue(243,$preparation->run($projection),'all cases published');
    $all=$projection->read($ids);
    $ordinary=array_filter($all,static fn($entry)=>!isset($entry['paid']));
    assertSameValue(226,count($ordinary),'17 reconstructed cases');
    $access=new MariaDbOtizSettlementV2Access($db,$http->p);
    $times=[];
    for ($i=0;$i<=100;$i++) {
        foreach ($i%2?['live','previous']:['previous','live'] as $mode) {
            $entries=$mode==='live'?$all:$ordinary;
            $projection->publish(static function()use($entries){yield from $entries;});
            $start=hrtime(true);
            $actual=$access->displayAdmissions($ids);
            $times[$mode][]=(hrtime(true)-$start)/1e6;
            assertSameValue(true,$expected===$actual,'all decisions and fields');
        }
    }
    foreach ($times as $mode=>$values) {
        $first=array_shift($values);sort($values);
        printf("depth=%d %s first=%.2f median=%.2f p95=%.2f ms\n",$depth,$mode,$first,($values[49]+$values[50])/2,$values[94]);
    }
}
foreach ([9,99] as $depth) runHistoryMatrix($depth,paidSpeed(...));
