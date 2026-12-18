## Актуальный scope — 14.12.2026, продолжение runtime

Решения владельца: ежедневное заполнение **всех** пустых номеров ФКР Москвы, включая объекты без даты старта; год старта — только фильтр. Обязательны совпадающие грузоподъёмность и скорость; остановки проверяются, когда указаны в FM, этажность их не заменяет. DaData/LLM исключены полностью. Работа и выкладка на существующий dev разрешены; production fm.shlz.ru запрещён. Gate1–5, harness admission, CI/PR/review ceremony отменены как блокирующий процесс; необходимые focused checks и сохранность истории обязательны. UNKNOWN characteristics/source identity не дают права на запись.

## Why

Заводской номер связывает объект монтажа с комплектностью/отгрузками ЕРП и документами заказа в Битрикс. Ручное заполнение задерживает эти интеграции; неверное автоматическое сопоставление покажет сведения чужого оборудования. Нужен проверяемый ночной процесс, который заполняет номер только при однозначной связи и объясняет остальные случаи.

## What Changes

- Один вертикальный behavior slice `ERP-FACTORY-NUMBER-LINK-001`: system worker получает подготовленное доказательство соответствия и заполняет пустой effective заводской номер объекта через `FactoryNumberLinkApplication.execute`; существующий операторский путь участвует в том же ownership/uniqueness протоколе. Пользователю доступны результат, источник и причина отсутствия автоматического назначения.
- Зависимость отдельной поставки `prepare-erp-factory-number-candidates` (не реализация этого change): каталог через существующее SQL Server-подключение к BI: опросный лист, действующий заказ ERP, адрес, модель, справочники параметров и completeness/freshness evidence. Внешние системы остаются read-only.
- Входное evidence первой поставки гарантирует, что полный адрес и подъезд сохраняются; `1`, `1а`, `1б`, `1л`, `1п` — разные значения. Нормализация дома и извлечение подъезда выполняются отдельно, с versioned кэшем. Диапазон/противоречие не превращается в одиночный подъезд.
- Потребление результата deterministic matching первой поставки по дому, подъезду, target-program scope по квалифицированной политике и сопоставимым характеристикам; учёт всех потенциальных конкурентов в группе. Неизвестный параметр не равен совпадению. Нельзя назначать top-score или единственный результат неполной выгрузки.
- Получение уже опубликованных nightly candidates, durable assignment retry, assignment shadow mode по умолчанию, затем отдельно включаемый `auto_fill_empty`. Source schedule/cache/matcher доставляются отдельным change. Никаких живых назначений при подготовке плана.
- Append-only evidence/history, защита от гонки с ручным вводом, явным обнулением и импортом, глобальная уникальность связи, truthful system actor. Интеграции продолжают читать один effective номер; устаревшие сведения другого binding не выдаются за актуальные.

Source oracle: реальные BI SELECT и legacy FMonitor по поручению владельца; перечень 2027 проверен против fm.shlz.ru. Результаты, границы расшифровки GUID и варианты — [research](../../../docs/operations/erp-factory-number-research-20261209.md).

Non-goals: автоматическая замена уже заполненных номеров, изменение canonical FM-адресов/регномеров/договорных параметров; локальная интерпретация source адреса принадлежит первой поставке, назначение на основании вероятности, перенос всей MDM-платформы, изменение ERP/BI/Bitrix, пересчёт выплат или исторических документов, production rollout без отдельного поручения. Расширение режима на массовую перепривязку — отдельный change.

## Capabilities

### New Capabilities

- `integrations/erp-factory-number-link`: доказательное initial assignment заводского номера с ночной подготовкой, журналом решений, конфликтами и согласованной активацией существующих integrations.

### Modified Capabilities

Нет отдельных OpenSpec delta для фоновой очереди: используется её существующий контракт. Расширение actor/schema и участие manual-edit в link ownership описаны внутри новой capability и существующих normative-контрактов реализации, без изменения общих гарантий jobs.

## Impact

- Owners: `app/InstallationProcess` — link application/effective detail projection; `app/Jobs` — orchestration; `app/AddressRegister` — только существующий retrieval, не новый источник domain facts; Yii — read-only diagnostics и адаптация текущего редактирования.
- DB: ссылки на snapshots/decisions первой поставки и собственные link evidence/current reservation, честный system provenance в object-detail history; migration, recovery/readiness/backup inventories и concurrency guards. Точная DDL подтверждается в Gate 1 перед RED.
- Consumers: ERP equipment facts, Bitrix order-document links, карточка/реестр/экспорт, existing manual edit и import. Внешняя нормализация адресов — заменяемый port; рекомендуемый provider decision зафиксирован в design.
- Технические prerequisites `UNKNOWN`: первичный GUID dictionary, официальный order identity/status/lifecycle mapping, ETL watermark, договорный scope/полнота списка оборудования. Они блокируют включение auto-write, но не разработку shadow/adapters на явно вымышленных fixtures.
- `NEEDS_GRILL` для отдельного будущего расширения: заменить занятый номер, выбрать между технически одинаковыми лифтами без общего идентификатора, снять ручную блокировку автоматически. В этом slice все такие случаи остаются исключениями без записи; исключений из действующих инвариантов не предлагается.
