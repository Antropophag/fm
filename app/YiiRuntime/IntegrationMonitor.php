<?php
declare(strict_types=1);
namespace FMonitor2\YiiRuntime;

/** Each external boundary points to a real status panel. No credentials or network clients here. */
final class IntegrationMonitor
{
    public const SOURCES = [
        'documents'=>['Документация','Документация Битрикс',['NativeBitrixOrderDocumentDelivery','bitrix.order-document-links.sync','BITRIX_ORDER_DOCUMENT_WEBHOOK']],
        'workforce'=>['Кадры','Кадры Битрикс',['DeliveryCurlAttempt','DeliveryCredentials','workforce.sync','BITRIX_WEBHOOK']],
        'equipment'=>['Готовность и отгрузки','1С ERP · Готовность и отгрузки',['MariaDbSqlServerEquipmentFactsTransport','erp.equipment-facts.sync','ERP']],
        'addresses'=>['Сверка адресов','1С ERP · Сверка адресов',['erp.factory-number.reconcile','erp.factory_number.reconcile']],
        'mail'=>['Рассылки','Почтовые рассылки',['SmtpTransport','outbox.dispatch','SMTP']],
        'osticket'=>['Рекламации','osTicket · Рекламации',['OsTicketClient','osticket.sync','OSTICKET']],
    ];
}
