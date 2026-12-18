# Backup крупных расчётов — 18.12.2026

При поставке PR315 GitLab job6760 остановился на BACKUP_FAILED до provision. Новый расчёт248 содержит input10138414 + projection10173053 байт. Сервер уже принимает64МиБ, но mariadb-dump старого установленного образа использует16МиБ. Read-only выгрузка только строки248 в /dev/null воспроизвела Error2013/exit3; тот же вызов с --max-allowed-packet=64M завершился exit0. Места82ГиБ.

Предыдущие writers возвращены в штатном порядке scheduler→worker→php→web; внешний /health/ready HTTP200. При ручном ином порядке запуска внешний proxy возвращал502, хотя внутренние checks были healthy; это отдельная особенность существующей инфраструктуры, не повод менять сетевые настройки этой правкой.

Bounded fix: explicit64MiB для нового runtime dump/import; backup_core монтирует read-only client defaults в старый installed image, чтобы первый update мог сделать backup до обновления приложения. Старый image/source identity, database, schema, volume, backup manifest/checksums и порядок backup-before-provision сохраняются. Никакого bypass backup и реального restore поверх production.

Владелец отменил проектные гейты/ожидание долгогоCI в текущей сессии. Коррекция необходима для порученной последовательной поставки315→321. Focused shell/PHP/lifecycle и реальный read-only dump проверяются; успешный новый deploy отдельно подтверждает полный backup.
