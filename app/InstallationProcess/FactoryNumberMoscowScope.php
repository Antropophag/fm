<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Explicit geography only: an absent city never proves that an address is outside Moscow. */
final class FactoryNumberMoscowScope
{
    public static function classify(string $raw): string
    {
        $moscow=false;$otherCity=false;$otherRegion=false;
        foreach(explode(',',mb_strtolower($raw))as$part){
            $part=trim($part);
            if(preg_match('/^(?:(?:город|г\.?)\s*москва(?:\s|$)|москва(?:\s+г\.?)?$)/u',$part)){$moscow=true;continue;}
            if(preg_match('/^(?:(?:город\s+|г\.\s*|г\s+)[\p{L}][\p{L} .-]*|[\p{L}][\p{L} .-]*\s+г\.?)$/u',$part))$otherCity=true;
            if(preg_match('/^(?:[\p{L}][\p{L} .-]*\s+(?:область|обл\.?|край|республика|респ\.?|автономный округ|ао)|(?:республика|респ\.?)\s+[\p{L}][\p{L} .-]*)$/u',$part))$otherRegion=true;
        }
        if($moscow)return $otherRegion?'unknown':'moscow';
        return $otherCity||$otherRegion?'outside_moscow':'unknown';
    }
}
