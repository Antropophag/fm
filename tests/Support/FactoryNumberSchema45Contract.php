<?php
declare(strict_types=1);

/** Root-authored literal storage oracle. Production MUST NOT import test definitions. */
final class FactoryNumberSchema45Contract
{
    public static function tables(): array
    {
        $json = static fn(string $field, int $limit = 1048576): array => [
            "JSON_VALID({$field}_json)", "JSON_TYPE({$field}_json)='OBJECT'",
            "OCTET_LENGTH({$field}_json)<=$limit", "{$field}_sha256=SHA2({$field}_json,256)",
        ];
        return [
            'fm2_factory_match_runs' => [
                'columns' => ['run_id char(36)', 'scope_key char(64)', 'input_sha256 char(64)', 'observed_at_utc datetime(6)', 'created_at_utc datetime(6)', 'manifest_json longtext', 'manifest_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'run_id'], 'scope_time'=>[1,'scope_key,created_at_utc'], 'scope_run'=>[0,'scope_key,run_id']],
                'checks' => $json('manifest'),
            ],
            'fm2_factory_match_chunks' => [
                'columns' => ['run_id char(36)', 'kind varchar(16)', 'ordinal int(10) unsigned', 'item_count smallint(5) unsigned', 'payload_json longtext', 'payload_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'run_id,kind,ordinal']],
                'checks' => ["kind IN('source','targets','houses','dictionary','results')", 'JSON_VALID(payload_json)', "JSON_TYPE(payload_json)='ARRAY'", 'OCTET_LENGTH(payload_json)<=4194304', 'payload_sha256=SHA2(payload_json,256)', 'item_count BETWEEN 1 AND 128', 'JSON_LENGTH(payload_json)=item_count'],
                'foreign' => [['run_id','fm2_factory_match_runs','run_id']],
            ],
            'fm2_factory_match_heads' => [
                'columns' => ['scope_key char(64)', 'revision bigint(20) unsigned', 'run_id char(36) NULL', 'epoch char(36)', 'attempt_json longtext', 'attempt_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'scope_key'], 'head_run'=>[1,'scope_key,run_id']],
                'checks' => $json('attempt'),
                'foreign' => [[['scope_key','run_id'],'fm2_factory_match_runs',['scope_key','run_id']]],
            ],
            'fm2_factory_address_events' => [
                'columns' => ['event_id char(36)', 'scope_key char(64)', 'subject_key char(64)', 'revision bigint(20) unsigned', 'actor_user_id bigint(20) unsigned', 'kind varchar(16)', 'raw_address_sha256 char(64)', 'recorded_at_utc datetime(6)', 'event_json longtext', 'event_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'event_id'], 'subject_revision'=>[0,'scope_key,subject_key,revision'], 'event_identity'=>[0,'scope_key,subject_key,revision,event_id']],
                'checks' => [...$json('event'), 'revision>0', 'actor_user_id>0', "kind IN('correct','alias','revoke')"],
            ],
            'fm2_factory_address_current' => [
                'columns' => ['scope_key char(64)', 'subject_key char(64)', 'revision bigint(20) unsigned', 'event_id char(36)'],
                'keys' => ['PRIMARY'=>[0,'scope_key,subject_key'], 'current_event'=>[1,'scope_key,subject_key,revision,event_id']],
                'checks' => ['revision>0'],
                'foreign' => [[['scope_key','subject_key','revision','event_id'],'fm2_factory_address_events',['scope_key','subject_key','revision','event_id']]],
            ],
            'fm2_factory_match_receipts' => [
                'columns' => ['actor_user_id bigint(20) unsigned', 'request_id char(36)', 'scope_key char(64)', 'fingerprint char(64)', 'outcome_json longtext', 'outcome_sha256 char(64)', 'recorded_at_utc datetime(6)'],
                'keys' => ['PRIMARY'=>[0,'actor_user_id,request_id']],
                'checks' => [...$json('outcome'), 'actor_user_id>0'],
            ],
            'fm2_factory_match_rematch' => [
                'columns' => ['scope_key char(64)', 'requested_revision bigint(20) unsigned', 'completed_revision bigint(20) unsigned', 'lease_owner char(36) NULL', 'lease_until_utc datetime(6) NULL'],
                'keys' => ['PRIMARY'=>[0,'scope_key']],
                'checks' => ['completed_revision<=requested_revision', '(lease_owner IS NULL)=(lease_until_utc IS NULL)'],
            ],
            'fm2_factory_house_cache' => [
                'columns' => ['entry_id char(36)', 'request_sha256 char(64)', 'entry_version bigint(20) unsigned', 'result varchar(24)', 'catalog_revision varchar(128)', 'rules_version varchar(64)', 'captured_at_utc datetime(6)', 'expires_at_utc datetime(6)', 'evidence_json longtext', 'evidence_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'entry_id'], 'request_version'=>[0,'request_sha256,entry_version']],
                'checks' => [...$json('evidence'), 'entry_version>0', 'expires_at_utc>=captured_at_utc', "result IN('accepted','negative','no_target','provider_error')"],
            ],
            'fm2_factory_paid_batches' => [
                'columns' => ['batch_id char(36)', 'scope_key char(64)', 'batch_sha256 char(64)', 'request_cap int(10) unsigned DEFAULT 0', 'reserved_count int(10) unsigned DEFAULT 0', 'actor_user_id bigint(20) unsigned', 'approved_at_utc datetime(6)', 'expires_at_utc datetime(6)', 'approval_json longtext', 'approval_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'batch_id']],
                'checks' => [...$json('approval'), 'reserved_count<=request_cap', 'actor_user_id>0', 'expires_at_utc>=approved_at_utc'],
            ],
            'fm2_factory_paid_attempts' => [
                'columns' => ['attempt_id char(36)', 'batch_id char(36)', 'request_sha256 char(64)', 'state varchar(16)', 'inflight_key char(64) NULL', 'created_at_utc datetime(6)', 'updated_at_utc datetime(6)', 'outcome_json longtext', 'outcome_sha256 char(64)'],
                'keys' => ['PRIMARY'=>[0,'attempt_id'], 'attempt_batch'=>[1,'batch_id'], 'one_inflight'=>[0,'inflight_key']],
                'checks' => [...$json('outcome'), "state IN('reserved','unknown','completed','cancelled')", "((state IN('reserved','unknown')) AND inflight_key=request_sha256 AND inflight_key IS NOT NULL) OR ((state IN('completed','cancelled')) AND inflight_key IS NULL)", 'updated_at_utc>=created_at_utc'],
                'foreign' => [['batch_id','fm2_factory_paid_batches','batch_id']],
            ],
        ];
    }

    public static function columns(array $definition): array
    {
        return array_map(static function(string $column): array {
            $nullable = str_ends_with($column, ' NULL');
            $default = str_ends_with($column, ' DEFAULT 0') ? '0' : null;
            $column = preg_replace('/ (NULL|DEFAULT 0)$/', '', $column);
            [$name, $type] = explode(' ', $column, 2);
            return [$name, $type, $nullable ? 'YES' : 'NO', $default, ''];
        }, $definition['columns']);
    }

    public static function normalizeCheck(string $value): string
    {
        return strtolower((string) preg_replace('/[\s`()]/', '', $value));
    }

    /** Independent populated storage includes a retained unknown paid reservation. */
    public static function seed(mysqli $db, string $prefix, array $present): void
    {
        $hash = str_repeat('a',64); $uuid = '11111111-1111-4111-8111-111111111111';
        foreach (self::tables() as $name => $definition) {
            if (!in_array($name,$present,true)) continue;
            $values=[];
            foreach(self::columns($definition) as [$column,$type,$nullable,$default]) {
                $value = match(true) {
                    $column === 'payload_json' => '[{"synthetic":true}]',
                    str_ends_with($column,'_json') => '{"synthetic":true}',
                    $column === 'payload_sha256' => hash('sha256','[{"synthetic":true}]'),
                    in_array($column,['manifest_sha256','attempt_sha256','event_sha256','outcome_sha256','evidence_sha256','approval_sha256'],true) => hash('sha256','{"synthetic":true}'),
                    $column === 'kind' => $name==='fm2_factory_match_chunks' ? 'source' : 'alias',
                    $column === 'state' => 'unknown', $column === 'result' => 'negative',
                    $column === 'completed_revision' || $column === 'ordinal' => 0,
                    $column === 'lease_owner' || $column === 'lease_until_utc' => null,
                    str_starts_with($type,'datetime') => '2026-12-14 10:00:00.123456',
                    str_contains($type,'int') => 1,
                    $type === 'char(64)' => $hash,
                    $type === 'char(36)' => $uuid,
                    default => 'synthetic-v1',
                };
                $values[$column]=$value;
            }
            $sql='INSERT INTO `'.$prefix.$name.'` (`'.implode('`,`',array_keys($values)).'`) VALUES ('.implode(',',array_fill(0,count($values),'?')).')';
            $db->prepare($sql)->execute(array_values($values));
        }
    }

    public static function snapshot(mysqli $db,string $prefix): array
    {
        $out=[];
        foreach(array_keys(self::tables()) as $name) {
            $table=$prefix.$name;
            $s=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$s->execute([$table]);
            if(!(int)$s->get_result()->fetch_column())continue;
            $out[$name]=[$db->query("SHOW CREATE TABLE `$table`")->fetch_row()[1],$db->query("SELECT * FROM `$table`")->fetch_all(MYSQLI_ASSOC)];
        }
        return $out;
    }
}
