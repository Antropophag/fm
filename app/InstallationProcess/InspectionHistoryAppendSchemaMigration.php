<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

/** Optional routine definition for native checklist writers. The installer owns
 * provisioning the locked, least-privileged local definer and EXECUTE grants. */
final class InspectionHistoryAppendSchemaMigration
{
    public static function definition(string $prefix, string $owner): string
    {
        return self::routine($prefix, $owner, false);
    }

    public static function importDefinition(string $prefix, string $owner): string
    {
        return self::routine($prefix, $owner, true);
    }

    private static function routine(string $prefix, string $owner, bool $import): string
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($prefix);
        if (!preg_match('/\A[a-zA-Z0-9_]{1,80}\z/', $owner)) {
            throw new \InvalidArgumentException('Invalid inspection routine owner.');
        }
        // Fixed at installation. No CALL parameter can switch profiles.
        $name = $import ? 'fm2_import_inspection' : 'fm2_append_inspection';
        $isImport = $import ? 'TRUE' : 'FALSE';
        return <<<SQL
            CREATE DEFINER='$owner'@'localhost' PROCEDURE `{$prefix}{$name}`(
                IN p_case BIGINT UNSIGNED, IN p_id CHAR(36), IN p_device CHAR(36), IN p_type VARCHAR(40),
                IN p_section TINYINT UNSIGNED, IN p_item SMALLINT UNSIGNED, IN p_actor BIGINT UNSIGNED,
                IN p_time VARCHAR(40), IN p_received VARCHAR(40), IN p_base BIGINT UNSIGNED,
                IN p_next BIGINT UNSIGNED, IN p_payload TEXT, IN p_template BIGINT UNSIGNED,
                IN p_version VARCHAR(80), IN p_digest CHAR(64), IN p_rows LONGTEXT
            ) SQL SECURITY DEFINER MODIFIES SQL DATA
            BEGIN
                DECLARE current_revision BIGINT UNSIGNED DEFAULT NULL;
                DECLARE case_count INT;
                DECLARE declared_ids LONGTEXT;
                DECLARE snapshot_path VARCHAR(32);
                DECLARE n INT UNSIGNED;
                DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
                DECLARE EXIT HANDLER FOR SQLWARNING BEGIN ROLLBACK; SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_VALUE_INVALID'; END;

                IF @@in_transaction=0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_TRANSACTION_REQUIRED';
                END IF;
                IF p_type IS NULL OR BINARY p_type NOT IN
                    ('item_completed','item_installers_changed','completion_retracted','photo_uploaded','photo_revoked','section_completed')
                    OR COALESCE(JSON_VALID(p_payload),0)=0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_OPERATION_INVALID';
                END IF;
                -- PHP keeps the last duplicate key, MariaDB reads the first.
                -- Native audit field names are literal, never escaped aliases.
                IF JSON_TYPE(p_payload)='OBJECT' AND (
                    JSON_LENGTH(p_payload)<>JSON_LENGTH(JSON_KEYS(p_payload))
                    OR LOCATE(CHAR(92),JSON_KEYS(p_payload))<>0
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_OPERATION_INVALID';
                END IF;
                IF NOT (JSON_TYPE(p_rows) <=> 'ARRAY') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_ASSIGNMENTS_INVALID';
                END IF;
                SET n=JSON_LENGTH(p_rows);
                SET declared_ids=JSON_EXTRACT(p_payload,'$.installerTabIds');
                IF $isImport THEN
                    IF NOT (p_actor <=> 0) OR NOT (BINARY p_device <=> '179a5587-9321-434f-af05-62784591da33')
                        OR p_type NOT IN ('item_completed','completion_retracted') OR p_item IS NULL
                        OR n<>0 OR declared_ids IS NOT NULL
                        OR NOT (BINARY JSON_VALUE(p_payload,'$.source') <=> 'legacy_fmonitor')
                        OR NOT (BINARY JSON_VALUE(p_payload,'$.sourceOccurredAt') <=> BINARY p_time)
                        OR COALESCE(JSON_VALUE(p_payload,'$.sourceObjectId'),0)<=0
                        OR COALESCE(JSON_VALUE(p_payload,'$.sourceEventId'),0)<=0
                        OR (p_type='completion_retracted' AND JSON_VALUE(p_payload,'$.originalClientOperationId') IS NULL) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_OPERATION_INVALID';
                    END IF;
                ELSEIF COALESCE(p_actor,0)=0 OR JSON_CONTAINS_PATH(p_payload,'one','$.source','$.sourceEventId','$.sourceObjectId','$.sourceOccurredAt') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_OPERATION_INVALID';
                ELSEIF p_type IN ('item_completed','item_installers_changed') THEN
                    IF p_item IS NULL OR n=0 OR NOT (JSON_TYPE(declared_ids) <=> 'ARRAY')
                        OR NOT (JSON_LENGTH(declared_ids) <=> n) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_ASSIGNMENTS_INVALID';
                    END IF;
                ELSEIF n<>0 OR declared_ids IS NOT NULL THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_ASSIGNMENTS_INVALID';
                END IF;

                -- Normal writers already hold the revision. Serialize initialization
                -- on the case only when the row is absent, as in the existing writer.
                IF NOT EXISTS (SELECT 1 FROM `{$prefix}fm2_checklist_revisions` WHERE installation_case_id=p_case) THEN
                    IF NOT EXISTS (SELECT 1 FROM `{$prefix}fm2_installation_cases` WHERE id=p_case FOR UPDATE) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_CASE_MISSING';
                    END IF;
                    IF NOT EXISTS (SELECT 1 FROM `{$prefix}fm2_checklist_revisions` WHERE installation_case_id=p_case FOR UPDATE) THEN
                        INSERT INTO `{$prefix}fm2_checklist_revisions` (installation_case_id,revision_no,updated_at)
                            VALUES (p_case,0,p_received);
                    END IF;
                ELSE
                    -- A subquery inside IF takes a shared lock in MariaDB. Use a
                    -- consistent read: import already locks case before revision.
                    SELECT COUNT(*) INTO case_count FROM `{$prefix}fm2_installation_cases` WHERE id=p_case;
                    IF case_count <> 1 THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_CASE_MISSING';
                    END IF;
                END IF;
                SELECT revision_no INTO current_revision FROM `{$prefix}fm2_checklist_revisions`
                    WHERE installation_case_id=p_case FOR UPDATE;
                IF current_revision IS NULL OR p_base IS NULL OR p_base>current_revision
                    OR NOT (p_next <=> current_revision+1) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_REVISION_CONFLICT';
                END IF;

                INSERT INTO `{$prefix}fm2_checklist_operations` (installation_case_id,client_operation_id,
                    device_installation_id,operation_type,section_id,item_id,actor_user_id,device_time,
                    server_received_at,base_revision,accepted_revision,payload_json,template_snapshot_id,
                    template_snapshot_version,template_content_sha256)
                VALUES (p_case,p_id,p_device,p_type,p_section,p_item,p_actor,p_time,p_received,p_base,
                    p_next,p_payload,p_template,p_version,p_digest);

                FOR r IN (SELECT * FROM JSON_TABLE(p_rows,'$[*]' COLUMNS (
                    pos FOR ORDINALITY, tab BIGINT UNSIGNED PATH '$[0]' ERROR ON EMPTY ERROR ON ERROR,
                    fio VARCHAR(300) PATH '$[1]', job VARCHAR(300) PATH '$[2]', employment VARCHAR(40) PATH '$[3]',
                    dismissal VARCHAR(40) PATH '$[4]', observed VARCHAR(40) PATH '$[5]')) AS items) DO
                    SET snapshot_path=CONCAT('$[',r.pos-1,']');
                    -- Check original types: JSON_TABLE can coerce objects to SQL NULL
                    -- and scalars to strings, silently changing a nullable snapshot.
                    IF COALESCE(r.tab,0)=0 OR JSON_LENGTH(p_rows,snapshot_path)<>6
                        OR JSON_TYPE(JSON_EXTRACT(p_rows,snapshot_path))<>'ARRAY'
                        OR JSON_TYPE(JSON_EXTRACT(p_rows,CONCAT(snapshot_path,'[0]'))) NOT IN ('INTEGER','STRING')
                        OR JSON_TYPE(JSON_EXTRACT(p_rows,CONCAT(snapshot_path,'[1]')))<>'STRING'
                        OR JSON_TYPE(JSON_EXTRACT(p_rows,CONCAT(snapshot_path,'[2]')))<>'STRING'
                        OR JSON_TYPE(JSON_EXTRACT(p_rows,CONCAT(snapshot_path,'[3]')))<>'STRING'
                        OR JSON_TYPE(JSON_EXTRACT(p_rows,CONCAT(snapshot_path,'[4]'))) NOT IN ('NULL','STRING')
                        OR JSON_TYPE(JSON_EXTRACT(p_rows,CONCAT(snapshot_path,'[5]')))<>'STRING'
                        OR NOT (CAST(r.tab AS BINARY) <=> BINARY JSON_VALUE(declared_ids,snapshot_path)) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_ASSIGNMENTS_INVALID';
                    END IF;
                    INSERT INTO `{$prefix}fm2_checklist_operation_installers` (client_operation_id,installer_tab_id,
                        fio_snapshot,position_snapshot,employment_status_snapshot,dismissal_effective_at_snapshot,
                        workforce_source_updated_at_snapshot,assignment_source)
                    VALUES (p_id,r.tab,r.fio,r.job,r.employment,r.dismissal,r.observed,
                        IF(p_type='item_completed','completion','correction'));
                END FOR;

                UPDATE `{$prefix}fm2_checklist_revisions` SET revision_no=p_next, updated_at=p_received,
                    history_version=CASE WHEN history_version IS NULL OR history_version>18446744073709551615-n-1
                        THEN NULL ELSE history_version+n+1 END
                    WHERE installation_case_id=p_case;
                IF ROW_COUNT()<>1 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INSPECTION_REVISION_CONFLICT';
                END IF;
            END
            SQL;
    }
}
