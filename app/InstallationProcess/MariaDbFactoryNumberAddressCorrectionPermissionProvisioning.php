<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class MariaDbFactoryNumberAddressCorrectionPermissionProvisioning
{
    public static function apply(\mysqli $db, string $prefix): void
    {
        if (strlen($prefix)>25 || preg_match('/^[A-Za-z0-9_]*$/D',$prefix)!==1) throw new \InvalidArgumentException();
        $q=$db->prepare("SELECT role_id,status FROM `{$prefix}fm2_pilot_roles` WHERE BINARY code='erp_factory_reconciler'");$q->execute();$rows=$q->get_result()->fetch_all(MYSQLI_ASSOC);
        if ($rows===[]) {
            $q=$db->prepare("INSERT INTO `{$prefix}fm2_pilot_roles`(code,name,description,status,source_updated_at) VALUES('erp_factory_reconciler','Сверка заводских номеров','Ручное сличение адресов ERP',1,?)");
            $q->execute(['2026-12-14T12:00:00Z']);$role=(int)$db->insert_id;
            $q=$db->prepare("INSERT INTO `{$prefix}fm2_pilot_role_permissions`(role_id,permission) VALUES(?,'erp.factory_number.reconcile')");$q->execute([$role]);return;
        }
        if(count($rows)!==1||(int)$rows[0]['status']!==1)throw new \RuntimeException('ROLE_CONFLICT');$role=(int)$rows[0]['role_id'];
        $q=$db->prepare("SELECT permission FROM `{$prefix}fm2_pilot_role_permissions` WHERE role_id=? ORDER BY BINARY permission");$q->execute([$role]);
        if($q->get_result()->fetch_all(MYSQLI_ASSOC)!==[['permission'=>'erp.factory_number.reconcile']])throw new \RuntimeException('ROLE_CONFLICT');
    }
}
