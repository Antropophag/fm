<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class FactoryNumberReconciliationNotificationRenderer
{
    public static function render(array $problems):array
    {
        $count=count($problems);$subject="Сверка заводских номеров: новых или изменённых проблем — {$count}";
        $labels=['stops-required'=>'Укажите количество остановок в ФМ2','source-failure'=>'Не удалось обновить данные 1С','source-unavailable'=>'Источник 1С недоступен','source-not-ready'=>'Данные источника требуют подтверждения','ambiguous-equipment'=>'Не удалось однозначно определить оборудование','ambiguous'=>'Оборудование неразличимо','parameter-conflict'=>'Характеристики различаются','dictionary-unknown'=>'Нужна расшифровка характеристик 1С','order-not-qualified'=>'Связь заказа с оборудованием не подтверждена','address-reference-conflict'=>'Адрес и привязка дома противоречат друг другу','no-candidate'=>'Строка 1С по адресу не найдена','waiting-order'=>'Ожидается заказ 1С'];
        $lines=[$subject,''];$items=[];
        foreach(array_slice($problems,0,50)as$problem){$data=$problem['data'];$label=(string)($data['fm']['address']??$data['address']??$data['objectId']??$data['sourceKey']??'Источник 1С');if(($data['entrance']??'')!=='')$label.=', подъезд '.$data['entrance'];$kind=$labels[str_replace('_','-',(string)$data['kind'])]??'Требуется сличение';$url=$data['summaryUrl']??null;$valid=is_string($url)&&str_starts_with($url,'https://')&&filter_var($url,FILTER_VALIDATE_URL)!==false;$lines[]="• {$label}: {$kind}".($valid?"\n  ".$url:'');$title=self::escape($label);if($valid)$title='<a href="'.self::escape($url).'">'.$title.'</a>';$items[]='<li><strong>'.$title.'</strong>: '.self::escape($kind).'</li>';}
        if($count>50)$lines[]='Показаны первые 50 проблем. Полная очередь доступна на административной странице.';
        return['subject'=>$subject,'text'=>implode("\n",$lines),'html'=>'<p>'.self::escape($subject).'</p><ul>'.implode('',$items).'</ul>'.($count>50?'<p>Показаны первые 50 проблем. Полная очередь доступна на административной странице.</p>':'')];
    }
    private static function escape(string$value):string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
}
