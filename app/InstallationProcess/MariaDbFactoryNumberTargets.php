<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final readonly class MariaDbFactoryNumberTargets
{
    public static function create(\mysqli $db,string $prefix):self{return new self($db,$prefix);}
    public function __construct(private \mysqli $db,private string $prefix)
    {MariaDbSchemaInspector::validateTablePrefix($prefix);}
    /** @return list<string> Existing links stay in scope regardless of the ERP document date. */
    public function linkedNumbers(): array
    {
        $number = MariaDbEffectiveObjectDetails::sqlValue('zavnumber', 'm.zavnumber');
        $rows = $this->db->query("SELECT DISTINCT {$number} AS linked_number
            FROM `{$this->prefix}fm_maintable` m
            LEFT JOIN `{$this->prefix}fm2_object_detail_edits` e ON e.object_id=m.id
            ORDER BY linked_number");
        $numbers = [];
        while ($row = $rows->fetch_row()) {
            if (!FactoryNumberTargetValue::isMissing($row[0])) {
                $numbers[] = (string) $row[0];
            }
        }
        return $numbers;
    }

    public function currentTargets():array
    {
        $rows = $this->db->query("SELECT m.id, m.workdatestart, c.actual_start_date
            FROM `{$this->prefix}fm_maintable` m
            LEFT JOIN `{$this->prefix}fm2_installation_cases` c ON c.legacy_installation_object_id=m.id
            ORDER BY m.id")->fetch_all(MYSQLI_NUM);
        $reader=MariaDbEffectiveObjectDetails::create($this->db,$this->prefix,$this->prefix);$out=[];
        foreach ($rows as [$raw, $plannedStartDate, $actualStartDate]) {
            $id=(int)$raw;$d=$reader->read($id);
            $out[]=['objectId'=>$id,'address'=>$d['address']['value']??null,'entrance'=>$d['entrance']['value']??null,'registrationNumber'=>$d['regnumber']['value']??null,
                'factoryNumber'=>$d['zavnumber']['value']??null,'capacityKg'=>$d['weight']['value']??null,'speedMps'=>$d['speed']['value']??null,'stopsCount'=>$d['stops']['value']??null,
                'floors'=>$d['floors']['value']??null,'detailsRevision'=>$d['_revision'],
                'plannedStartDate' => YiiObjectCardValues::date($plannedStartDate),
                'actualStartDate' => YiiObjectCardValues::date($actualStartDate),
            ];
        }return $out;
    }
    public function inventoryIds():array{return array_map(static fn($row)=>(int)$row[0],$this->db->query("SELECT id FROM `{$this->prefix}fm_maintable` ORDER BY id")->fetch_all(MYSQLI_NUM));}
    public function bindings():array
    {return $this->db->query("SELECT object_id,registration_number,house_fias_id,source_json FROM `{$this->prefix}fm2_address_import_objects` ORDER BY object_id")->fetch_all(MYSQLI_ASSOC);}
}
