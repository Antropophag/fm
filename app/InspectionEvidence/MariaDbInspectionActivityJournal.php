<?php

declare(strict_types=1);

namespace FMonitor2\InspectionEvidence;

use FMonitor2\InstallationProcess\MariaDbEffectiveObjectDetails;
use yii\db\Connection;
use yii\db\Transaction;
use yii\rbac\CheckAccessInterface;

/** Read-only projection. No legacy history connection and no checklist mutation privileges. */
final class MariaDbInspectionActivityJournal
{
    public function __construct(
        private Connection $db,
        private string $prefix,
        private string $objectPrefix,
        private CheckAccessInterface $access,
        private int $actorId,
    ) {
        foreach ([$prefix, $objectPrefix] as $prefixValue) {
            if (preg_match('/^[A-Za-z0-9_]{0,25}$/D', $prefixValue) !== 1) throw new \InvalidArgumentException('Invalid table prefix.');
        }
    }

    public function read(ActivityJournalFilters $filters, int $page = 1, ?int $objectId = null): array
    {
        $this->authorize();
        if ($filters->errors !== []) throw new \InvalidArgumentException('Invalid journal filters.');
        return $this->db->transaction(function () use ($filters, $page, $objectId): array {
            $authors = $this->all('SELECT DISTINCT e.actor_user_id id,u.full_name name FROM '.$this->t('fm2_checklist_operations').' e LEFT JOIN '.$this->t('fm2_pilot_users').' u ON u.user_id=e.actor_user_id ORDER BY u.full_name,e.actor_user_id');
            $params = [];
            $events = $this->events($filters, $params);
            $object = null;
            if ($objectId !== null) {
                $objects = $this->all($this->objects().' WHERE m.id=:object', [':object'=>$objectId]);
                if ($objects === []) throw new \OutOfBoundsException();
                $object = $objects[0];
                $params[':object'] = $objectId;
                $from = " FROM ($events) e WHERE e.object_id=:object";
                $total = (int)$this->scalar('SELECT COUNT(*)'.$from, $params);
                $paging = $this->paging($total, $page);
                $rows = $this->all('SELECT e.*'.$from.' ORDER BY e.occurred_at DESC,e.id DESC LIMIT 50 OFFSET '.$paging['offset'], $params);
                $rows = $this->enrich($rows);
            } else {
                $aggregate = "SELECT object_id,MAX(occurred_at) last_at FROM ($events) selected GROUP BY object_id";
                $from = $this->objectFrom()." LEFT JOIN ($aggregate) a ON a.object_id=m.id";
                $conditions = [];
                if ($filters->hasEventFilters()) $conditions[] = 'a.last_at IS NOT NULL';
                if ($filters->values['stale'] !== 'all') {
                    $unused = [];
                    $all = $this->events(new ActivityJournalFilters([], $filters->now), $unused);
                    $from .= " LEFT JOIN (SELECT object_id,MAX(occurred_at) last_at FROM ($all) all_events GROUP BY object_id) g ON g.object_id=m.id";
                    if ($filters->values['stale'] === 'none') $conditions[] = 'g.last_at IS NULL';
                    else {
                        $conditions[] = '(g.last_at IS NULL OR g.last_at<:stale)';
                        $params[':stale'] = $filters->now->modify('-'.$filters->values['stale'].' days')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                    }
                }
                if ($filters->values['q'] !== '') {
                    $parts = [];
                    foreach (['CAST(m.id AS CHAR)', $this->effective('regnumber'), $this->effective('zavnumber'), $this->effective('ordadr_address')] as $i => $field) {
                        $parts[] = "$field LIKE :search$i ESCAPE '!'";
                        $params[':search'.$i] = '%'.strtr($filters->values['q'], ['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
                    }
                    $conditions[] = '('.implode(' OR ', $parts).')';
                }
                $where = $conditions === [] ? '' : ' WHERE '.implode(' AND ', $conditions);
                $total = (int)$this->scalar('SELECT COUNT(*)'.$from.$where, $params);
                $paging = $this->paging($total, $page);
                $rows = $this->all('SELECT '.$this->objectColumns().',a.last_at'.$from.$where.' ORDER BY a.last_at IS NULL,a.last_at DESC,m.id DESC LIMIT 50 OFFSET '.$paging['offset'], $params);
                $latest = $this->latest($rows, $filters);
                foreach ($rows as &$row) {
                    $row['checklist'] = $latest[$row['id']]['checklist'] ?? null;
                    $row['photo'] = $latest[$row['id']]['photo'] ?? null;
                }
                unset($row);
            }
            return ['rows'=>$rows, 'object'=>$object, 'authors'=>$authors] + $paging;
        }, Transaction::REPEATABLE_READ);
    }

    public function photo(int $objectId, int $photoId): ?array
    {
        $this->authorize();
        $rows = $this->all('SELECT p.storage_name,p.sha256,p.mime_type,p.byte_size FROM '.$this->t('fm2_checklist_photos').' p JOIN '.$this->t('fm2_installation_cases').' c ON c.id=p.installation_case_id JOIN '.$this->t('fm_maintable', true).' m ON m.id=c.legacy_installation_object_id WHERE c.legacy_installation_object_id=:object AND p.id=:photo AND p.revoked_at IS NULL', [':object'=>$objectId, ':photo'=>$photoId]);
        return $rows[0] ?? null;
    }

    private function latest(array $objects, ActivityJournalFilters $filters): array
    {
        if ($objects === []) return [];
        $params = [];
        $events = $this->events($filters, $params);
        $ids = implode(',', array_map(static fn(array $row): int => (int)$row['id'], $objects));
        $rows = $this->all("SELECT ranked.* FROM (SELECT e.*,ROW_NUMBER() OVER (PARTITION BY object_id,kind ORDER BY occurred_at DESC,id DESC) position FROM ($events) e WHERE object_id IN ($ids)) ranked WHERE position=1", $params);
        $latest = [];
        foreach ($this->enrich($rows) as $row) $latest[$row['object_id']][$row['kind']] = $row;
        return $latest;
    }

    private function events(ActivityJournalFilters $filters, array &$params): string
    {
        // Both Z and explicit UTC offsets occur in persisted varchar timestamps.
        $time = "DATE_ADD(CONVERT_TZ(STR_TO_DATE(REPLACE(LEFT(o.server_received_at,19),'T',' '),'%Y-%m-%d %H:%i:%s'),CASE WHEN RIGHT(o.server_received_at,1)='Z' THEN '+00:00' ELSE RIGHT(o.server_received_at,6) END,'+00:00'),INTERVAL CAST(COALESCE(NULLIF(REGEXP_SUBSTR(o.server_received_at,'[.][0-9]+'),''),'0') AS DECIMAL(7,6))*1000000 MICROSECOND)";
        $sql = 'SELECT o.id,c.legacy_installation_object_id object_id,o.operation_type,o.section_id,o.item_id,o.actor_user_id,o.device_time,o.server_received_at,o.payload_json,o.template_snapshot_id,o.client_operation_id,'
            ."CASE WHEN o.operation_type IN ('photo_uploaded','photo_revoked') THEN 'photo' ELSE 'checklist' END kind,$time occurred_at FROM ".$this->t('fm2_checklist_operations').' o JOIN '.$this->t('fm2_installation_cases').' c ON c.id=o.installation_case_id';
        $where = ['e.occurred_at IS NOT NULL'];
        foreach (['author'=>'actor_user_id', 'kind'=>'kind'] as $filter => $column) {
            $value = $filters->values[$filter];
            if ($value !== '' && $value !== 'all') { $where[] = "e.$column=:$filter"; $params[':'.$filter] = $value; }
        }
        foreach (['from'=>'>=', 'to'=>'<'] as $key => $operator) {
            if (($boundary = $filters->boundary($key)) !== null) { $where[] = "e.occurred_at $operator :$key"; $params[':'.$key] = $boundary; }
        }
        return "SELECT e.* FROM ($sql) e WHERE ".implode(' AND ', $where);
    }

    private function enrich(array $rows): array
    {
        if ($rows === []) return [];
        $ids = implode(',', array_map(static fn(array $row): int => (int)$row['id'], $rows));
        $details = $this->all('SELECT o.id,u.full_name,t.payload_json template_json,p.id photo_id,p.revoked_at,p.storage_name,p.sha256,p.mime_type,p.byte_size FROM '.$this->t('fm2_checklist_operations').' o LEFT JOIN '.$this->t('fm2_pilot_users').' u ON u.user_id=o.actor_user_id LEFT JOIN '.$this->t('fm2_checklist_template_snapshots').' t ON t.id=o.template_snapshot_id LEFT JOIN '.$this->t('fm2_checklist_photos')." p ON p.upload_operation_id=o.client_operation_id AND p.installation_case_id=o.installation_case_id WHERE o.id IN ($ids)");
        $byId = array_column($details, null, 'id');
        foreach ($rows as &$row) {
            $detail = $byId[$row['id']];
            $payload = json_decode($row['payload_json'], true, flags: JSON_THROW_ON_ERROR);
            $row['imported'] = ($payload['source'] ?? null) === 'legacy_fmonitor';
            $row['author'] = (int)$row['actor_user_id'] === 0 ? ($row['imported'] ? 'Импорт из легаси' : 'Техническая операция') : ($detail['full_name'] ?: 'Пользователь №'.$row['actor_user_id']);
            $row['reason'] = is_string($payload['reason'] ?? null) ? $payload['reason'] : '';
            $row['photo_id'] = $detail['photo_id'];
            $row['revoked'] = $detail['revoked_at'] !== null;
            $row['photo_metadata'] = $detail['photo_id'] !== null && !$row['revoked'] ? array_intersect_key($detail, array_flip(['storage_name','sha256','mime_type','byte_size'])) : null;
            $row['section'] = (int)$row['section_id'] === 0 ? 'Общие фото объекта' : 'Раздел №'.$row['section_id'];
            $row['item'] = $row['item_id'] === null ? '' : 'Пункт №'.$row['item_id'];
            $template = $detail['template_json'] === null ? [] : json_decode($detail['template_json'], true, flags: JSON_THROW_ON_ERROR);
            foreach ($template['sections'] ?? [] as $section) {
                if ((int)$section['id'] !== (int)$row['section_id']) continue;
                $row['section'] = $section['name'];
                foreach ($section['items'] ?? [] as $item) if ((int)$item['id'] === (int)$row['item_id']) $row['item'] = $item['name'];
            }
            unset($row['payload_json']);
        }
        unset($row);
        return $rows;
    }

    private function authorize(): void
    {
        if (!ActivityJournalAccess::allows($this->access, $this->actorId)) throw new \DomainException('Journal access denied.');
    }

    private function paging(int $total, int $page): array
    {
        $pages = max(1, (int)ceil($total / 50));
        $page = max(1, min($pages, $page));
        return ['total'=>$total, 'pages'=>$pages, 'page'=>$page, 'offset'=>($page - 1) * 50];
    }

    private function objects(): string { return 'SELECT '.$this->objectColumns().$this->objectFrom(); }
    private function objectFrom(): string { return ' FROM '.$this->t('fm_maintable', true).' m LEFT JOIN '.$this->t('fm2_object_detail_edits').' details ON details.object_id=m.id'; }
    private function objectColumns(): string { return 'm.id,'.$this->effective('ordadr_address').' address,'.$this->effective('regnumber').' registration,'.$this->effective('zavnumber').' factory,'.$this->effective('entrance').' entrance'; }
    private function effective(string $field): string { return MariaDbEffectiveObjectDetails::sqlValue($field === 'ordadr_address' ? 'address' : $field, 'm.'.$field, 'details'); }
    private function t(string $name, bool $object = false): string { return '`'.($object ? $this->objectPrefix : $this->prefix).$name.'`'; }
    private function all(string $sql, array $params = []): array { return $this->db->createCommand($sql, $params)->queryAll(); }
    private function scalar(string $sql, array $params): mixed { return $this->db->createCommand($sql, $params)->queryScalar(); }
}
