<?php

declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

final class MariaDbLegacyInstallationObject
{
    public function __construct(
        private readonly \mysqli $connection,
        private readonly string $tablePrefix = '',
        private readonly ?string $processTablePrefix = null,
    ) {
        MariaDbSchemaInspector::validateTablePrefix($this->tablePrefix);
        MariaDbSchemaInspector::validateTablePrefix($this->processTablePrefix??$this->tablePrefix);
    }

    /** @return array{address: string, entrance: string, objectRegistrationNumber: string, plannedStartDate: ?string, plannedFinishDate: ?string, ptoActDate: ?string} */
    public function getInstallationObjectSnapshot(int $installationObjectId): array
    {
        return $this->snapshot($installationObjectId, false);
    }

    public function getCurrentOrderSnapshot(int $installationObjectId): array
    {
        return $this->snapshot($installationObjectId, true);
    }

    private function snapshot(int $installationObjectId, bool $currentOrder): array
    {
        $nativePrefix=$this->processTablePrefix??$this->tablePrefix;
        $details = 'm.ordadr_address,m.entrance,m.regnumber';
        $join = '';
        if ($currentOrder) {
            $details = MariaDbEffectiveObjectDetails::sqlValue('address', 'm.ordadr_address').' AS ordadr_address,'
                . MariaDbEffectiveObjectDetails::sqlValue('entrance', 'm.entrance').' AS entrance,'
                . MariaDbEffectiveObjectDetails::sqlValue('regnumber', 'm.regnumber').' AS regnumber';
            $join = " LEFT JOIN `{$nativePrefix}fm2_object_detail_edits` e ON e.object_id=m.id";
        }
        $actualStart=MariaDbSchemaInspector::tableExists($this->connection,$nativePrefix.'fm2_installation_cases')
            ?",(SELECT c.actual_start_date FROM `{$nativePrefix}fm2_installation_cases` c WHERE c.legacy_installation_object_id=m.id ORDER BY c.id DESC LIMIT 1) actual_start_date"
            :",NULL actual_start_date";
        $statement = $this->connection->prepare(
            'SELECT m.id,'.$details.',m.workdatestart,m.workdateendadjusted,m.plan_finish_date,m.ptoactdate '.$actualStart
            . " FROM `{$this->tablePrefix}fm_maintable` m{$join} WHERE m.id=? LIMIT 1",
        );
        $statement->bind_param('i', $installationObjectId);
        $statement->execute();
        $row = $statement->get_result()->fetch_assoc();
        if ($row === null) {
            throw new \RuntimeException('Legacy installation object not found.');
        }

        $contractStart=self::plannedDate($row['workdatestart']);$contractFinish=self::plannedDate($row['plan_finish_date']);$actualStartDate=self::plannedDate($row['actual_start_date']);
        try{$norm=ContractNormPersistenceFactory::reader($this->connection,$nativePrefix)->find($installationObjectId);}catch(\RuntimeException $error){if($error->getMessage()!=='CONTRACT_NORM_UNAVAILABLE'||!$this->isTrulyLegacySchema())throw$error;$norm=null;}
        return [
            'address' => trim((string) $row['ordadr_address']),
            'entrance' => trim((string) $row['entrance']),
            'objectRegistrationNumber' => trim((string) $row['regnumber']),
            'plannedStartDate' => self::plannedDate($row['workdatestart']),
            'plannedFinishDate' => self::plannedDate($row['workdateendadjusted'])??self::plannedDate($row['plan_finish_date']),
            'ptoActDate' => self::optionalDate($row['ptoactdate']),
        ]+($norm===null?[]:['contractStartDate'=>$contractStart,'contractFinishDate'=>$contractFinish,'normativePeriodDays'=>$norm['days'],'contractNorm'=>$norm,'actualStartDate'=>$actualStartDate]);
    }

    private static function plannedDate(mixed $value): ?string
    { try { return self::optionalDate($value); } catch (\RuntimeException) { return null; } }

    private function isTrulyLegacySchema():bool
    {
        $nativePrefix=$this->processTablePrefix??$this->tablePrefix;
        return !MariaDbSchemaInspector::tableExists($this->connection,$nativePrefix.'fm2_installation_cases')
            && !MariaDbSchemaInspector::tableExists($this->connection,$nativePrefix.'fm2_process_events');
    }

    private static function optionalDate(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim((string) $value);
        if ($normalized === '' || preg_match('/^0+$/D', $normalized) === 1 || str_starts_with($normalized, '0000-00-00')) {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:\D|$)/D', $normalized, $parts) !== 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new \RuntimeException('Unrecognized legacy calendar date.');
        }

        return $parts[1] . '-' . $parts[2] . '-' . $parts[3];
    }
}
