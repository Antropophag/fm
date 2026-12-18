## Owner correction16.12: retained-template rendering

The owner rejected the approximate TCPDF layout. New PDF generation fills sanitized retained DOCX and XLSX packages in place, converts them with isolated LibreOffice profiles and merges pages with QPDF. Embedded Fira Sans fonts and original first-page graphics replace the reconstructed letterhead. Test observations use Poppler font maps. Existing stored PDF bytes remain unchanged. This supersedes rendering details below; the same business data, inclusive dates and authority rules apply.

## Context

См. proposal.md и ASSIGNMENT-ORDER-DOCUMENT-TEMPLATES-001 A1–A8. Владелец16.12 утвердил отдельный норматив AP, запрет PDF без него, единый источник в карточке/новых расчётах и включительный срок. Прежнее решение по XLSX `начало+N` отменено.

## Goals / Non-Goals

**Goals:** две формы, обязательный доказательный норматив, единый reader всех новых потребителей, append-only сохранность.
**Non-Goals:** новые таблицы, изменение существующих выплат, автоматическая загрузка живых данных, изменение формулы процентов Ксс, production deploy.

## Decisions

- Единственный public write owner ContractNormApplication делегирует SQL адаптеру MariaDbContractNormStore (без исключения architecture policy); в InstallationProcess используется существующий fm2_process_events type contract_norm_recorded. Это факт договора; preview/console не владеют SQL. Case row lock, expectedRevision и request fingerprint обеспечивают replay/concurrency. Новых миграций/прав нет; используется существующая роль ФКР/manager и permissions objects.details.edit + objects.read. Event reader проверяет цепочку revision/previousEventId/object identity и обязательные metadata.
- Provenance содержит hash исходного AP, идентификатор строки и номер договора. Нормализованный JSON adapter позволяет передать уже полученное договорное число; произвольные dates/fallback не принимаются. Все строки валидируются до apply, preview по умолчанию, live import не выполняется.
- MariaDbTemplateApplication сохраняет существующую транзакцию и bytes event. MariaDbTemplateSource передаёт latest accepted predecessor строго меньшей версии того же дела. version>1/replaces_pending не считаются подписанным предшественником. Отсутствие его обязательных реквизитов блокирует новую форму изменения.
- PDF/HTML presentation helper получает N и chosen appendixStartDate, использует включительный allowanceFinish. Только installers, без removed documentInstallers/status. Поддержать повтор заголовка таблицы и подписи после последней строки.
- Карточка, MariaDbLegacyInstallationObject, MariaDbNativePremiumInputs и explicit training recalculation используют один reader; ни один production consumer не вызывает fromContractDates для нового N. Сохранённые input/snapshot readers не пересчитывают прошлое. Норма входит в sourceEvidence вместе с eventId/revision/source hash/contract.
- Root — спецификация/тесты; отдельный sol/low — реализация; planner-required Gate3/final независимы. Источники и все логи вне Git в ~/.local/share/fmonitor-2/hritov-templates-20261216. Исследование inspection.txt не является approval.

## Risks / Trade-offs

- [AP ещё не поступил] → отсутствующий норматив явно блокирует новый PDF/расчёт; неизвестность не заменяется нулём/датами.
- [История финансов] → regression snapshots до/после записи N плюс отдельный новый расчёт; изменения процентов/платежей исключены.
- [Переполнение печати] → синтетические длинные строки и большой состав, проверка страниц.
- [Прикладная ошибка отмены] → initial, replace_pending, accepted predecessor и текущий original покрыты public seam тестами.

## Migration Plan

Schema не меняется, используется существующая append-only process history и runtime backup. Новые факты восстановимы существующим backup owner. Rollback кода не удаляет факты; прежние snapshots/bytes остаются читаемы. TCPDF из lockfile; rapid-pilot не меняется. Focused локальные checks, independent reviews и один exact-source full CI; не запускать make test/verify локально.
