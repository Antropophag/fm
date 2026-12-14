<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Stable source-query facade for retained source adapters. */
final class ErpFactoryNumberCatalogQueries
{
    public static function survey():string{return MariaDbErpFactoryNumberCatalogQueries::survey();}
    public static function surveyCount():string{return MariaDbErpFactoryNumberCatalogQueries::surveyCount();}
    public static function orders():string{return MariaDbErpFactoryNumberCatalogQueries::orders();}
    public static function ordersCount():string{return MariaDbErpFactoryNumberCatalogQueries::ordersCount();}
    public static function models():string{return MariaDbErpFactoryNumberCatalogQueries::models();}
    public static function orderLines():string{return MariaDbErpFactoryNumberCatalogQueries::orderLines();}
    public static function orderLinesCount():string{return MariaDbErpFactoryNumberCatalogQueries::orderLinesCount();}
}
