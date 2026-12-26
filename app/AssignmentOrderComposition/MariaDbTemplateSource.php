<?php
declare(strict_types=1);
namespace FMonitor2\AssignmentOrderComposition;
use FMonitor2\AssignmentOrderOriginal as O;
use FMonitor2\InstallationProcess as I;
require_once dirname(__DIR__).'/AssignmentOrderOriginal/AssignmentOrderOriginalRuntime.php';

/** Reads immutable composition and current object data within the owner's transaction. */
final readonly class MariaDbTemplateSource
{
    public function __construct(private MariaDbSelectionSql $sql) {}
    public function load(int $case,int $order):?array
    {
        $s=$this->sql;$config=$s->rows('SELECT DATABASE() name,@@character_set_connection charset');
        if(count($config)!==1||!is_string($config[0]['name'])||$config[0]['name']===''||$config[0]['charset']!=='utf8mb4')throw new \RuntimeException();
        $cases=$s->rows('SELECT id,legacy_installation_object_id FROM '.$s->table('fm2_installation_cases').' WHERE id=?',[$case]);if($cases===[])return null;if(count($cases)!==1)throw new \RuntimeException();
        $r=$s->rows('SELECT * FROM '.$s->table('fm2_assignment_order_identities').' WHERE assignment_order_id=?',[$order]);
        if($r===[]) {
            foreach(['fm2_assignment_order_selections'=>'assignment_order_id','fm2_assignment_orders'=>'id'] as $table=>$key)if($s->rows('SELECT '.$key.' FROM '.$s->table($table).' WHERE '.$key.'=?',[$order])!==[])throw new \RuntimeException();
            return null;
        }
        if(count($r)!==1||MariaDbSelectionSql::number($r[0]['assignment_order_id'])!==$order)throw new \RuntimeException();$registry=$r[0];
        if(MariaDbSelectionSql::number($registry['installation_case_id'])!==$case)return null;
        if($registry['source_kind']!=='selection')throw new \RuntimeException();$version=MariaDbSelectionSql::number($registry['order_version'],1,65535);
        $h=$s->rows('SELECT * FROM '.$s->table('fm2_assignment_order_selections').' WHERE assignment_order_id=?',[$order]);
        if(count($h)!==1||$s->rows('SELECT id FROM '.$s->table('fm2_assignment_orders').' WHERE id=?',[$order])!==[])throw new \RuntimeException();$header=$h[0];
        if(MariaDbSelectionSql::number($header['assignment_order_id'])!==$order||MariaDbSelectionSql::number($header['installation_case_id'])!==$case||MariaDbSelectionSql::number($header['order_version'],1,65535)!==$version)throw new \RuntimeException();
        $members=$s->rows('SELECT * FROM '.$s->table('fm2_assignment_order_selection_members').' WHERE assignment_order_id=? ORDER BY installer_tab_id',[$order]);
        O\MariaDbRegisteredCompositionQuery::readSelection(
            new O\AssignmentOrderOriginalSql($s->db, $s->prefix), $registry, $header, $members, $case, $order, $version
        );
        return ['objectId'=>MariaDbSelectionSql::number($cases[0]['legacy_installation_object_id']),'header'=>$header,'members'=>$members,'version'=>$version];
    }
    public function input(array $source,string $date):array
    {
        $object=(new I\MariaDbLegacyInstallationObject($this->sql->db,$this->sql->prefix))->getInstallationObjectSnapshot($source['objectId']);
        unset($object['normativePeriodDays']);
        foreach(['address','entrance','objectRegistrationNumber'] as $key)if(!is_string($object[$key]??null)||!SelectionScalar::text($object[$key],500))throw new \RuntimeException();
        foreach(['plannedStartDate','plannedFinishDate'] as $key)if($object[$key]!==null&&(!is_string($object[$key])||!SelectionScalar::date($object[$key])))throw new \RuntimeException();
        $norm=I\ContractNormPersistenceFactory::reader($this->sql->db,$this->sql->prefix)->find($source['objectId']);
        if($norm!==null)$object['normativePeriodDays']=$norm['days'];
        $h=$source['header'];$members=array_map(static fn($m)=>['tabId'=>MariaDbSelectionSql::number($m['installer_tab_id']),'fullName'=>$m['fio_snapshot'],'position'=>$m['position_snapshot']],$source['members']);
        return ['assignmentOrderId'=>MariaDbSelectionSql::number($h['assignment_order_id']),'assignmentOrderVersion'=>$source['version'],'assignmentOrderDate'=>$date,'organizationType'=>count($members)===1?'individual':'brigade','installationObjectSnapshot'=>$object,'installers'=>$members,
            'controlEngineer'=>['userId'=>MariaDbSelectionSql::number($h['control_engineer_user_id']),'fullName'=>$h['control_engineer_fio_snapshot'],'position'=>$h['control_engineer_position_snapshot']],
            'previousAssignmentOrder'=>$this->previousAssignmentOrder(MariaDbSelectionSql::number($h['installation_case_id']),$source['version'],MariaDbSelectionSql::number($h['assignment_order_id']))];
    }

    private function previousAssignmentOrder(int $caseId,int $currentVersion,int $currentOrderId):?array
    {
        $s=$this->sql;
        $roots=$s->rows("SELECT i.assignment_order_id,i.order_version,i.source_kind,r.root_original_id,r.current_revision_id FROM ".$s->table('fm2_assignment_order_identities')." i JOIN ".$s->table('fm2_assignment_order_original_roots')." r ON r.installation_case_id=i.installation_case_id AND r.assignment_order_id=i.assignment_order_id WHERE i.installation_case_id=? AND i.order_version<? AND i.assignment_order_id<>? AND i.source_kind IN ('legacy_order','selection') ORDER BY i.order_version DESC LIMIT 1",[$caseId,$currentVersion,$currentOrderId]);
        if($roots===[])return null;
        if(count($roots)!==1||MariaDbSelectionSql::number($roots[0]['assignment_order_id'])===$currentOrderId||MariaDbSelectionSql::number($roots[0]['order_version'],1,65535)>=$currentVersion||!in_array($roots[0]['source_kind'],['legacy_order','selection'],true)||!is_string($roots[0]['root_original_id'])||$roots[0]['root_original_id']===''||!is_string($roots[0]['current_revision_id'])||$roots[0]['current_revision_id']==='')throw new \RuntimeException();
        $restored=O\MariaDbRestoredOrderNumber::expression($s->prefix,'v');
        $rows=$s->rows("SELECT v.document_date,COALESCE(s.external_document_number,{$restored}) external_document_number FROM ".$s->table('fm2_assignment_order_original_revisions').' v LEFT JOIN '.$s->table('fm2_assignment_order_original_starts').' s ON s.request_id=v.request_id AND s.installation_case_id=? AND s.assignment_order_id=? WHERE v.revision_id=? AND v.root_original_id=?',[$caseId,$roots[0]['assignment_order_id'],$roots[0]['current_revision_id'],$roots[0]['root_original_id']]);
        if(count($rows)!==1)throw new \RuntimeException();
        $row=$rows[0];
        return ['assignmentOrderId'=>MariaDbSelectionSql::number($roots[0]['assignment_order_id']),'externalDocumentNumber'=>$row['external_document_number'],'documentDate'=>$row['document_date']];
    }
}
