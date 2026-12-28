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

    private static function digest(array $parts): string
    {
        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
