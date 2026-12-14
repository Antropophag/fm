# Исправление запуска ERP factory numbers в production

Владелец поручил поставить функцию в production через GitLab; после успешной выкладки кода выявлен пропуск подключения Jobs configuration. Продолжение15.12.2026 закрывает этот bounded delivery defect. Root — автор регрессий и исправления; owner override проектных gates сохраняется. Полный local make test/verify запрещён, GitHub CI обязателен перед promotion.

Контракт ERP-FACTORY-PRODUCTION-ACTIVATION-001: production/runtime Compose передают обоим Jobs процессам явный путь `/home/fmonitor/.local/state/fmonitor2/factory-number/runtime.json`. Файл находится в существующем persistent state volume и включается в backup/restore. Отсутствие файла означает disabled; присутствующий некорректный файл отклоняется. Допустим только JSON object с version=1, scopeKey (SHA256), ownerEmail и dictionaryEvidence. Существующие явные переменные окружения сохраняют приоритет. Никаких credentials в этом документе или Git нет.

Активация: подготовить полный текущий production snapshot через existing application owners, проверить shadow без изменения FM, затем атомарно установить config0600 и перезапустить scheduler после доставки кода. Daily02:00 Europe/Moscow, все пустые номера, exact capacity/speed, explicit stops only; DaData/LLM отсутствуют. Первый штатный job обязан завершиться, создавая только допустимые blank-only события и письмо владельцу. Проверить replay и сохранность остальных полей. UI получает существующее отдельное право сличения для владельца.

Регрессии: новый процесс читает постоянные настройки; отсутствие/повреждение/чужая версия/лишний ключ/некорректный scope/email/dictionary/symlink; явное env override; реальная интерполяция обоих Compose. Исходная реализация дала RED, исправление прошло обе focused проверки.
