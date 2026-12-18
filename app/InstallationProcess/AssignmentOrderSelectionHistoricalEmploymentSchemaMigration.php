<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Historical signed orders prove assignment, never current employment. */
final class AssignmentOrderSelectionHistoricalEmploymentSchemaMigration
{
    private const EMPLOYED = "employment_status_snapshot='employed' OR (employment_status_snapshot='dismissed' AND employment_proof_kind IS NOT NULL AND employment_proof_kind='historical_order' AND full_snapshot_json IS NOT NULL AND JSON_VALID(full_snapshot_json))";
    private const UNKNOWN = "employed_from_snapshot IS NOT NULL OR (employment_proof_kind='full_current' AND authority_system_snapshot='1c_zup' AND delivery_system_snapshot='bitrix24' AND delivery_person_id_snapshot BETWEEN 1 AND 9223372036854775807 AND reconciliation_state_snapshot='delivered' AND JSON_VALID(full_snapshot_json)) OR (employment_proof_kind='historical_order' AND full_snapshot_json IS NOT NULL AND JSON_VALID(full_snapshot_json))";
    public static function apply(\mysqli $db, string $prefix=''): array
    {
        self::prefix($prefix);
        if (self::isReady($db,$prefix)) return ['applied'=>false,'schemaVersion'=>47];
        if (!AssignmentOrderSelectionUnknownEmploymentSchemaMigration::isReady($db,$prefix)) throw new \RuntimeException('Historical assignment predecessor unavailable.');
        $table=$prefix.'fm2_assignment_order_selection_members';
        $db->query("ALTER TABLE `{$table}` DROP CONSTRAINT `{$prefix}fm2_aosm_ck_employed`, DROP CONSTRAINT `{$prefix}fm2_aosm_ck_unknown`, ADD CONSTRAINT `{$prefix}fm2_aosm_ck_employed` CHECK (".self::EMPLOYED."), ADD CONSTRAINT `{$prefix}fm2_aosm_ck_unknown` CHECK (".self::UNKNOWN."), ADD CONSTRAINT `{$prefix}fm2_aosm_ck_historical` CHECK (employment_proof_kind IS NULL OR employment_proof_kind<>'historical_order' OR (full_snapshot_json IS NOT NULL AND JSON_VALID(full_snapshot_json)))");
        self::assertCompatible($db,$prefix);
        return ['applied'=>true,'schemaVersion'=>47];
    }
    public static function isReady(\mysqli $db,string $prefix=''):bool
    {
        self::prefix($prefix);
        try {
            $rows=MariaDbAssignmentOrderSelectionSchemaSql::rows($db,'SELECT CONSTRAINT_NAME FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME=?',[$prefix.'fm2_assignment_order_selection_members',$prefix.'fm2_aosm_ck_historical']);
            if(count($rows)!==1)return false;
            $collation=MariaDbAssignmentOrderIdentityRegistryCatalog::collation($db);
            return $collation!==null && MariaDbAssignmentOrderSelectionSchemaCatalog::shape($db,self::definition($prefix,$collation),$collation)!==null;
        } catch(\Throwable) {return false;}
    }
    public static function assertCompatible(\mysqli $db,string $prefix=''):void
    {if(!self::isReady($db,$prefix))throw new \RuntimeException('Historical assignment schema unavailable.');}
    public static function definition(string $prefix,string $collation):array
    {
        $table=AssignmentOrderSelectionUnknownEmploymentSchemaMigration::definition($prefix,$collation);
        foreach($table['checks'] as &$check){
            if($check['name']===$prefix.'fm2_aosm_ck_employed')$check['expression']=self::EMPLOYED;
            if($check['name']===$prefix.'fm2_aosm_ck_unknown')$check['expression']=self::UNKNOWN;
        }unset($check);
        $table['checks'][]=['name'=>$prefix.'fm2_aosm_ck_historical','expression'=>"employment_proof_kind IS NULL OR employment_proof_kind<>'historical_order' OR (full_snapshot_json IS NOT NULL AND JSON_VALID(full_snapshot_json))"];
        return $table;
    }
    private static function prefix(string $prefix):void
    {if(preg_match('/^[A-Za-z0-9_]{0,25}$/D',$prefix)!==1)throw new \InvalidArgumentException('Invalid selection table prefix.');}
}
