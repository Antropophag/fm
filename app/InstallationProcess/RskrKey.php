<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class RskrKey
{
    public static function scope(string $contract, string $year): string
    {
        return self::digest([$contract, $year]);
    }

    public static function object(string $scope, string $reg, string $unom): string
    {
        return self::digest([$scope, $reg, $unom]);
    }

    public static function sources(string $format, array $sources): string
    {
        ksort($sources, SORT_STRING);
        // v3 может добавлять операции к тем же четырём книгам. Старые идентификаторы не меняются.
        return self::digest($format === RskrHistoryInput::V3 ? [$format, $sources] : $sources);
    }

    private static function digest(array $parts): string
    {
        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
