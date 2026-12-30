<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Ordered native deployment catalogue, including the manual-pilot application successors. */
final class ProductionPilotMigrationCatalogue
{
    public static function migrations(): array
    {
        return [
            1=>ProductionProcessSchemaMigration::class,
            2=>WorkforceCatalogSchemaMigration::class,
            3=>ProcessUserCapabilitiesSchemaMigration::class,
            4=>ProcessCommandCapabilitiesSchemaMigration::class,
            5=>BitrixWorkforceHistorySchemaMigration::class,
            6=>IdentityAccessSchemaMigration::class,
            7=>ChecklistTemplateSchemaMigration::class,
            8=>static fn(\mysqli $db,string $prefix):array=>InspectionPhotoContentIndexSchemaMigration::isCompleteCompatible($db,$prefix)?['applied'=>false,'schemaVersion'=>8,'tablesCreated'=>[],'tablesUpgraded'=>[]]:InspectionEvidenceSchemaMigration::apply($db,$prefix),
            9=>InspectionPlanningSchemaMigration::class,
            10=>InstallationCompletionSchemaMigration::class,
            11=>static fn(\mysqli $db,string $prefix):array=>ClassificationProvenanceSchemaMigration::apply($db,$prefix,static function():void{}),
            12=>ObjectDetailSnapshotSchemaMigration::class,
            13=>OriginalAttemptAuditSchemaMigration::class,
            14=>AssignmentOrderIdentityRegistryMigration::class,
            15=>AssignmentOrderSelectionSchemaMigration::class,
            16=>AssignmentOrderApplicationSchemaMigration::class,
            17=>InstallationCompletionDetailsSchemaMigration::class,
            18=>AssignmentOrderSelectionUnknownEmploymentSchemaMigration::class,
            19=>InspectionPhotoContentIndexSchemaMigration::class,
            20=>OtizPublicationSchemaMigration::class,
            21=>OtizEvidenceSchemaMigration::class,
            22=>PilotLegacyObjectSchemaMigration::class,
            23=>JobsSchemaMigration::class,
            24=>OtizSettlementSchemaMigration::class,
            25=>FeedbackSchemaMigration::class,
            26=>DeadlineTransferCertificateSchemaMigration::class,
            27=>BitrixOrderDocumentLinksSchemaMigration::class,
            28=>ControlEngineerAssignmentDefinitionSchemaMigration::class,
            29=>LegacyControlEngineerMigrationSchema::class,
            30=>LegacyControlEngineerImportSchemaMigration::class,
            31=>EquipmentFactsSchemaMigration::class,
            32=>ObjectDetailsEditingMigration::class,
            33=>InstallerAssignmentLookupIndexSchemaMigration::class,
            34=>InspectionPlanningObjectBoundSchemaMigration::class,
            35=>\FMonitor2\Workforce\InstallerUtilizationObservationSchemaMigration::class,
            36=>OtizSettlementV2SchemaMigration::class,
            37=>OtizSettlementV2CorrectionsSchemaMigration::class,
            38=>OtizPaymentDecisionObjectScopeSchemaMigration::class,
            39=>AssignmentOrderOriginalStartSchemaMigration::class,
            40=>EmailFirstPasswordRecoverySchemaMigration::class,
            41=>OtizPaymentControlSchemaMigration::class,
            42=>AssignmentOrderOriginalExternalNumberSchemaMigration::class,
            43=>EquipmentReclamationSchemaMigration::class,
            44=>AddressRegisterImportSchemaMigration::class,
            45=>FactoryNumberReconciliationSchemaMigration::class,
            46=>FactoryNumberRuntimeSchemaMigration::class,
            47=>AssignmentOrderSelectionHistoricalEmploymentSchemaMigration::class,
            48=>OtizDisplayProjectionSchemaMigration::class,
            49=>OsTicketSchemaMigration::class,
            50=>ControlListEventsSchemaMigration::class,
            51=>RskrHistorySchemaMigration::class,
            52=>RskrBindingSchemaMigration::class,
            53=>RoleDefinitionEventsSchemaMigration::class,
        ];
    }
}
