<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final class FactoryNumberTargetValue
{
    public static function isMissing(mixed $value): bool
    {
        return $value===null||$value===0||(is_string($value)&&in_array(trim($value),['','0'],true));
    }
}
