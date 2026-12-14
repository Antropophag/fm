<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Forward-only runtime46: daily source, saved pages, assignments and notifications. */
final class FactoryNumberRuntimeSchemaMigration
{
    public static function apply(\mysqli$db,string$prefix):array
    {
        FactoryNumberReconciliationSchemaMigration::assertCompatible($db,$prefix);
        $changed=false;
        foreach([FactoryNumberProjectionSchemaMigration::class,FactoryNumberDailySchemaMigration::class,FactoryNumberNotificationSchemaMigration::class,FactoryNumberLinkSchemaMigration::class]as$owner){$r=$owner::apply($db,$prefix);$changed=$changed||($r['applied']??false);}
        return['applied'=>$changed,'schemaVersion'=>46];
    }
    public static function assertCompatible(\mysqli$db,string$prefix):void
    {
        foreach([FactoryNumberProjectionSchemaMigration::class,FactoryNumberDailySchemaMigration::class,FactoryNumberNotificationSchemaMigration::class,FactoryNumberLinkSchemaMigration::class]as$owner)$owner::assertCompatible($db,$prefix);
    }
}
