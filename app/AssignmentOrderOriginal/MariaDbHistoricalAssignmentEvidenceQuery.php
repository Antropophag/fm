<?php
declare(strict_types=1);
namespace FMonitor2\AssignmentOrderOriginal;

/** Stored immutable original bindings; transaction ownership stays with the reader. */
final class MariaDbHistoricalAssignmentEvidenceQuery
{
    public static function query(string $prefix):string
    {
        if(preg_match('/^[A-Za-z0-9_]{0,25}$/D',$prefix)!==1)throw new \InvalidArgumentException('Invalid table prefix.');
        return "SELECT r.installation_case_id,r.assignment_order_id,r.composition_identity,r.composition_sha256,v.revision_id,v.pdf_sha256,v.document_date FROM `{$prefix}fm2_assignment_order_original_roots` r JOIN `{$prefix}fm2_assignment_order_original_revisions` v ON v.root_original_id=r.root_original_id";
    }
}
