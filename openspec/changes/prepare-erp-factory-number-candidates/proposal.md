## Актуальный scope — 14.12.2026, продолжение runtime

Решения владельца: ежедневное заполнение **всех** пустых номеров ФКР Москвы, включая объекты без даты старта; год старта — только фильтр. Обязательны совпадающие грузоподъёмность и скорость; остановки проверяются, когда указаны в FM, этажность их не заменяет. DaData/LLM исключены полностью. Работа и выкладка на существующий dev разрешены; production fm.shlz.ru запрещён. Gate1–5, harness admission, CI/PR/review ceremony отменены как блокирующий процесс; необходимые focused checks и сохранность истории обязательны. UNKNOWN characteristics/source identity не дают права на запись.

## Why

Для автоматического заполнения заводского номера нужен воспроизводимый каталог кандидатов из1С и объяснимая связь с уже стандартизованным адресным перечнем ФКР. Номера и заказы появляются позднее перечня; повторная платная стандартизация всего ERP-каталога не нужна.

## What Changes

- Контракт `ERP-FACTORY-NUMBER-CANDIDATES-001`: поиск от canonical домов FM/ФИАС, бесплатный разбор1С, точные структурные совпадения, versioned локальные corrections/aliases без DaData и LLM. Переиспользуются сохранённые результаты импорта ФКР; FM повторно через Clean не проходит.
- `FactoryNumberMatchApplication.preview/publish`: source snapshots, typed decoder, policy-v2, полный competitor graph, versioned cache и bounded nightly job. При новых FM-объектах пересматриваются прежние no-target результаты; новые orders/numbers вызывают rematch без повторного Clean прежнего адреса.
- Административная страница сличения: original1С, parsed/corrected компоненты, canonical FM-дом/ФИАС, основания и кандидаты оборудования, проблемные состояния, поиск/фильтры и показатели запросов. `FactoryNumberAddressCorrectionApplication.preview/execute` сохраняет локальную редакцию с причиной, server RBAC/CSRF/CAS/idempotency и append-only history;1С не меняется.
- Подтверждение адреса не выбирает заводской номер среди одинаковых лифтов. Factory values, active reservations и downstream identity остаются неизменными; qualified blank-only assignment принадлежит `auto-link-erp-factory-numbers`.
- Источники и квалификация сохраняют UNKNOWN честно.12 выявленных расхождений характеристик владелец признал ошибками FM; это не автоматическое исправление FM и не полный dictionary.99,43% agreement не является precision адресного сопоставления.

## Capabilities

### New Capabilities

- `integrations/erp-factory-number-candidates`: экономное сличение и публикация кандидатов, диагностика и аудируемая локальная редакция адресов1С.

### Modified Capabilities

Нет. Existing jobs/address-register гарантии переиспользуются. Новое permission описано в этом контракте; factory mutation доставляется отдельно.

## Impact

`app/InstallationProcess` владеет source/candidate/correction application seams и persistence; `app/Jobs` — orchestration; Yii — административный экран и адаптеры. Existing AddressRegister предоставляет canonical дома и сохранённое provider evidence. Новые snapshots/cache/decisions/corrections/receipts требуют additive migration, backup/readiness и permission inventory. Существующие границы и права сохраняются.
