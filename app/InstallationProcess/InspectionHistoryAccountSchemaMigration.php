<?php

declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Fresh installation and the separate, offline restriction of an exact direct runtime. */
final class InspectionHistoryAccountSchemaMigration
{
    public static function install(\mysqli $db, string $prefix, string $legacy, array $names, #[\SensitiveParameter] array $passwords): bool
    {
        if ((int)$db->query('SELECT @@in_transaction OR NOT @@autocommit')->fetch_column()) return false;
        $lock = MariaDbMigrationLock::acquire($db, $prefix);
        if ($lock === null) return false;
        try {
            $plan = self::plan($db, $prefix, $legacy, $names);
            if ($plan === null) return false;
            [$grants, $routines] = $plan;
            foreach (['runtime','import'] as $profile) {
                if (!is_string($passwords[$profile] ?? null) || strlen($passwords[$profile]) < 16) return false;
            }
            foreach ($names as $user) {
                if ($db->query("SELECT 1 FROM mysql.global_priv WHERE User='$user'")->num_rows) {
                    return self::ready($db, $prefix, $legacy, $names)
                        && self::matchesSecret($db,$names['runtime'],$passwords['runtime'])
                        && self::matchesSecret($db,$names['import'],$passwords['import']);
                }
            }
            // Provision behind locked logins. A partial failure requires explicit
            // operator cleanup, never an implicit GRANT to an unknown principal.
            self::provision($db,$names,$passwords,$grants,$routines);
            if (!self::verify($db, $names, $grants, $routines, true)) return false;
            foreach (['runtime','import'] as $profile) {
                $db->query('ALTER USER '.self::account($profile, $names[$profile]).' ACCOUNT UNLOCK');
            }
            return self::verify($db, $names, $grants, $routines, false);
        } finally {
            MariaDbMigrationLock::release($db, $lock);
        }
    }

    private static function provision(\mysqli $db, array $names, #[\SensitiveParameter] array $passwords,
        array $grants, array $routines): void
    {
        foreach ($names as $profile => $user) {
            $account = self::account($profile, $user);
            $auth = $profile === 'owner' ? '' : " IDENTIFIED BY '".$db->real_escape_string($passwords[$profile])."'";
            $db->query("CREATE USER $account$auth ACCOUNT LOCK");
        }
        foreach ($routines as $definition) $db->query($definition);
        foreach ($grants as $profile => $objects) {
            self::grant($db,self::account($profile,$names[$profile]),$objects);
        }
    }

    private static function grant(\mysqli $db, string $account, array $objects): void
    {
        foreach ($objects as $object => $rights) {
            $db->query('GRANT '.implode(', ', $rights)." ON $object TO $account");
        }
    }

    /** Require distinct native credentials, including no reuse of an administrator or other login. */
    private static function credentials(\mysqli $db, array $names, #[\SensitiveParameter] array $passwords, bool $installed): bool
    {
        if (count($passwords)!==3 || count(array_unique($passwords))!==3) return false;
        $check=$db->prepare("SELECT User,Host,IF(BINARY JSON_VALUE(Priv,'$.authentication_string')=BINARY ?
                AND COALESCE(JSON_VALUE(Priv,'$.ssl_type'),0)=0
                AND COALESCE(JSON_VALUE(Priv,'$.max_user_connections'),0)>=0,'Y','N')
            FROM mysql.global_priv WHERE JSON_SEARCH(Priv,'one',?) IS NOT NULL");
        foreach (['runtime','import','repair'] as $profile) {
            $secret=$passwords[$profile]??null;
            if (!is_string($secret) || strlen($secret)<16 || trim($secret)!==$secret || strpbrk($secret,"\r\n\0")!==false) return false;
            // mysql_native_password verifier only; never put the password into a SELECT or its log.
            $digest='*'.strtoupper(sha1(sha1($secret,true)));
            $check->execute([$digest,$digest]);
            $expected=$installed || $profile==='runtime' ? [[$names[$profile],'%','Y']] : [];
            if ($check->get_result()->fetch_all()!==$expected) return false;
        }
        return true;
    }

    /** Called under the offline maintenance lock. No DDL, even for an absent profile. */
    public static function checkDirect(\mysqli $db, string $p, string $legacy, array $names, string $repair,
        #[\SensitiveParameter] array $passwords): bool
    {
        return self::directPlan($db,$p,$legacy,$names,$repair,$passwords,false)!==null;
    }

    private static function directPlan(\mysqli $db, string $p, string $legacy, array $names, string $repair,
        #[\SensitiveParameter] array $passwords, bool $expanded): ?array
    {
        $plan=self::plan($db,$p,$legacy,$names,beforeExpansion:!$expanded);
        if (!$plan || !preg_match('/\A[a-zA-Z0-9_]{1,80}\z/',$repair)) return null;
        $schema=$db->query('SELECT DATABASE()')->fetch_column();
        $reserved="'{$names['import']}','{$names['owner']}','$repair'";
        if ($db->query("SELECT 1 FROM mysql.global_priv WHERE User IN ($reserved)
            UNION ALL SELECT 1 FROM mysql.db WHERE User IN ($reserved)
            UNION ALL SELECT 1 FROM mysql.tables_priv WHERE User IN ($reserved)
            UNION ALL SELECT 1 FROM mysql.columns_priv WHERE User IN ($reserved)
            UNION ALL SELECT 1 FROM mysql.procs_priv WHERE User IN ($reserved)
            UNION ALL SELECT 1 FROM mysql.proxies_priv WHERE User IN ($reserved) OR Proxied_user IN ($reserved)
            UNION ALL SELECT 1 FROM mysql.proc WHERE db=DATABASE() OR SUBSTRING_INDEX(definer,'@',1) IN ($reserved)
            UNION ALL SELECT 1 FROM information_schema.TRIGGERS WHERE SUBSTRING_INDEX(DEFINER,'@',1) IN ($reserved)
            UNION ALL SELECT 1 FROM information_schema.VIEWS WHERE SUBSTRING_INDEX(DEFINER,'@',1) IN ($reserved)")->num_rows) return null;
        if ($expanded && $db->query("SELECT 1 FROM `{$p}fm2_checklist_generation`
            UNION ALL SELECT 1 FROM `{$p}fm2_checklist_revisions` WHERE history_version IS NOT NULL LIMIT 1")->num_rows) return null;
        $direct=["`$schema`.*"=>['SELECT','INSERT','UPDATE','DELETE']];
        if (!self::verify($db,['runtime'=>$names['runtime']],['runtime'=>$direct],[],false)
            || !self::credentials($db,$names+['repair'=>$repair],$passwords,false)) return null;
        return [$plan[0],$plan[1],$direct];
    }

    /** Only after the maintenance preflight. Stage all grants while locked, including
     * the original schema grant, so only one REVOKE remains at the cutover. */
    public static function stageDirect(\mysqli $db, string $p, string $legacy, array $names, string $repair,
        #[\SensitiveParameter] array $passwords): bool
    {
        $plan=self::directPlan($db,$p,$legacy,$names,$repair,$passwords,true);
        if (!$plan) return false;
        [$grants,$routines,$direct]=$plan;
        $db->query("ALTER USER '{$names['runtime']}'@'%' ACCOUNT LOCK");
        $names['repair']=$repair;
        self::provision($db,array_diff_key($names,['runtime'=>true]),$passwords,
            array_diff_key($grants,['runtime'=>true]),$routines);
        $grants['repair']=[];
        // A connection admitted between preflight and ACCOUNT LOCK must not
        // inherit any of the new grants. Never silently kill or adopt it.
        $staged=['runtime'=>$direct]+$grants;
        if (!self::verify($db,$names,$staged,$routines,true) || !self::credentials($db,$names,$passwords,true)) return false;
        self::grant($db,self::account('runtime',$names['runtime']),array_diff_key($grants['runtime'],$direct));
        $staged['runtime']+=$grants['runtime'];
        return self::verify($db,$names,$staged,$routines,true);
    }

    public static function converted(\mysqli $db, string $p, string $legacy, array $names, string $repair,
        #[\SensitiveParameter] array $passwords, bool $locked): bool
    {
        $plan=self::plan($db,$p,$legacy,$names);
        if (!$plan || !preg_match('/\A[a-zA-Z0-9_]{1,80}\z/',$repair)) return false;
        $names['repair']=$repair;
        return self::verify($db,$names,$plan[0]+['repair'=>[]],$plan[1],$locked)
            && self::credentials($db,$names,$passwords,true);
    }

    private static function matchesSecret(\mysqli $db, string $user, #[\SensitiveParameter] string $password): bool
    {
        $check = $db->prepare("SELECT BINARY JSON_VALUE(Priv,'$.authentication_string')=BINARY PASSWORD(?)
            FROM mysql.global_priv WHERE User=? AND Host='%'");
        $check->execute([$password,$user]);
        return (int)$check->get_result()->fetch_column() === 1;
    }

    /** No inherited or active permissions on the named maintenance login at installation. */
    public static function installRepair(\mysqli $db, string $user, #[\SensitiveParameter] string $password): bool
    {
        if (!preg_match('/\A[a-zA-Z0-9_]{1,80}\z/',$user) || strlen($password)<16
            || (int)$db->query("SELECT @@in_transaction OR NOT @@autocommit OR FIND_IN_SET('NO_BACKSLASH_ESCAPES',@@sql_mode)")->fetch_column()) return false;
        if (!$db->query("SELECT 1 FROM mysql.global_priv WHERE User='$user'")->num_rows) {
            $quoted=$db->real_escape_string($password);
            $db->query("CREATE USER '$user'@'%' IDENTIFIED BY '$quoted' ACCOUNT LOCK");
        }
        $rows=$db->query("SELECT Host,JSON_VALUE(Priv,'$.access'),JSON_VALUE(Priv,'$.account_locked'),
            JSON_VALUE(Priv,'$.plugin'),JSON_EXISTS(Priv,'$.auth_or') FROM mysql.global_priv WHERE User='$user'")->fetch_all();
        return $rows===[['%','0','1','mysql_native_password','0']] && self::matchesSecret($db,$user,$password)
            && !$db->query("SELECT 1 FROM mysql.db WHERE User='$user'
                UNION ALL SELECT 1 FROM mysql.roles_mapping WHERE User='$user'
                UNION ALL SELECT 1 FROM mysql.proxies_priv WHERE User='$user' OR Proxied_user='$user'
                UNION ALL SELECT 1 FROM mysql.tables_priv WHERE User='$user'
                UNION ALL SELECT 1 FROM mysql.columns_priv WHERE User='$user'
                UNION ALL SELECT 1 FROM mysql.procs_priv WHERE User='$user'
                UNION ALL SELECT 1 FROM information_schema.PROCESSLIST WHERE USER='$user'")->num_rows;
    }

    /** Exact managed profiles only. Not a substitute for checking other principals and topology. */
    public static function ready(\mysqli $db, string $prefix, string $legacy, array $names, bool $stopped = false): bool
    {
        $plan = self::plan($db, $prefix, $legacy, $names);
        return $plan !== null && self::verify($db, $names, $plan[0], $plan[1], $stopped);
    }

    /** Offline update only: accept exactly the previous or the current profile. */
    public static function upgradeRskrBindings(\mysqli $db, string $prefix, string $legacy, array $names,
        #[\SensitiveParameter] string $runtimePassword): bool
    {
        $lock = MariaDbMigrationLock::acquire($db, $prefix);
        if ($lock === null) return false;
        try {
            $plan = self::plan($db, $prefix, $legacy, $names);
            if ($plan === null || !RskrBindingSchemaMigration::isCompleteCompatible($db, $prefix)) return false;
            [$current, $routines] = $plan;
            $table = '`'.$db->query('SELECT DATABASE()')->fetch_column()."`.`{$prefix}fm2_rskr_binding_events`";
            if (($current['runtime'][$table] ?? null) !== ['REFERENCES', 'INSERT']) return false;
            if (self::verify($db, $names, $current, $routines, false)) return true;
            $previous = $current;
            $previous['runtime'][$table] = ['REFERENCES'];
            if (!self::verify($db, $names, $previous, $routines, false)
                || !self::matchesSecret($db, $names['runtime'], $runtimePassword)) return false;
            self::grant($db, self::account('runtime', $names['runtime']), [$table => ['INSERT']]);
            return self::ready($db, $prefix, $legacy, $names);
        } finally {
            MariaDbMigrationLock::release($db, $lock);
        }
    }

    private static function account(string $profile, string $user): string
    {
        return "'$user'@'".($profile === 'owner' ? 'localhost' : '%')."'";
    }

    /** Only for a stopped downgrade; the caller checks the exact DDL prefix. */
    public static function rollbackReady(\mysqli $db, string $prefix, string $legacy, array $names): bool
    {
        $plan = self::plan($db,$prefix,$legacy,$names,true);
        return $plan !== null && self::verify($db,$names,$plan[0],$plan[1],true);
    }

    private static function plan(\mysqli $db, string $p, string $legacy, array $names, bool $rollback=false, bool $beforeExpansion=false): ?array
    {
        IdentityAccessDefinitionSchemaMigration::assertPrefix($p);
        IdentityAccessDefinitionSchemaMigration::assertPrefix($legacy);
        $schema = $db->query('SELECT DATABASE()')->fetch_column();
        if (!isset($names['runtime'],$names['import'],$names['owner']) || count($names)!==3
            || count(array_unique($names))!==3 || !preg_match('/\A[a-zA-Z0-9_]+\z/', (string)$schema)) return null;
        foreach ($names as $user) if (!preg_match('/\A[a-zA-Z0-9_]{1,80}\z/', $user)) return null;
        // PROCESSLIST silently omits other principals without PROCESS. Require
        // direct authority rather than guessing from an empty result or a role.
        if (!$db->query("SELECT 1 FROM information_schema.USER_PRIVILEGES WHERE PRIVILEGE_TYPE='PROCESS'
            AND BINARY GRANTEE=BINARY CONCAT(QUOTE(SUBSTRING_INDEX(CURRENT_USER(),'@',1)),'@',QUOTE(SUBSTRING_INDEX(CURRENT_USER(),'@',-1)))")->num_rows) return null;
        if ((int)$db->query("SELECT @@in_transaction OR NOT @@autocommit OR @@lower_case_table_names<>0
            OR FIND_IN_SET('NO_BACKSLASH_ESCAPES',@@sql_mode) OR NOT FIND_IN_SET('STRICT_TRANS_TABLES',@@sql_mode)
            OR @@character_set_client<>'utf8mb4'")->fetch_column()) return null;
        // A trigger on an ordinary writable table can execute with another
        // definer's privileges. Cascades bypass the procedure just as directly.
        $guards = [];
        foreach ([
            'factory_link_events'=>['factory_number_link_events','FACTORY_LINK_APPEND_ONLY'],
            'factory_link_receipts'=>['factory_number_link_receipts','FACTORY_LINK_APPEND_ONLY'],
            'ef_history'=>['equipment_fact_history','EQUIPMENT_FACT_HISTORY_APPEND_ONLY'],
            'object_detail_events'=>['object_detail_edit_events','OBJECT_DETAIL_EVENTS_APPEND_ONLY'],
        ] as $name=>[$table,$message]) {
            foreach (['UPDATE','DELETE'] as $verb) {
                $guards[$p.$name.'_no_'.strtolower($verb)] = [$p.'fm2_'.$table,$verb,'BEFORE',"SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='$message'"];
            }
        }
        foreach ($db->query('SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,EVENT_MANIPULATION,ACTION_TIMING,ACTION_STATEMENT
            FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()')->fetch_all() as $trigger) {
            $name = array_shift($trigger);
            if (in_array($name,[$p.'otiz_fund_INSERT',$p.'otiz_fund_UPDATE',$p.'otiz_fund_DELETE',
                $p.'otiz_display_INSERT',$p.'otiz_display_UPDATE'],true)) continue; // validated below
            if (($guards[$name] ?? null) !== $trigger) return null;
            unset($guards[$name]);
        }
        if ($guards) return null;
        OtizDisplayProjectionSchemaMigration::assertCompatible($db,$p);
        if ($db->query("SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
                WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME IN ('{$p}fm2_checklist_revisions',
                    '{$p}fm2_checklist_operations','{$p}fm2_checklist_operation_installers','{$p}fm2_checklist_generation')
                AND (UPDATE_RULE NOT IN ('NO ACTION','RESTRICT') OR DELETE_RULE NOT IN ('NO ACTION','RESTRICT'))
            UNION ALL SELECT 1 FROM information_schema.EVENTS WHERE EVENT_SCHEMA=DATABASE()")->num_rows) return null;
        $tables = array_flip(array_column($db->query("SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetch_all(MYSQLI_NUM), 0));
        if ($beforeExpansion) {
            if (!InspectionPhotoContentIndexSchemaMigration::isCompleteCompatible($db,$p)
                || isset($tables[$p.'fm2_checklist_generation'])
                || in_array('history_version',array_column(MariaDbSchemaInspector::columns($db,$p.'fm2_checklist_revisions'),'COLUMN_NAME'),true)) return null;
        } elseif (!$rollback && !InspectionHistoryVersionSchemaMigration::isCompleteCompatible($db,$p)) return null;
        if ($rollback) $tables[$p.'fm2_checklist_generation'] = true;
        $q = "`$schema`.";
        $revision = $q."`{$p}fm2_checklist_revisions`";
        $init = 'INSERT(installation_case_id,revision_no,updated_at)';
        // CHECK_CONSTRAINTS requires schema SELECT on MariaDB 11.4. Escape
        // database wildcards; reject views that could cross the dedicated schema.
        if ($db->query('SELECT 1 FROM information_schema.VIEWS WHERE TABLE_SCHEMA=DATABASE()')->num_rows) return null;
        $scope = '`'.str_replace('_','\\_', $schema).'`.*';
        $runtime = [$scope=>['SELECT']];
        foreach (InspectionRuntimeGrantsSchemaMigration::tables($p,$legacy) as $table => $rights) {
            if (in_array($table,[$p.'fm2_checklist_operations',$p.'fm2_checklist_operation_installers',
                $p.'fm2_checklist_revisions',$p.'fm2_checklist_generation'],true)) return null;
            if (isset($tables[$table])) $runtime[$q."`$table`"] = $rights;
        }
        // TABLE_CONSTRAINTS and REFERENTIAL_CONSTRAINTS also need a non-SELECT
        // table privilege. REFERENCES grants neither DML nor CREATE/ALTER.
        foreach ($tables as $table => $_) {
            $key = $q.'`'.$table.'`';
            if ((str_starts_with($table,$p.'fm2_') || str_starts_with($table,$legacy.'fm_'))
                && preg_match('/\A[a-zA-Z0-9_]+\z/', $table) && !isset($runtime[$key])) $runtime[$key] = ['REFERENCES'];
        }
        $import = [];
        foreach (['installation_cases','object_detail_edits','checklist_revisions','checklist_operations',
            'checklist_template_associations','checklist_template_snapshots'] as $suffix) {
            if (!isset($tables[$p.'fm2_'.$suffix])) return null;
            $import[$q."`{$p}fm2_$suffix`"] = ['SELECT'];
        }
        if (!isset($tables[$legacy.'fm_maintable'])) return null;
        $import[$q."`{$legacy}fm_maintable`"] = ['SELECT'];
        $owner = [
            $revision=>['SELECT',$init,'UPDATE(revision_no,updated_at,history_version)'],
            $q."`{$p}fm2_installation_cases`"=>['SELECT'],
            $q."`{$p}fm2_checklist_operations`"=>['INSERT'],
            $q."`{$p}fm2_checklist_operation_installers`"=>['INSERT'],
        ];
        $routines = [
            $p.'fm2_append_inspection'=>InspectionHistoryAppendSchemaMigration::definition($p,$names['owner']),
            $p.'fm2_import_inspection'=>InspectionHistoryAppendSchemaMigration::importDefinition($p,$names['owner']),
        ];
        $runtime["PROCEDURE $q`{$p}fm2_append_inspection`"] = ['EXECUTE'];
        $import["PROCEDURE $q`{$p}fm2_import_inspection`"] = ['EXECUTE'];
        foreach ($routines as $name => $_) $owner["PROCEDURE $q`$name`"] = ['EXECUTE'];
        if ($rollback) {
            foreach ($routines as $name=>$_) {
                if ($db->query("SELECT 1 FROM mysql.proc WHERE db=DATABASE() AND name='$name'")->num_rows) continue;
                $object = "PROCEDURE $q`$name`";
                unset($routines[$name],$runtime[$object],$import[$object],$owner[$object]);
            }
        }
        return [compact('runtime','import','owner'),$routines];
    }

    private static function verify(\mysqli $db, array $names, array $grants, array $routines, bool $locked): bool
    {
        foreach ($routines as $name => $sql) {
            $row = $db->query("SELECT param_list,body,definer,security_type,sql_data_access,character_set_client,
                FIND_IN_SET('STRICT_TRANS_TABLES',sql_mode) strict_mode FROM mysql.proc
                WHERE db=DATABASE() AND name='$name' AND type='PROCEDURE'")->fetch_assoc();
            if (!$row || $row['definer']!==$names['owner'].'@localhost' || $row['security_type']!=='DEFINER'
                || !$row['strict_mode'] || $row['character_set_client']!=='utf8mb4' || $row['sql_data_access']!=='MODIFIES_SQL_DATA'
                || !str_ends_with($sql,'('.$row['param_list'].") SQL SECURITY DEFINER MODIFIES SQL DATA\n".$row['body'])) return false;
        }
        foreach ($names as $profile => $user) {
            $host = $profile==='owner' ? 'localhost' : '%';
            $rows = $db->query("SELECT Host, JSON_VALUE(Priv,'$.access') access_mask,JSON_VALUE(Priv,'$.account_locked') locked,
                JSON_VALUE(Priv,'$.plugin') plugin, JSON_EXISTS(Priv,'$.auth_or') alternate,
                LENGTH(JSON_VALUE(Priv,'$.authentication_string')) AS password_length,
                JSON_VALUE(Priv,'$.password_last_changed') AS changed_at, UNIX_TIMESTAMP() AS db_now,
                IF(COALESCE(JSON_VALUE(Priv,'$.password_lifetime'),-1)=-1,@@default_password_lifetime,
                    JSON_VALUE(Priv,'$.password_lifetime')) AS lifetime
                FROM mysql.global_priv WHERE User='$user' OR User='' OR UPPER(User)='PUBLIC'")->fetch_all(MYSQLI_ASSOC);
            if (count($rows)!==1 || $rows[0]['Host']!==$host || $rows[0]['access_mask']!=='0'
                || (bool)$rows[0]['locked']!==($locked || $profile==='owner' || $profile==='repair') || $rows[0]['alternate']
                || $rows[0]['plugin']!=='mysql_native_password') return false;
            if ($profile==='owner' && (int)$rows[0]['password_length']!==0) return false;
            if ($profile!=='owner' && ((int)$rows[0]['password_length']!==41 || (int)$rows[0]['changed_at']<=0
                || ((int)$rows[0]['lifetime']!==0 && (int)$rows[0]['changed_at'] + 86400*(int)$rows[0]['lifetime'] <= (int)$rows[0]['db_now']))) return false;
            if ($db->query("SELECT 1 FROM mysql.roles_mapping WHERE User='$user'
                UNION ALL SELECT 1 FROM mysql.proxies_priv WHERE User='$user' OR Proxied_user='$user'
                UNION ALL SELECT 1 FROM information_schema.PROCESSLIST WHERE USER='$user'")->num_rows) return false;
            $expected = [];
            foreach ($grants[$profile] as $object => $rights) {
                foreach ($rights as $right) {
                    if (preg_match('/^(INSERT|UPDATE)\((.+)\)$/',$right,$match)) {
                        foreach (explode(',',$match[2]) as $column) $expected[] = "$object $match[1] $column";
                    } else $expected[] = "$object $right";
                }
            }
            $actual = [];
            foreach ($db->query("SELECT * FROM mysql.db WHERE User='$user'") as $grant) {
                if ($grant['Host']!==$host) return false;
                foreach ($grant as $field=>$value) {
                    if (str_ends_with($field,'_priv') && $value==='Y') {
                        $actual[] = '`'.$grant['Db'].'`.* '.strtoupper(substr($field,0,-5));
                    }
                }
            }
            $entries = $db->query("SELECT Host,Db,Table_name obj,Table_priv rights,'' col,'' kind FROM mysql.tables_priv WHERE User='$user'
                UNION ALL SELECT Host,Db,Table_name,Column_priv,Column_name,'' FROM mysql.columns_priv WHERE User='$user'
                UNION ALL SELECT Host,Db,Routine_name,Proc_priv,'',Routine_type FROM mysql.procs_priv WHERE User='$user'");
            foreach ($entries as $entry) {
                if ($entry['Host']!==$host) return false;
                $key = ($entry['kind'] ? $entry['kind'].' ' : '')."`{$entry['Db']}`.`{$entry['obj']}`";
                foreach (explode(',',$entry['rights']) as $right) {
                    if ($right!=='') $actual[] = $key.' '.strtoupper($right).($entry['col']==='' ? '' : ' '.$entry['col']);
                }
            }
            sort($expected); sort($actual);
            if ($expected!==$actual) return false;
        }
        return true;
    }
}
