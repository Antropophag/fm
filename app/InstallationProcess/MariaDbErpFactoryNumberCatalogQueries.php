<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Exact read-only ERP catalog query ownership for the diagnostic factory-number source. */
final class MariaDbErpFactoryNumberCatalogQueries
{
    private const DOCUMENT_START = "'20240101'";
    // Select numbers first: all surveys, orders and lines for each number must compete for identity.
    private const NUMBER_SCOPE = "IN (SELECT RTRIM(doc.Номер) FROM [1c-custom].[BI_DОпросный_листID] doc"
        ." WHERE NULLIF(RTRIM(doc.Номер),'') IS NOT NULL AND doc.Дата >= ".self::DOCUMENT_START
        // Keep OPENJSON independent of the survey scan: a correlated OR can time out on SQL Server.
        ." UNION ALL SELECT CONVERT(nvarchar(128),[value]) FROM OPENJSON(CAST(? AS nvarchar(max))))";
    private const SURVEY_SCOPE = 'RTRIM(o.Номер) '.self::NUMBER_SCOPE;
    private const ORDER_SCOPE = 'RTRIM(s.Номер) '.self::NUMBER_SCOPE;
    private const LINE_SCOPE = 'EXISTS(SELECT 1 FROM [1c-erp].[BI_DЗаказКлиентаID] s WHERE s.Ссылка=l.Ссылка AND '.self::ORDER_SCOPE.')';

    public static function survey():string
    {
        return "SELECT CAST(o.Ссылка AS varchar(36)) survey_id,o.Номер number,o.ПометкаУдаления deleted,o.ТестовыйЗаказ test_order,o.Проведен posted,CONVERT(varchar(33),o.ДатаПоследнегоИзменения,126) modified_at,o.Адрес_установки address,o.ДляФонда_АдресБезПодъезда separate_address,o.ДляФонда_Подъезд entrance,CAST(o.АдресПоКлассификаторуФИАС AS varchar(36)) address_ref,CAST(o.Грузоподъемность AS varchar(36)) capacity_ref,CAST(o.Скорость AS varchar(36)) speed_ref,CAST(o.Количество_остановок AS varchar(36)) stops_ref,CAST(o.Договор AS varchar(36)) contract_ref,CAST(o.Модель AS varchar(36)) model_ref,o.Проект project,o.Ширина_шахты shaft_width,o.Глубина_шахты shaft_depth,o.Высота_подъема rise,o.КлючСвязиTFlexDOCs tflex_key,CASE WHEN o.Дата >= ".self::DOCUMENT_START." THEN 1 ELSE 0 END in_period FROM [1c-custom].[BI_DОпросный_листID] o WHERE ".self::SURVEY_SCOPE." ORDER BY o.Номер,o.Ссылка";
    }
    public static function surveyCount():string
    {
        return "SELECT COUNT(*) n FROM [1c-custom].[BI_DОпросный_листID] o WHERE ".self::SURVEY_SCOPE;
    }
    public static function orders():string
    {
        return "SELECT CAST(s.Ссылка AS varchar(36)) erp_id,RTRIM(s.Номер) number,s.ПометкаУдаления deleted,s.Проведен posted,CAST(s.Статус AS varchar(36)) status_ref,e.Наименование status_label,CONVERT(varchar(33),s.Дата,126) order_date,CONVERT(varchar(33),s.ДатаОтгрузки,126) shipment_at,CONVERT(varchar(33),s.shlz_ПланируемаяДатаПроизводства,126) planned_production_at,CONVERT(varchar(10),s.shlz_ДатаАктаПриемкиОборудования,23) acceptance_date,CAST(s.Договор AS varchar(36)) contract_ref,s.АдресДоставки address,s.АдресДоставкиЗначенияПолей address_fields,s.АдресДоставкиЗначение address_value,t.Наименование order_type FROM [1c-erp].[BI_DЗаказКлиентаID] s LEFT JOIN [1c-erp].[BI_Eshlz_ТипЗаказаID] t ON t.Ссылка=s.shlz_ТипЗаказа LEFT JOIN [1c-erp].[BI_EСтатусыЗаказовКлиентовID] e ON e.Ссылка=s.Статус WHERE ".self::ORDER_SCOPE." ORDER BY s.Номер,s.Ссылка";
    }
    public static function ordersCount():string
    {
        return "SELECT COUNT(*) n FROM [1c-erp].[BI_DЗаказКлиентаID] s WHERE ".self::ORDER_SCOPE;
    }
    public static function models():string
    {
        return 'SELECT CAST(Ссылка AS varchar(36)) id,Наименование name,НаименованиеВERP erp_name,CAST(Грузоподъемность AS varchar(36)) capacity_ref,CAST(Скорость AS varchar(36)) speed_ref FROM [1c-custom].[BI_RМоделиЛифта] ORDER BY Ссылка';
    }
    public static function orderLines():string
    {return "SELECT CAST(l.Ссылка AS varchar(36)) order_id,CAST(l.ИдентификаторСтроки AS varchar(36)) line_id,CAST(l.Номенклатура AS varchar(36)) item_id,CAST(l.Характеристика AS varchar(36)) characteristic_id,CONVERT(varchar(80),l.Количество) quantity,l.Отменено cancelled,CAST(l.ПричинаОтмены AS varchar(36)) cancellation_reason_ref,l.НомерСтроки line_number,CAST(l.КодСтроки AS varchar(36)) line_code FROM [1c-erp].[BI_DЗаказКлиента_ТабличнаяЧасть_ТоварыID] l WHERE ".self::LINE_SCOPE." ORDER BY l.Ссылка,l.ИдентификаторСтроки";}
    public static function orderLinesCount():string
    {return "SELECT COUNT(*) n FROM [1c-erp].[BI_DЗаказКлиента_ТабличнаяЧасть_ТоварыID] l WHERE ".self::LINE_SCOPE;}
}
