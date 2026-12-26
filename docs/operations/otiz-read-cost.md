# ОТиЗ: стоимость чтения расчётов (#398, п. 12)

По исходникам `e36b7f71`. Чтение JSON внутри MariaDB и передача его в PHP — разные расходы.

## Замер на 25 черновиках

[Сценарий](../../tools/benchmarks/jobs/otiz-read.php) создаёт во временной БД 25 черновиков через `createDraft`, в каждом один и тот же объект и 1 000 синтетических получателей с резервом. Для повтора нужны `vendor`, PHP с `mysqli` и `pdo_mysql`, Docker и свободный порт:

```sh
export FMONITOR_TEST_DB_PORT=39492
docker compose -p fm398pr12 -f compose.test.yaml up -d --wait
php -d memory_limit=512M tools/benchmarks/jobs/otiz-read.php
docker compose -p fm398pr12 -f compose.test.yaml down
```

Сумма `OCTET_LENGTH` за 25 записей: `v2_operations.result_json` — 8 848 007 байт. В `calculation_revisions`: `input_json` — 2 500 000, `projection_json` — 8 837 650, `recipients_json` — 9 566 750, `register_json` — 1 600, `release_json` — 0 (нет выдачи из резерва). Это размеры полей, не файлов InnoDB. Отдельная выборка получателей здесь крупнее самой проекции; её стоимость при записи стоит сопоставить с выигрышем в запросах, которые её используют.

| Чтение | MariaDB → PHP, байт | Пик PHP, байт | Прирост к началу вызова, байт |
|---|---:|---:|---:|
| Страница из 25 черновиков | 3 657 | 13 594 144 | 121 872 |
| Один расчёт | 358 256 | 16 180 272 | 2 700 416 |

Медианы трёх пар после прогрева, PHP 8.5.10 и MariaDB 11.4.7. Из разности `Bytes_sent` на соединении Yii вычтен пустой замер (234–235 байт); учитывается протокол, не физические чтения. `memory_get_peak_usage()` сброшен перед каждым вызовом, абсолютный пик включает тестовое окружение. Нет HTTP, рендеринга, отмен и разнообразия объектов: это проверка влияния крупных полей, не верхняя граница нагрузки. Размеры ответов не дают оснований менять формат истории ради списка.

## Реестр

[MariaDbOtizCalculationRegister::read](../../app/Otiz/MariaDbOtizCalculationRegister.php#L16-L40) сначала отбирает ID страницы. Из JSON ревизии в PHP приходит только `register_json`: ID объектов, их число для проверки полноты, сумма и причина блокировки. Полные `input_json` и `projection_json` для списка не выбираются.

Лишнее для [экрана](../../app/YiiRuntime/Views/otiz-v2-register.php#L5) — весь `payload_json` последнего события `cancelled` / `replaced` / `draft_deleted`, если оно есть. PHP проверяет и разбирает `stop_payload` ради `stop_reason`, но экран использует `blocking_reason` / `blockingReason`, иначе для отмены выводит «Расчёт отменён». После проверки потребителей можно убрать из списка подзапрос и разбор, не удаляя события.

Отдельно [проверка допуска](../../app/Otiz/MariaDbOtizSettlementV2Access.php#L10-L38) при отсутствии готового решения может читать [снимки и историю чек-листа](../../app/Otiz/MariaDbOtizDisplayEvidence.php#L35-L80). Даже при совпадении с индексом MariaDB [хеширует JSON операций](../../app/Otiz/MariaDbOtizHistoryFingerprint.php#L22-L44). Это не загрузка расчётов; пропускать проверку нельзя.

## Один расчёт

[OtizSettlementV2::read](../../app/Otiz/MariaDbOtizSettlementV2.php#L164-L191) получает полную `projection_json` для объектов, исключений, получателей и `contentHash` (SHA-256 именно сохранённых байтов), а также `release_json` для `reserveRelease`. Весь `input_json` в PHP не передаётся, но **MariaDB заново проверяет его через `JSON_VALID`**. Для расхода резерва [связанные расчёты](../../app/Otiz/MariaDbOtizSettlementV2.php#L194-L215) читаются по полям `release_json` и `register_json`.

[История](../../app/Otiz/MariaDbOtizSettlementV2.php#L257) возвращает все `payload_json` событий расчёта; [поиск автора решения](../../app/Otiz/MariaDbOtizSettlementV2.php#L252) дополнительно извлекает `decisionId` в SQL. Урезать историю в полном ответе нельзя. Если нужна только сводка, лучше читать её отдельно. Повторную проверку входа можно заменить признаком валидности, вычисляемым [триггерами вместе с проекциями](../../app/InstallationProcess/OtizDisplayProjectionSchemaMigration.php#L11-L54) и заполненным для старых строк. Сохранить `JsonException` для повреждённого входа: `release_json IS NULL` бывает и у корректного расчёта без резерва.

## Повтор команды (replay)

Ни список, ни `read` не читают `result_json`. [operation](../../app/Otiz/MariaDbOtizSettlementV2.php#L241) после проверки прав по паре `actor_user_id` + `operation_id` сверяет `request_sha256` и возвращает сохранённый `result_json` либо `OPERATION_CONFLICT` при другом запросе. Нельзя заменить исходный ответ текущим `read`: [тест](../../tests/Otiz/calculation_read_performance_001_test.php#L20-L30) проверяет повтор создания даже после удаления черновика и точность `contentHash` для исторических данных.
