# ERP-ADDRESS-RECOVERY-001 — восстановление домов и сличение без срока давности

## Простыми словами

Адреса импортированных объектов не должны выпадать из сличения из-за того, что
им не перенесли известный код дома. Несопоставленный лифт остаётся в работе
независимо от даты изготовления или отгрузки. Решение владельца 20.12.2026
заменяет прежнее требование current schedule в ERP factory number contracts.

## Контракт

R1. FactoryNumberOrderIdentityQualifier.qualify квалифицирует единственный
неудалённый, проведённый заказ лифтового оборудования с допустимым явным
статусом и единственной неотменённой строкой количества 1. Прошлые, будущие,
пустые и некорректные даты производства/отгрузки одинаково не влияют на отбор.
Переход московской даты не меняет решение. Даты сохраняются как evidence.
Удалённые/тестовые опросные листы, непроведённые/удалённые/недопустимые заказы,
дубликаты идентичности, отменённые/множественные строки и количество не 1
по-прежнему не разрешают автоматическое назначение. Два подходящих заказа
не разрешаются сравнением дат. Некорректный observedAt остаётся ошибкой входа.

R2. Ежедневная production-композиция читает имеющийся настроенный источник
legacy FM только на чтение и передаёт regnumber, ordadr_address, ordadr в
FactoryNumberSnapshotRefresh.prepareCurrent. Reader ограничивает объём,
валидирует SQL prefix, использует transaction READ ONLY, не пишет в источник.
Источник подключается существующими приватными legacy connection settings;
при отсутствии настройки остаётся прежняя работа с native/retained binding.
Ошибка настроенного источника не публикует частичный новый результат.

R3. Новый импортированный объект, которого не было в предыдущем снимке и
fm2_address_import_objects, получает legacy_fm_binding только при единственной
строке с совпадающими текущими effective регномером и полным адресом и валидным
GUID. Различные FM/legacy object ID допускаются. Native binding имеет приоритет;
его конфликт не обходится legacy fallback. Изменённые адрес/регномер, неверный
GUID и неоднозначный регномер остаются unresolved. Ручные данные не изменяются.
Привязка содержит источник/идентификатор и digest evidence; опубликованная
привязка сохраняется для локального rematch без повторного внешнего чтения.

R4. Локальная подготовка дома распознаёт безопасный префикс «г Москва,» /
«Город Москва,» перед улицей, стандартные типы улиц и отдельные корпус/строение.
Пример «г Москва, ул Полины Осипенко, д 14 к 1» даёт Москва / Полины Осипенко /
14 / корпус 1; полный подъезд 8 не смешивается с 8а. Неоднозначные компоненты
не угадываются, никаких платных запросов. Известный GUID сохраняется даже при
неполном локальном разборе; другой город нельзя принудительно считать Москвой.

R5. Публикация через существующий application seam сохраняет старые runs,
corrections и history. Повторный запуск детерминирован, учитывает новые объекты,
изменение правил инвалидирует unchanged cache. Никаких изменений schema или
отдельных прямых записей заводских номеров. Existing FactoryNumberLinkApplication
назначает только пустой номер при qualified_unique, с текущей revision, атомарной
резервацией, аудитом и прежними полномочиями. Заполненные/ручные номера и все
прочие факты остаются неизменными. Неразрешённые конкуренты запрещают auto-fill.

R6. Production repair: inventory всех unresolved домов; exact reg/address/GUID
сверка с read-only legacy; свежий backup до публикации/назначения; полный preview
из нового кода; независимое review операции и focused checks; штатная поставка
GitHub draft PR/CI → merge → GitLab MR/deploy. Новый ежедневный запуск (без
уведомления третьих лиц в диагностической операции) и read-back должны доказать
восстановление привязок, результат пяти объектов Полины Осипенко 14к1 и отсутствие
перезаписи непустых номеров. Неоднозначные остатки перечисляются, не исправляются
догадкой. 1С и legacy FM всегда read-only. Secrets/evidence вне Git.

## Матрица и границы

Pure qualification: past/future/null/invalid dates, next day, two orders, deleted,
unposted, bad status, test/deleted survey, bad quantity, cancelled/multiple lines.
Pure preparation: missing prior/native binding, mismatch, duplicate reg, invalid
GUID, native priority, Moscow prefixes, корпус/строение/буква подъезда, replay.
DB/public refresh: новый объект после snapshot, live source wiring, bounded reader,
source failure preserves head, history retained, zero paid calls/number writes.
Existing link safety/runtime tests cover blank-only, race, reservation and audit.
No schema frontier/dependency changes; existing backup/restore retains snapshots.

R7. Память: ежедневный run не загружает старые source rows, которые заменяет
свежая выгрузка. Чтение cache metadata не материализует сохранённый source.
Полный loadInput читает JSON chunks последовательно без накопления всех JSON
страниц и повторного array_merge полного массива. После подготовки освобождаются
raw catalog и временные копии. Ни одна source row, неизвестный конкурент,
исходный атрибут или проверка неоднозначности не фильтруются ради экономии памяти.
Public loadInput(run, withSource=false) возвращает envelope/targets/houses/dictionary
и пустой source.rows; default true сохраняет прежний полный результат.
Public cached(scope, withSource=false) возвращает проверенные metadata без source;
default true остаётся совместимым. Повреждение cache hash/scope не обходится.
Существующий factory-only лимит768MiB в bin/fmonitor2-job-handler.php не увеличивается.
Цель оптимизации — измеренный штатный peak ниже512MiB с запасом; окончательный
лимит подтверждается реальным daily publish/rematch на disposable копии.
Другие job types не меняются. Запрещены
безлимитная память, сокращение row caps или изменение результата ради лимита.
User20.12 отдельно потребовал оптимизацию; прежнее предложение1024MiB отменено.
Уточнение диагностики: отдельная loadInput probe падала при256MiB; штатный
handler уже использует768MiB, поэтому причина его dead jobs ещё проверяется.
Сравнить полный semantic output до/после memory-only изменений на одном source,
зафиксировать per-stage/peak и число строк; диагностический harness overhead
не выдавать за peak штатного задания. Схема/формат снимков/история неизменны.

## Операционная acceptance evidence

R6 проверяется отдельно на приватных exact-source inventory/preview artifacts:
178 unresolved /151 адрес,178 exact legacy bindings,5 пустых номеров по14к1.
Before/after digest всех непустых номеров и unrelated fields, полный список
новых назначений и unresolved/ambiguous outcomes входят в final operation review.
Синтетические unit tests не подменяют эту проверку.

Production composition regression drives FactoryNumberDailyController.runJob
with a real native/legacy fixture in rematch mode; rematch does not open SQLServer.
FactoryNumberDailyApplication
accepts an explicit matching rules version defaulted to the deployed matcher
constant; this version participates in cache identity and is not user input.


R7 interactive extension (owner memory/UI request): адресный preview/execute
не запускает глобальный matcher, если его результат не используется. Контекст
исправления читает полный список surveyId/rawAddress и catalogue houses/revision,
без остальных тяжёлых атрибутов source. Не пропускает строки/города/aliases;
полный affected set, текущие события, fingerprint, actor permissions, CAS и
append-only/replay остаются прежними. Fixture4096 строк с нерелевантными source
атрибутами должна позволять private preview/execute/replay и alias preview
через публичный facade в64MiB, без платных вызовов. На полном private production
снимке проверить тот же preview при256MiB и точное равенство его результата
исходной реализации при достаточной памяти.


R3 clarification after final review: only a fresh daily catalogue reads legacy FM.
Local rematch uses retained published bindings/source and must not open either
legacy credentials/connection or ERP. A newly imported object acquires external
house evidence on the next daily refresh, not by hidden network access during a
local rematch. The controller may receive a trusted catalogue reader as an internal
composition argument for deterministic integration; job payload cannot select it.
