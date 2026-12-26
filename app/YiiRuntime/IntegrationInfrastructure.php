<?php
declare(strict_types=1);

namespace FMonitor2\YiiRuntime;

use FMonitor2\Jobs\SmtpConfiguration;
use FMonitor2\Runtime\RuntimeBuildIdentity;
use FMonitor2\Runtime\RuntimeConfiguration;
use yii\db\Connection;

/** Local, read-only checks. Never expose connection settings, paths or exceptions. */
final class IntegrationInfrastructure
{
    public static function read(Connection $db, array $environment): array
    {
        $build = null;
        if (!empty($environment['FMONITOR_RUNTIME_BUILD_ID_FILE'])) {
            try {
                $build = substr(RuntimeBuildIdentity::read(RuntimeConfiguration::fromEnvironment($environment)), 0, 12);
            } catch (\Throwable) {
                // No verified build identity on this installation.
            }
        }
        $services = [];
        try {
            $version = $db->getServerVersion();
            $release = preg_match('/(?:5\.5\.5-)?(\d+\.\d+\.\d+)/', $version, $match) ? $match[1] : '';
            $services['База данных'] = ['green', 'На связи', (stripos($version, 'MariaDB') !== false ? 'MariaDB ' : 'MySQL ').$release];
        } catch (\Throwable) {
            $services['База данных'] = ['pink', 'Нет ответа', 'Не удалось получить версию СУБД'];
        }
        $root = $environment['FMONITOR_ARTIFACT_STORAGE_ROOT'] ?? '';
        $services['Файловое хранилище'] = self::storage($root);
        try {
            $mail = ['neutral', 'Не настроена', 'Отправка писем отключена'];
            if (SmtpConfiguration::isConfigured($environment)) {
                SmtpConfiguration::fromEnvironment($environment);
                $mail = ['source-blue', 'Настроена', 'TLS · без проверки доставки'];
            }
        } catch (\Throwable) {
            $mail = ['orange', 'Ошибка настроек', 'Проверьте параметры SMTP'];
        }
        $services['Почта SMTP'] = $mail;
        return ['services'=>$services, 'build'=>$build, 'checkedAt'=>gmdate(DATE_ATOM)];
    }

    private static function storage(string $root): array
    {
        if ($root === '') return ['neutral', 'Нет данных', 'Хранилище не задано'];
        if (!str_starts_with($root, '/') || is_link($root) || !is_dir($root) || !is_readable($root) || !is_executable($root)) {
            return ['pink', 'Недоступно', 'Нет доступа к каталогу'];
        }
        $free = @disk_free_space($root);
        $total = @disk_total_space($root);
        $space = $free !== false && $total > 0
            ? 'Свободно '.self::size($free).' из '.self::size($total)
            : 'Объём неизвестен';
        if (!is_writable($root)) return ['orange', 'Только чтение', $space];
        if ($free === 0.0) return ['pink', 'Нет места', $space];
        return ['green', 'Доступно', $space];
    }

    private static function size(float $bytes): string
    {
        $unit = $bytes >= 1073741824 ? 3 : 2;
        return number_format($bytes / (1024 ** $unit), 1, ',', ' ').($unit === 3 ? ' ГБ' : ' МБ');
    }
}
