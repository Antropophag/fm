<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

/**
 * Direct writes by the shared web and scheduled jobs account. Checklist history
 * and its import use separate routine grants. The legacy mirror is read-only.
 * Excludes provisioning, migrations, initial loads, maintenance and backfills,
 * demo, restore and training commands. Trigger-owned writes are not caller DML.
 */
final class InspectionRuntimeGrantsSchemaMigration
{
    /** @return array<string, non-empty-list<string>> */
    public static function tables(string $prefix, string $legacyPrefix): array
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($prefix);
        IdentityAccessDefinitionSchemaMigration::assertPrefix($legacyPrefix);

        return [
            // Authentication, invitations, recovery and user administration.
            $prefix.'fm2_pilot_auth_attempts' => ['INSERT', 'DELETE'],
            $prefix.'fm2_pilot_auth_credentials' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_pilot_users' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_pilot_invitations' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_pilot_user_roles' => ['INSERT', 'DELETE'],
            $prefix.'fm2_pilot_user_role_events' => ['INSERT'],
            $prefix.'fm2_pilot_role_definition_events' => ['INSERT'],
            $prefix.'fm2_pilot_user_status_events' => ['INSERT'],
            $prefix.'fm2_password_events' => ['INSERT'],
            $prefix.'fm2_password_recovery_attempts' => ['INSERT'],
            $prefix.'fm2_password_recovery_requests' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_legacy_identity_links' => ['INSERT'],
            $prefix.'fm2_legacy_identity_link_events' => ['INSERT'],

            // Case transitions, order preparation, selection and signed originals.
            $prefix.'fm2_installation_cases' => ['UPDATE(process_state,actual_start_date,opened_at,opened_by_user_id,updated_at,lock_version)'],
            $prefix.'fm2_process_events' => ['INSERT'],
            $prefix.'fm2_assignment_orders' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_order_installers' => ['INSERT'],
            $prefix.'fm2_order_artifacts' => ['INSERT'],
            $prefix.'fm2_assignment_order_identities' => ['INSERT'],
            $prefix.'fm2_assignment_order_selections' => ['INSERT'],
            $prefix.'fm2_assignment_order_selection_members' => ['INSERT'],
            $prefix.'fm2_assignment_order_selection_requests' => ['INSERT'],
            $prefix.'fm2_assignment_order_selection_events' => ['INSERT'],
            $prefix.'fm2_assignment_order_selection_audits' => ['INSERT'],
            $prefix.'fm2_assignment_order_original_roots' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_assignment_order_original_revisions' => ['INSERT'],
            $prefix.'fm2_assignment_order_original_requests' => ['INSERT'],
            $prefix.'fm2_assignment_order_original_events' => ['INSERT'],
            $prefix.'fm2_assignment_order_original_audits' => ['INSERT'],
            $prefix.'fm2_assignment_order_original_starts' => ['INSERT'],
            $prefix.'fm2_assignment_order_applications' => ['INSERT'],
            $prefix.'fm2_assignment_application_attempts' => ['INSERT'],

            // Inspections, completion and deadline evidence.
            $prefix.'fm2_checklist_template_associations' => ['INSERT'],
            $prefix.'fm2_checklist_photos' => ['INSERT', 'UPDATE(revoked_at)'],
            $prefix.'fm2_pilot_inspection_schedules' => ['INSERT'],
            $prefix.'fm2_pilot_inspection_schedule_events' => ['INSERT'],
            $prefix.'fm2_control_list_events' => ['INSERT'],
            $prefix.'fm2_pilot_completion_facts' => ['INSERT'],
            $prefix.'fm2_pilot_completion_fact_corrections' => ['INSERT'],
            $prefix.'fm2_deadline_certificate_roots' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_deadline_certificate_revisions' => ['INSERT'],
            $prefix.'fm2_deadline_certificate_operations' => ['INSERT'],
            $prefix.'fm2_deadline_certificate_pdf_chunks' => ['INSERT'],
            $prefix.'fm2_equipment_reclamations' => ['INSERT'],
            $prefix.'fm2_osticket_decisions' => ['INSERT'],

            // Object edits, factory number matching, projections and notifications.
            $prefix.'fm2_object_detail_edits' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_object_detail_edit_events' => ['INSERT'],
            $prefix.'fm2_object_detail_edit_requests' => ['INSERT'],
            $prefix.'fm2_factory_number_link_reservations' => ['INSERT', 'DELETE'],
            $prefix.'fm2_factory_number_link_receipts' => ['INSERT'],
            $prefix.'fm2_factory_number_link_events' => ['INSERT'],
            $prefix.'fm2_factory_daily_attempts' => ['INSERT'],
            $prefix.'fm2_factory_daily_state' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_factory_address_current' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_factory_address_events' => ['INSERT'],
            $prefix.'fm2_factory_house_cache' => ['INSERT'],
            $prefix.'fm2_factory_match_chunks' => ['INSERT'],
            $prefix.'fm2_factory_match_heads' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_factory_match_receipts' => ['INSERT'],
            $prefix.'fm2_factory_match_rematch' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_factory_match_runs' => ['INSERT'],
            $prefix.'fm2_factory_projection_houses' => ['INSERT'],
            $prefix.'fm2_factory_projection_meta' => ['INSERT'],
            $prefix.'fm2_factory_projection_rows' => ['INSERT'],
            $prefix.'fm2_factory_notification_states' => ['INSERT', 'UPDATE'],

            // Queue, outbox, periodic synchronizations and observations.
            $prefix.'fm2_jobs' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_job_events' => ['INSERT'],
            $prefix.'fm2_scheduler_slots' => ['INSERT'],
            $prefix.'fm2_worker_heartbeats' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_outbox_intents' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_outbox_attempt_events' => ['INSERT'],
            $prefix.'fm2_bitrix_order_document_links' => ['INSERT', 'UPDATE', 'DELETE'],
            $prefix.'fm2_workforce_catalog' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_workforce_observations' => ['INSERT'],
            $prefix.'fm2_workforce_sync_metadata' => ['UPDATE'],
            $prefix.'fm2_workforce_sync_runs' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_installer_utilization_observations' => ['INSERT'],
            $prefix.'fm2_installer_utilization_members' => ['INSERT'],
            $prefix.'fm2_equipment_fact_current' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_equipment_fact_diagnostics' => ['INSERT'],
            $prefix.'fm2_equipment_fact_history' => ['INSERT'],
            $prefix.'fm2_equipment_fact_runs' => ['INSERT'],
            $prefix.'fm2_equipment_fact_sync_metadata' => ['UPDATE'],
            $prefix.'fm2_osticket_numbers' => ['INSERT'],
            $prefix.'fm2_osticket_versions' => ['INSERT'],
            $prefix.'fm2_osticket_sync' => ['INSERT', 'UPDATE'],
            // Scheduled --sync also appends binding events. Keep the metadata
            // privilege from the previous profile so upgrade needs one GRANT.
            $prefix.'fm2_rskr_batches' => ['INSERT'],
            $prefix.'fm2_rskr_observations' => ['INSERT'],
            $prefix.'fm2_rskr_binding_events' => ['REFERENCES', 'INSERT'],

            // Evidence decisions, OTIZ snapshots, settlement and payments.
            $prefix.'fm2_migration_quarantine_decisions' => ['INSERT'],
            $prefix.'fm2_migrated_evidence_decisions' => ['INSERT'],
            $prefix.'fm2_migrated_evidence_decision_state' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_pilot_otiz_snapshots' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_pilot_otiz_snapshot_objects' => ['INSERT'],
            $prefix.'fm2_pilot_otiz_snapshot_allocations' => ['INSERT'],
            $prefix.'fm2_pilot_otiz_snapshot_issues' => ['INSERT'],
            $prefix.'fm2_pilot_otiz_payment_closures' => ['INSERT'],
            $prefix.'fm2_pilot_otiz_events' => ['INSERT'],
            $prefix.'fm2_otiz_publications' => ['INSERT'],
            $prefix.'fm2_otiz_settlement_locks' => ['INSERT'],
            $prefix.'fm2_otiz_settlement_operations' => ['INSERT'],
            $prefix.'fm2_otiz_admission_events' => ['INSERT'],
            $prefix.'fm2_otiz_admission_inputs' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_otiz_calculation_revisions' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_otiz_deductions' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_otiz_entitlement_claims' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_otiz_entitlement_frontiers' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_otiz_object_payment_hold_events' => ['INSERT'],
            $prefix.'fm2_otiz_payment_allocations' => ['INSERT'],
            $prefix.'fm2_otiz_payment_decisions' => ['INSERT', 'UPDATE'],
            $prefix.'fm2_otiz_payment_facts' => ['INSERT'],
            $prefix.'fm2_otiz_payment_reversals' => ['INSERT'],
            $prefix.'fm2_otiz_recipient_obligations' => ['INSERT'],
            $prefix.'fm2_otiz_v2_events' => ['INSERT'],
            $prefix.'fm2_otiz_v2_operations' => ['INSERT'],
        ];
    }
}
