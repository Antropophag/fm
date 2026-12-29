<?php
declare(strict_types=1);

namespace FMonitor2\InstallationProcess;

/** Единственная команда записи внешней сверки. Не изменяет монтажное дело. */
final class RskrHistoryApplication
{
    public function __construct(private MariaDbRskrHistoryStore $store) {}

    public function record(array $input): array
    {
        $received = gmdate('Y-m-d\TH:i:s\Z');
        try {
            $batch = RskrHistoryInput::validate($input, $received);
        } catch (\InvalidArgumentException) {
            return ['status'=>'invalid'];
        }
        return $this->store->append($batch, $received);
    }

    public function latestConfirmed(string $reg, string $unom, string $kind): ?array
    {
        return $this->store->latestConfirmed($reg, $unom, $kind);
    }
}
