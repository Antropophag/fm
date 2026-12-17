<?php
declare(strict_types=1);
namespace FMonitor2\AssignmentOrderOriginal;

/** A signed order is evidence of assignment, not a personnel eligibility grant. */
final class AssignmentOrderHistoricalEmploymentProof
{
    public static function valid(array $member,array $header,array $originals):bool
    {
        try {
            if(($member['employment_proof_kind']??null)!=='historical_order'
                || !in_array($member['employment_status_snapshot'],['employed','dismissed'],true))return false;
            $proof=json_decode((string)($member['full_snapshot_json']??''),true,512,JSON_THROW_ON_ERROR);
            $keys=['installationCaseId','assignmentOrderId','installerTabId','originalRevisionId','originalSha256','orderDate'];
            if(!is_array($proof)||array_keys($proof)!==$keys)return false;
            foreach(['installationCaseId'=>'installation_case_id','assignmentOrderId'=>'assignment_order_id']as$key=>$column)
                if(!is_int($proof[$key])||$proof[$key]<1||(string)$proof[$key]!== (string)$header[$column])return false;
            if(!is_int($proof['installerTabId'])||$proof['installerTabId']<1||(string)$proof['installerTabId']!==(string)$member['installer_tab_id']
                || (string)$member['assignment_order_id']!==(string)$header['assignment_order_id']
                ||!is_string($proof['originalRevisionId'])||!AssignmentOrderOriginalCommandShape::validId($proof['originalRevisionId'])
                ||!is_string($proof['originalSha256'])||preg_match('/^[0-9a-f]{64}$/D',$proof['originalSha256'])!==1
                ||!is_string($proof['orderDate'])||!AssignmentOrderOriginalDataScalar::date($proof['orderDate'])
                ||$proof['orderDate']>$header['selection_date'])return false;
            foreach(['employed_from_snapshot','employed_to_snapshot']as$key)
                if($member[$key]!==null&&!AssignmentOrderOriginalDataScalar::date($member[$key]))return false;
            if($member['employed_from_snapshot']!==null&&$member['employed_to_snapshot']!==null
                &&$member['employed_from_snapshot']>$member['employed_to_snapshot'])return false;
            $matches=0;
            foreach($originals as$original){
                if((string)$original['installation_case_id']!==(string)$proof['installationCaseId']
                    ||(string)$original['assignment_order_id']!==(string)$proof['assignmentOrderId']
                    ||$original['revision_id']!==$proof['originalRevisionId'])continue;
                if($original['composition_identity']!==$header['composition_identity']
                    ||$original['composition_sha256']!==$header['composition_sha256']
                    ||$original['pdf_sha256']!==$proof['originalSha256']||$original['document_date']!==$proof['orderDate'])return false;
                ++$matches;
            }
            return $matches===1;
        }catch(\Throwable){return false;}
    }
    public static function needed(array $members):bool
    {foreach($members as$member)if(($member['employment_proof_kind']??null)==='historical_order')return true;return false;}
}
