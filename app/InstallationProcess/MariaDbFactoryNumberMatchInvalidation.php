<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class MariaDbFactoryNumberMatchInvalidation
{
    public static function afterObjectChange(\mysqli$db,string$prefix):void
    {
        if(strlen($prefix)>25||preg_match('/^[A-Za-z0-9_]*$/D',$prefix)!==1)throw new\InvalidArgumentException();
        $active=(int)$db->query('SELECT @@in_transaction')->fetch_column();if($active!==1)throw new\LogicException('OWNER_TRANSACTION_REQUIRED');
        $heads=$db->query("SELECT scope_key,revision FROM `{$prefix}fm2_factory_match_heads` ORDER BY BINARY scope_key FOR UPDATE")->fetch_all(MYSQLI_ASSOC);
        foreach($heads as$head){$scope=$head['scope_key'];$revision=(int)$head['revision']+1;$s=$db->prepare("UPDATE `{$prefix}fm2_factory_match_heads` SET revision=? WHERE scope_key=? AND revision=?");$s->execute([$revision,$scope,(int)$head['revision']]);if($s->affected_rows!==1)throw new\RuntimeException('HEAD_CHANGED');
            $s=$db->prepare("INSERT INTO `{$prefix}fm2_factory_match_rematch`(scope_key,requested_revision,completed_revision,lease_owner,lease_until_utc)VALUES(?,?,0,NULL,NULL) ON DUPLICATE KEY UPDATE requested_revision=VALUES(requested_revision)");$s->execute([$scope,$revision]);}
    }
}
