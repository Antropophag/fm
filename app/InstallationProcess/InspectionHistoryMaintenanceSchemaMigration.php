<?php

declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Offline maintenance for a dedicated, single-primary MariaDB. No repair DML in this class. */
final readonly class InspectionHistoryMaintenanceSchemaMigration
{
    private string $schema;

    public function __construct(
        private \mysqli $db, private string $p, private string $legacy,
        private array $names, private string $repair, private InspectionHistoryControl $control,
    ) {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($p);
        IdentityAccessDefinitionSchemaMigration::assertPrefix($legacy);
        $this->schema = (string)$db->query('SELECT DATABASE()')->fetch_column();
        if (!isset($names['runtime'],$names['import'],$names['owner']) || count($names)!==3
            || count(array_unique([...array_values($names),$repair]))!==4) throw new \InvalidArgumentException();
        foreach ([$this->schema,...array_values($names),$repair] as $name) {
            if (!preg_match('/\A[a-zA-Z0-9_]{1,80}\z/',$name) || in_array(strtolower($name),['root','public','healthcheck'],true)) {
                throw new \InvalidArgumentException();
            }
        }
        // The supported installation uses a dedicated admin account, not a
        // delegated session with a partial PROCESSLIST or hidden grants.
        if (!(int)$db->query("SELECT SUBSTRING_INDEX(CURRENT_USER(),'@',1)='root' AND @@autocommit AND NOT @@in_transaction
            AND NOT @@read_only AND NOT @@wsrep_on")->fetch_column() || $db->query('SHOW ALL SLAVES STATUS')->num_rows) {
            throw new \RuntimeException('OTIZ_MAINTENANCE_UNAUTHORIZED');
        }
    }

    /** Check the original profile before any expansion, or convert it under a closed gate. */
    public function direct(string $action, string $reason, #[\SensitiveParameter] array $passwords): void
    {
        if (!in_array($action,['check-direct','convert'],true)) throw new \InvalidArgumentException();
        $db=$this->db;
        $lock=MariaDbMigrationLock::acquire($db,$this->p);
        if ($lock===null) throw new \RuntimeException('OTIZ_MIGRATION_BUSY');
        $unlockStarted=false;
        try {
            $this->assertOffline();
            if ($action==='check-direct') {
                if (!InspectionHistoryAccountSchemaMigration::checkDirect($db,$this->p,$this->legacy,$this->names,$this->repair,$passwords)) {
                    throw new \RuntimeException('OTIZ_PROFILE_MISMATCH');
                }
                return;
            }
            $converted=fn(bool $locked)=>InspectionHistoryAccountSchemaMigration::converted(
                $db,$this->p,$this->legacy,$this->names,$this->repair,$passwords,$locked);
            $this->control->transition('convert',$reason,null,30000,function() use ($db,$passwords,$converted,&$unlockStarted):void {
                $this->assertOffline();
                if ($converted(false)) return;
                if (!InspectionHistoryAccountSchemaMigration::stageDirect($db,$this->p,$this->legacy,$this->names,$this->repair,$passwords)) {
                    throw new \RuntimeException('OTIZ_PROFILE_MISMATCH');
                }
                $this->assertOffline();
                // The old provisioner did not escape underscores in the database
                // grant. In that case the exact, escaped SELECT is already staged.
                $rights=str_contains($this->schema,'_') ? 'SELECT, INSERT, UPDATE, DELETE' : 'INSERT, UPDATE, DELETE';
                $db->query("REVOKE $rights ON `$this->schema`.* FROM '{$this->names['runtime']}'@'%'");
                if (!$converted(true)) throw new \RuntimeException('OTIZ_PROFILE_MISMATCH');
                $this->assertOffline();
                $unlockStarted=true;
                foreach (['import','runtime'] as $profile) {
                    $db->query("ALTER USER '{$this->names[$profile]}'@'%' ACCOUNT UNLOCK");
                }
                if (!$converted(false)) throw new \RuntimeException('OTIZ_PROFILE_MISMATCH');
                $this->assertOffline();
            });
        } catch (\Throwable $error) {
            // A failed unlock, verification, gate write or audit must not leave
            // newly enabled writers. Never compensate by restoring broad DML.
            if ($unlockStarted) $this->stop(hrtime(true)+30000000000);
            throw $error;
        } finally { MariaDbMigrationLock::release($db,$lock); }
    }

    private function assertOffline(): void
    {
        $db=$this->db;
        $privileges=['PROCESS','SHOW DATABASES','SELECT','INSERT','UPDATE','DELETE','REFERENCES','EXECUTE',
            'CREATE USER','CREATE ROUTINE','SET USER','ALTER','CREATE','TRIGGER','EVENT','SHOW VIEW','CONNECTION ADMIN'];
        $available=array_column($db->query("SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES
            WHERE IS_GRANTABLE='YES' AND BINARY GRANTEE=BINARY CONCAT(QUOTE('root'),'@',QUOTE(SUBSTRING_INDEX(CURRENT_USER(),'@',-1)))")->fetch_all(),0);
        if (array_diff($privileges,$available) || !$this->isolated()
            || !(int)$db->query("SELECT VERSION() LIKE '11.4.%MariaDB%' AND NOT @@global.read_only AND NOT @@global.wsrep_on
                AND @@global.wsrep_provider='none' AND NOT @@skip_grant_tables AND NOT @@old_passwords
                AND BINARY SUBSTRING_INDEX(CURRENT_USER(),'@',1)='root' AND CURRENT_ROLE() IS NULL AND @@proxy_user IS NULL")->fetch_column()
            || $db->query('SHOW ALL SLAVES STATUS')->num_rows || $db->query('SHOW SLAVE HOSTS')->num_rows
            || $db->query("SELECT 1 FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND COMMAND<>'Sleep'
                UNION ALL SELECT 1 FROM information_schema.INNODB_TRX
                UNION ALL SELECT 1 FROM information_schema.EVENTS
                UNION ALL SELECT 1 FROM mysql.roles_mapping
                UNION ALL SELECT 1 FROM mysql.global_priv WHERE JSON_VALUE(Priv,'$.is_role')=1")->num_rows) {
            throw new \RuntimeException('OTIZ_MAINTENANCE_UNAUTHORIZED');
        }
    }

    /** The caller must stop traffic before a real restore. All commands are offline, not HTTP handlers. */
    public function run(string $action, string $reason, ?string $expected = null, int $timeoutMs = 30000,
        ?\FMonitor2\Otiz\MariaDbOtizDisplayPreparation $verification = null, ?string $permission = null,
        bool $directRollback = false): string
    {
        $repair=$action==='repair' ? ($this->repairScopes()[$permission]??null) : null;
        if (!in_array($action,['suspend','prepare','activate','repair','recover','restore','resume','rollback'],true)
            || ($action==='activate' && !$verification) || ($action==='repair' && !$repair)
            || ($directRollback && $action!=='rollback')) {
            throw new \InvalidArgumentException();
        }
        $lock=MariaDbMigrationLock::acquire($this->db,$this->p);
        if ($lock===null) throw new \RuntimeException('OTIZ_MIGRATION_BUSY');
        $grantStarted=false;
        try {
            return $this->control->transition($action,$reason,$expected,$timeoutMs,
                function(string $generation,int $deadline) use($action,$verification,$repair,$directRollback,&$grantStarted):void {
                    if ($action==='rollback') {
                        $this->rollback($directRollback,$deadline);
                        return;
                    }
                    $this->stop($deadline);
                    if ($action==='restore' || $action==='suspend' || $action==='recover') return;
                    if (! $this->profiles()) throw new \RuntimeException('OTIZ_PROFILE_MISMATCH');
                    if ($action==='repair') {
                        $grantStarted=true;
                        $this->db->query("GRANT {$repair['scope']} TO '$this->repair'@'%'");
                        $this->db->query("ALTER USER '$this->repair'@'%' ACCOUNT UNLOCK");
                    } elseif ($action==='prepare') {
                        self::resetCounters($this->db,$this->p,$generation);
                    } else {
                        if ($action==='activate') {
                            $epoch = new \FMonitor2\Otiz\OtizHistoryEpoch($this->control->source,$generation);
                            $projection = \FMonitor2\Otiz\OtizDisplayProjection::configured($epoch);
                            if (!$projection || !$verification->verify($projection) || !$this->profiles()
                                || $this->db->query("SELECT LOWER(HEX(generation)) FROM `{$this->p}fm2_checklist_generation` WHERE singleton=1")->fetch_column()!==$generation) {
                                throw new \RuntimeException('OTIZ_VERIFICATION_FAILED');
                            }
                        }
                        foreach (['runtime','import'] as $profile) {
                            $this->db->query("ALTER USER '{$this->names[$profile]}'@'%' ACCOUNT UNLOCK");
                        }
                    }
                });
        } catch (\Throwable $error) {
            // File/audit failure after a successful GRANT or ACCOUNT UNLOCK.
            // The database migration lock still serializes compensation.
            if ($grantStarted) $this->stop(hrtime(true)+30000000000);
            throw $error;
        } finally { MariaDbMigrationLock::release($this->db,$lock); }
    }

    /** MariaDB commits each DROP. Only resume a prefix of this exact sequence. */
    private function rollback(bool $direct, int $deadline): void
    {
        $db=$this->db;
        $p=$this->p;
        // Before install, the original runtime login may still be in use or
        // already retired. Never lock it or change its grants in this path.
        $expandedOnly=false;
        if ($direct) {
            $reserved=$db->query("SELECT DISTINCT User FROM mysql.global_priv
                WHERE User IN ('{$this->names['import']}','{$this->names['owner']}','$this->repair')")->num_rows;
            if ($reserved!==0 && $reserved!==3) throw new \RuntimeException('OTIZ_PROFILE_MISMATCH');
            $expandedOnly=$reserved===0;
        }
        if (!$expandedOnly) {
            $this->stop($deadline);
            if (!$this->profiles(true)) throw new \RuntimeException('OTIZ_PROFILE_MISMATCH');
        }
        $append=$p.'fm2_append_inspection';
        $import=$p.'fm2_import_inspection';
        $procedures=array_column($db->query("SELECT name FROM mysql.proc WHERE db=DATABASE()
            AND name IN ('$append','$import') ORDER BY BINARY name")->fetch_all(),0);
        $marker=$p.'fm2_checklist_generation';
        $revisions=$p.'fm2_checklist_revisions';
        $hasMarker=MariaDbSchemaInspector::tableExists($db,$marker);
        $hasVersion=in_array('history_version',array_column(MariaDbSchemaInspector::columns($db,$revisions),'COLUMN_NAME'),true);
        $validSchema=$hasMarker ? InspectionHistoryVersionSchemaMigration::isCompleteCompatible($db,$p)
            : InspectionPhotoContentIndexSchemaMigration::isCompleteCompatible($db,$p);
        if (!$validSchema || !in_array($procedures,[[$append,$import],[$import],[]],true)
            || ($procedures && (!$hasMarker || $expandedOnly))) {
            throw new \RuntimeException('OTIZ_ROLLBACK_SCHEMA_MISMATCH');
        }
        if ($expandedOnly && ($db->query("SELECT 1 FROM information_schema.PROCESSLIST WHERE BINARY USER<>'root'
                UNION ALL SELECT 1 FROM information_schema.INNODB_TRX")->num_rows
            || ($hasMarker && $db->query("SELECT 1 FROM `$marker` LIMIT 1")->num_rows)
            || ($hasVersion && $db->query("SELECT 1 FROM `$revisions` WHERE history_version IS NOT NULL LIMIT 1")->num_rows))) {
            throw new \RuntimeException('OTIZ_PROFILE_MISMATCH');
        }
        foreach ($procedures as $procedure) $db->query("DROP PROCEDURE `$procedure`");
        if ($hasMarker) $db->query("DROP TABLE `$marker`");
        if ($hasVersion) $db->query("ALTER TABLE `$revisions` DROP COLUMN history_version");
        if (!InspectionPhotoContentIndexSchemaMigration::isCompleteCompatible($db,$p)) {
            throw new \RuntimeException('OTIZ_ROLLBACK_SCHEMA_MISMATCH');
        }
    }

    /** The same six exact scopes authorize a grant and identify its residue after a crash. */
    private function repairScopes(): array
    {
        $scopes=[];
        foreach (['operations'=>'operations','installers'=>'operation_installers'] as $target=>$suffix) {
            $table=$this->p.'fm2_checklist_'.$suffix;
            $keys=$target==='operations' ? ['client_operation_id'] : ['client_operation_id','installer_tab_id'];
            foreach (['insert','update','delete'] as $verb) {
                $columns=$verb==='insert' ? [] : $keys;
                $rights=$columns ? $verb.', SELECT('.implode(',',$columns).')' : $verb;
                $scopes["$target:$verb"]=[
                    'scope'=>"$rights ON `$this->schema`.`$table`",
                    'table'=>['%',$this->schema,$table,ucfirst($verb)],
                    'columns'=>array_map(fn($key)=>['%',$this->schema,$table,$key,'Select'],$columns),
                ];
            }
        }
        return $scopes;
    }

    private function revokeRepair(): void
    {
        $tables=$this->db->query("SELECT Host,Db,Table_name,Table_priv FROM mysql.tables_priv WHERE User='$this->repair'")->fetch_all();
        $columns=$this->db->query("SELECT Host,Db,Table_name,Column_name,Column_priv FROM mysql.columns_priv
            WHERE User='$this->repair' ORDER BY BINARY Column_name")->fetch_all();
        if (!$tables && !$columns) return;
        foreach ($this->repairScopes() as $repair) {
            if ($tables===[$repair['table']] && $columns===$repair['columns']) {
                $this->db->query("REVOKE {$repair['scope']} FROM '$this->repair'@'%'");
                return;
            }
        }
        throw new \RuntimeException('OTIZ_REPAIR_PROFILE_MISMATCH');
    }

    private function stop(int $deadline): void
    {
        $db=$this->db;
        $users=[$this->repair,$this->names['runtime'],$this->names['import']];
        $in="'".implode("','",$users)."'";
        foreach ($users as $user) {
            $rows=$db->query("SELECT Host,JSON_VALUE(Priv,'$.access') FROM mysql.global_priv WHERE User='$user'")->fetch_all();
            if ($rows!==[['%','0']]) throw new \RuntimeException('OTIZ_ACCOUNT_AMBIGUOUS');
            $db->query("ALTER USER '$user'@'%' ACCOUNT LOCK");
        }
        $this->revokeRepair();
        do {
            if (hrtime(true)>=$deadline) throw new \RuntimeException('OTIZ_DRAIN_TIMEOUT');
            $sessions=$db->query("SELECT ID FROM information_schema.PROCESSLIST WHERE USER IN ($in)")->fetch_all();
            foreach ($sessions as [$id]) {
                try { $db->query('KILL CONNECTION '.(int)$id); }
                catch (\mysqli_sql_exception $e) { if ($e->getCode()!==1094) throw $e; }
            }
            // KILL may return before InnoDB has finished rolling back.
            if (!$sessions && !$db->query('SELECT 1 FROM information_schema.INNODB_TRX LIMIT 1')->num_rows) return;
            usleep(50000);
        } while (true);
    }

    private function profiles(bool $rollback=false): bool
    {
        $db=$this->db;
        $ready=$rollback ? InspectionHistoryAccountSchemaMigration::rollbackReady($db,$this->p,$this->legacy,$this->names)
            : InspectionHistoryAccountSchemaMigration::ready($db,$this->p,$this->legacy,$this->names,true);
        if (!$ready) return false;
        if (!$this->isolated()) return false;
        return (int)$db->query("SELECT COUNT(*) FROM mysql.global_priv WHERE User='$this->repair' AND Host='%'
            AND JSON_VALUE(Priv,'$.account_locked')=1 AND JSON_VALUE(Priv,'$.plugin')='mysql_native_password'
            AND LENGTH(JSON_VALUE(Priv,'$.authentication_string'))=41 AND NOT JSON_EXISTS(Priv,'$.auth_or')")->fetch_column()===1;
    }

    private function isolated(): bool
    {
        $db=$this->db;
        $managed="'".implode("','",$this->names)."'";
        // Any other global privilege, proxy, inherited role, matching schema
        // wildcard, or object grant is outside the supported installation.
        return !$db->query("SELECT 1 FROM mysql.global_priv WHERE User<>'root' AND JSON_VALUE(Priv,'$.access')<>0
            UNION ALL SELECT 1 FROM mysql.roles_mapping WHERE User<>'root'
            UNION ALL SELECT 1 FROM mysql.proxies_priv WHERE User<>'root'
            UNION ALL SELECT 1 FROM mysql.db WHERE User NOT IN ($managed,'root') AND DATABASE() LIKE Db
            UNION ALL SELECT 1 FROM mysql.tables_priv WHERE User NOT IN ($managed,'root') AND Db=DATABASE()
            UNION ALL SELECT 1 FROM mysql.columns_priv WHERE User NOT IN ($managed,'root') AND Db=DATABASE()
            UNION ALL SELECT 1 FROM mysql.procs_priv WHERE User NOT IN ($managed,'root') AND Db=DATABASE()
            UNION ALL SELECT 1 FROM information_schema.PROCESSLIST WHERE BINARY USER<>'root'")->num_rows;
    }

    /** Only for a newly imported offline database. Restoration cannot establish trust. */
    public static function resetAfterRestore(\mysqli $db, string $prefix): void
    {
        if ((int)$db->query('SELECT @@in_transaction OR NOT @@autocommit')->fetch_column()) throw new \RuntimeException('OTIZ_TRANSACTION_ACTIVE');
        $lock=MariaDbMigrationLock::acquire($db,$prefix);
        if ($lock===null) throw new \RuntimeException('OTIZ_MIGRATION_BUSY');
        try {
            if (!InspectionHistoryVersionSchemaMigration::isCompleteCompatible($db,$prefix)) {
                throw new \RuntimeException('OTIZ_RESTORE_SCHEMA_MISMATCH');
            }
            self::resetCounters($db,$prefix,null);
        } finally { MariaDbMigrationLock::release($db,$lock); }
    }

    private static function resetCounters(\mysqli $db, string $prefix, ?string $generation): void
    {
        $db->begin_transaction();
        try {
            $db->query("DELETE FROM `{$prefix}fm2_checklist_generation`");
            if ($generation!==null) {
                $db->query("INSERT INTO `{$prefix}fm2_checklist_generation` (singleton,generation) VALUES (1,UNHEX('$generation'))");
            }
            $version=$generation===null ? 'NULL' : '0';
            $db->query("UPDATE `{$prefix}fm2_checklist_revisions` SET history_version=$version");
            $db->commit();
        } catch (\Throwable $error) { $db->rollback(); throw $error; }
    }
}
