# OTIZ-CALCULATION-PACKET-001

## Простыми словами

«Новый расчёт» должен сохранять текущий расчёт без SERVICE_UNAVAILABLE при превышении прежнего лимита SQL-пакета 16 МиБ. Оба поддерживаемых Compose запускают MariaDB с лимитом 64 МиБ. Формулы, данные, права и схема не меняются.

## Критерии

- `deploy/production/compose.yaml` и `deploy/runtime/compose.yaml` задают `--max-allowed-packet=64M` именно сервису db; generated runtime совпадает с шаблоном.
- Новый сеанс MariaDB принимает параметризованный пакет 20 МиБ без записи данных. До исправления получает driver 1153 / SQLSTATE 08S01.
- Реальные публичные `OtizSettlementV2DraftBuilder::build` и `OtizSettlementV2::createDraft` для текущих 255 объектов проходят с прежними проверками допуска. Диагностический вызов обёрнут во внешнюю транзакцию с rollback; на новом соединении отсутствуют calculation ID, связанные events и уникальный operation ID.
- После пересоздания контейнера лимит остаётся 64 МиБ благодаря Compose. Повышение GLOBAL восстанавливает текущую работу без перезапуска, но само по себе непостоянно.

## Диагностика и поставка

18.12.2026 production POST /pilot/otiz/calculations трижды вернул 503 за 15–17 секунд. БД uptime >7 дней, OOM=false; max_allowed_packet=16777216, wait_timeout=28800. Исходный JSON текущего расчёта около 10.9 МБ, исторический максимум input около 4.9 МБ. Публичный createDraft воспроизвёл обрыв соединения; read-only 20 МиБ probe вернул точную ошибку превышения max_allowed_packet.

Временная runtime-настройка повышена до 67108864 через существующий административный доступ без рестарта. Новый сеанс подтвердил лимит и PACKET_OK. Реальный createDraft прошёл за 17.39 с: 219 допущенных объектов из 255; input_json 10138414 байт, projection_json 10173053 байт, вместе 20311467 байт. После rollback новым соединением подтверждено 0 diagnostic revisions/events/operations. Промежуточный повтор скрипта получил 1406 из-за диагностического operation ID длиннее CHAR(36); ID исправлен, итоговый вызов GREEN. Ошибка скрипта не была ошибкой приложения.

Root — автор контракта, диагностики и регрессионной проверки; отдельный executor изменяет только три конфигурационных файла по planner known_sensitive_boundary. Независимый operational reviewer `/root/review_packet_recovery` APPROVED; требуемая gpt-5.6-sol недоступна, использована унаследованная модель. Финальное review diff отдельно. Локальный полный make test/verify запрещён; только focused checks, затем exact-source GitHub CI. Секреты и production payload вне Git.

Изменение не затрагивает финансовую семантику, схему, миграции, кадровые права, импорт, replay, backup/restore формат. Существующие данные и durable volumes сохраняются. Увеличение лимита разрешает больший пакет на соединение; значение ограничено 64 МиБ. Диагностический rollback может оставить пропуск AUTO_INCREMENT.

## Локальная проверка

Регрессия `php tests/Runtime/production_runtime_contract_001_test.php` сначала RED на отсутствующем db option, после изменения трёх файлов GREEN. `python3 tools/delivery/render-dependencies.py --check` GREEN; `change_verification_001_test.py` 18 tests OK и `architecture_guard_001_test.py` 59 tests OK. Дополнительный harness run во время этих проверок помечен UNKNOWN из-за создаваемого тестами временного fixture; для final package повторяется только короткий contract test после завершения процессов.

Preliminary/Gate3: `/root/review_packet_recovery` APPROVED; executor `/root/packet_config_executor` изменил ровно три db command, local focused PASS и diff check PASS. У обоих унаследованная модель вместо недоступной gpt-5.6-sol. Поставка конфигурации и фактическое пересоздание контейнера пока не выполнены; runtime-повышение подтверждено отдельно.
