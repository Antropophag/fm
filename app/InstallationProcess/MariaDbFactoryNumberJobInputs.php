<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Read committed reconciliation work without granting Jobs ownership of its tables. */
final readonly class MariaDbFactoryNumberJobInputs
{
    public function __construct(private \mysqli $db,private string $prefix)
    {MariaDbSchemaInspector::validateTablePrefix($prefix);}
    public function rematches(string $scope):array
    {return $this->rows("SELECT scope_key,requested_revision FROM `{$this->prefix}fm2_factory_match_rematch` WHERE scope_key=? AND requested_revision>completed_revision ORDER BY scope_key LIMIT 20",[$scope]);}
    public function latestLink(string $run):?array
    {return $this->rows("SELECT event_id,occurred_at_utc FROM `{$this->prefix}fm2_factory_number_link_events` WHERE publication_run_id=? AND event_type='auto_assign' ORDER BY event_id DESC LIMIT 1 FOR UPDATE",[$run])[0]??null;}
    private function rows(string $sql,array $args):array
    {$query=$this->db->prepare($sql);$query->execute($args);return $query->get_result()->fetch_all(MYSQLI_ASSOC);}
}
