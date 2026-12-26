<?php
declare(strict_types=1);
namespace FMonitor2\AssignmentOrderOriginal;

/** A restored number describes one signed revision; it is not an upload or a start date. */
final class MariaDbRestoredOrderNumber
{
    public static function expression(string $prefix, string $revision): string
    {
        if (!preg_match('/^[A-Za-z0-9_]{0,25}$/D', $prefix) || !preg_match('/^[a-z][a-z_]*$/D', $revision)) {
            throw new \InvalidArgumentException('Invalid order number query.');
        }
        // Missing, ambiguous or mismatched evidence must never supply a number.
        return "(SELECT CASE WHEN COUNT(*)=1 THEN MAX(JSON_UNQUOTE(JSON_EXTRACT(evn.payload_json,'$.externalDocumentNumber'))) END
            FROM `{$prefix}fm2_assignment_order_original_roots` nr
            JOIN `{$prefix}fm2_assignment_order_applications` na ON na.installation_case_id=nr.installation_case_id
                AND na.assignment_order_id=nr.assignment_order_id
            JOIN `{$prefix}fm2_process_events` evn ON evn.installation_case_id=nr.installation_case_id
                AND BINARY evn.event_type='order_external_number_restored'
            WHERE nr.root_original_id={$revision}.root_original_id
              AND na.original_revision_id={$revision}.revision_id AND na.document_date={$revision}.document_date
              AND BINARY JSON_UNQUOTE(JSON_EXTRACT(evn.payload_json,'$.installationCaseId'))=CAST(nr.installation_case_id AS CHAR)
              AND BINARY JSON_UNQUOTE(JSON_EXTRACT(evn.payload_json,'$.applicationId'))=CAST(na.application_id AS CHAR)
              AND BINARY JSON_UNQUOTE(JSON_EXTRACT(evn.payload_json,'$.assignmentOrderId'))=CAST(nr.assignment_order_id AS CHAR)
              AND BINARY JSON_UNQUOTE(JSON_EXTRACT(evn.payload_json,'$.objectId'))=CAST(na.object_id AS CHAR)
              AND BINARY JSON_UNQUOTE(JSON_EXTRACT(evn.payload_json,'$.originalRevisionId'))={$revision}.revision_id
              AND BINARY JSON_UNQUOTE(JSON_EXTRACT(evn.payload_json,'$.pdfSha256'))={$revision}.pdf_sha256
              AND BINARY JSON_UNQUOTE(JSON_EXTRACT(evn.payload_json,'$.documentDate'))=CAST({$revision}.document_date AS CHAR)
              AND BINARY JSON_UNQUOTE(JSON_EXTRACT(evn.payload_json,'$.sourceSha256')) REGEXP '^[0-9a-f]{64}$'
              AND JSON_TYPE(JSON_EXTRACT(evn.payload_json,'$.externalDocumentNumber'))='STRING'
              AND BINARY JSON_UNQUOTE(JSON_EXTRACT(evn.payload_json,'$.externalDocumentNumber')) REGEXP '^[0-9]{1,12}-Р$')";
    }
}
