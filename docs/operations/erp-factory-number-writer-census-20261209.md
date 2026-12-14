# Writer census для заводского номера и fingerprint сопоставления

Дата: 2026-12-09. Planning-only census production source в `app/`, `rapid-pilot/`, `bin/`, `tools/`; тестовые/verify fixtures перечислены отдельно и не считаются live writers. Live-вызовы и изменения приложения не выполнялись.

## Граница данных

Effective identity/fingerprint сейчас складывается из трёх слоёв:

- legacy mirror `fm_maintable`: `zavnumber`, `ordadr_address`, `entrance`, а также `floors`, `weight`, `speed`, `pittype`, `pitmaterial`, `paired`;
- immutable imported technical projection `fm2_pilot_object_details.payload_json`; она добавляет те же параметры и потенциально `stops`/`lift_type`;
- mutable override `fm2_object_detail_edits.values_json`, который перекрывает import для `address`, `entrance`, `zavnumber`, `floors`, `stops`, `weight`, `speed`, `pittype`, `pitmaterial`, `lift_type`, `paired` (`app/InstallationProcess/MariaDbEffectiveObjectDetails.php:14-21`).

Поэтому writer census не ограничивается SQL `zavnumber`: изменение адреса, подъезда или любого equipment attribute делает ранее вычисленный match evidence устаревшим.

## Действующие application writers

| Путь / seam | Что может изменить | Текущая защита | Предлагаемый disposition для auto-match |
|---|---|---|---|
| `ObjectCardController::actionDetails` → `ObjectDetailsEditApplication::edit` → `MariaDbObjectDetailsEditStore::apply` | Любое поле реестра, включая `zavnumber`, address/entrance и все technical fingerprint fields (`app/YiiRuntime/Controllers/ObjectCardController.php:168-179`, `app/InstallationProcess/ObjectDetailsFieldRegistry.php:7-35`). | RBAC, request fingerprint/replay, object row lock, expected revision, append-only event (`app/InstallationProcess/MariaDbObjectDetailsEditStore.php:14-40`). | **Route owner.** Ручная и автоматическая команды должны использовать один общий CAS/current+history writer. Auto-match обязан блокироваться/стать conflict при любой новой revision после чтения fingerprint; не перезаписывать ручное значение. |
| `MariaDbTrainingOtizRecalculation::apply` | Напрямую пишет effective override `stops` для всех training objects; тем самым меняет equipment fingerprint (`app/Otiz/MariaDbTrainingOtizRecalculation.php:25-33`). | Home-training-only URL guard, preview hash, broad row locks, append-only object detail event; но код самостоятельно реализует revision increment и не вызывает общий details application (`app/Otiz/MariaDbTrainingOtizRecalculation.php:6-15`, `app/Otiz/MariaDbTrainingOtizRecalculation.php:27-40`). | **Route owner / block auto explicitly.** До унификации auto matcher обязан считать revision conflict и отказаться. В будущем recalculation следует направить через общий object-details mutation owner либо сохранить как явно retired home-only compatibility seam; нельзя иметь параллельный unchecked writer. |

Других production DML writers `fm2_object_detail_edits` в `app/` не найдено. Все прочие совпадения — readers/schema/recovery inventory.

## Import, backfill и compatibility writers

| Путь / seam | Реальная запись | Lifecycle | Предлагаемый disposition |
|---|---|---|---|
| Yii `legacy-import` → `LegacyImportConsole` → `MariaDbLegacyImportApplication` | При отсутствии mirror row вставляет полный snapshot, включая `zavnumber`, address/entrance и legacy technical fields; отдельно создаёт `fm2_pilot_object_details` (`app/YiiRuntime/LegacyImportConsole.php:6-23`, `app/InstallationProcess/MariaDbLegacyImportApplication.php:44-65`). | Shipping console. Existing row никогда не обновляет: любое отличие даёт `MIRROR_CONFLICT`; detail projection также insert-once/conflict. | **Immutable import owner.** Запуск до matching допустим. После появления объекта он не rebind writer. Auto-match должен читать после import и блокироваться при import conflict; не обходить его записью в mirror. |
| `bin/fmonitor2-import-pilot-snapshot.php` → `MariaDbPilotSnapshotImporter` | Insert-only legacy address/entrance и technical legacy fields; insert-only `fm2_pilot_object_details`; `zavnumber` не импортирует (`bin/fmonitor2-import-pilot-snapshot.php:3-4`, `app/InstallationProcess/MariaDbPilotSnapshotImporter.php:16-27`). | Shipping manual-pilot snapshot CLI, hash/mode0600 validation, preflight conflict, no update existing rows. | **Immutable import owner.** Match only after successful import; existing mismatch blocks. Не расширять этот compatibility format автоматическим присвоением номера. |
| `rapid-pilot/import-production-objects.php` | В apply mode insert-only mirror rows с address/entrance; не переносит `zavnumber` или technical fields (`rapid-pilot/import-production-objects.php:51-70`, `rapid-pilot/import-production-objects.php:121-138`). | Rapid-pilot migration compatibility script; direct writer, architecture-baselined. Existing rows пропускает. | **Retire/freeze.** Не использовать как ongoing sync и не добавлять auto-match. Если всё ещё operationally callable, завершить import до matching; новый object появится только в следующем nightly snapshot. |
| `rapid-pilot/batch-import-native-candidates.php`, вызываемый `initialize-native-only.php` | В `--apply` insert-only address/entrance mirror rows, без `zavnumber`/technical params (`rapid-pilot/batch-import-native-candidates.php:3-7`, `rapid-pilot/initialize-native-only.php:52`). | Rapid-pilot cutover/backfill compatibility. Source snapshot read-only; existing mirror rows не обновляет. | **Retire/freeze.** Та же политика: не владелец ongoing facts, только завершённый cutover importer. |
| `rapid-pilot/import-production-object-details.php` | Insert-only `fm2_pilot_object_details` из legacy `floors`, `weight`, `speed`, `pittype`, `pitmaterial`, `paired`; existing differing hash даёт conflict (`rapid-pilot/import-production-object-details.php:14-20`). | Rapid-pilot technical projection backfill. | **Immutable/backfill.** Завершить до auto-match; после публикации payload не обновлять. Conflict блокирует автоматическое назначение. |
| `MariaDbPilotSnapshotImporter` / `MariaDbLegacyImportApplication` internal creation of `fm2_pilot_object_details` | Формирует исходный equipment fingerprint (`app/InstallationProcess/MariaDbPilotSnapshotImporter.php:25-27`, `app/InstallationProcess/MariaDbLegacyImportApplication.php:63-65`). | Insert-once immutable snapshot. | **Immutable evidence.** Новые source observations должны быть отдельной versioned history/projection, не UPDATE этого payload. |

`PilotCaseImporter`, legacy classification/baseline/quarantine scripts читают `fm_maintable`, но не меняют перечисленные identity fields. Verify guards прямо запрещают legacy INSERT/UPDATE для history/active/quarantine import paths (`rapid-pilot/verify-active-batch-import.php:5`, `rapid-pilot/verify-history-batch-import.php:5`, `rapid-pilot/verify-migration-quarantine-registry.php:3`).

## Schema/restore paths

- `PilotLegacyObjectSchemaMigration` создаёт пустую mirror table или добавляет technical columns; значений не backfill-ит (`app/InstallationProcess/PilotLegacyObjectSchemaMigration.php:5-13`). Disposition: **schema owner only**, не matching writer.
- `BitrixOrderDocumentLinksSchemaMigration` добавляет nullable binary-collated `zavnumber` column, если её нет; существующим строкам остаётся `NULL` (`app/InstallationProcess/BitrixOrderDocumentLinksSchemaMigration.php:7-16`). Disposition: **schema owner only**.
- `ObjectDetailsEditingSchemaMigration` создаёт current/request/event tables и append-only triggers, но не меняет object values (`app/InstallationProcess/ObjectDetailsEditingSchemaMigration.php:14-23`). Disposition: **schema owner only**.
- `RuntimeRecoverySchemaV32` лишь включает tables в backup/restore inventory; restore может восстановить прежние bytes всего runtime, но не является application writer. Disposition: **operator-only whole-runtime restore**; после restore все ранее внешние caches/match runs считаются недействительными и пересчитываются по восстановленной revision/source version.

## Demo, benchmark и test-only writers

- `app/demo/PilotDemoDatabase.php` создаёт отдельную marker-bound demo generation и synthetic mirror rows (`app/demo/PilotDemoDatabase.php:42-70`). Это shipping demo bootstrap, но не production contour. Disposition: **isolated demo owner**; auto job не должен стартовать на demo без отдельного fixture contract.
- `tools/benchmarks/otiz-object-register.php` создаёт benchmark tables/rows (`tools/benchmarks/otiz-object-register.php:98-124`). Disposition: **benchmark-only**, исключить из live census.
- `rapid-pilot/verify-*.php` и `tests/**` создают временные fixture tables и rows. Они исключены из production writers; их SQL не является маршрутом приложения.

## Внешние и не найденные writers

Репозиторий не владеет исходной legacy БД `c1_fmonitor`. Все import paths открывают source snapshot read-only, однако возможные внешние legacy writers address/entrance/zavnumber/parameters находятся вне этого source tree и остаются **UNKNOWN**. Нельзя считать отсутствие локального SQL доказательством неизменности upstream ERP/FMonitor.

В shipping runtime не найден ongoing mirror sync, который UPDATE-ит существующий `fm_maintable.zavnumber`, address/entrance или technical columns. Текущие importers insert-once и fail on mismatch. Поэтому auto-match должен опираться на локальный effective snapshot + revision, а не обещать синхронизацию с последующими legacy corrections. Если такой sync появится, он обязан идти через тот же canonical mutation owner или публиковать новую source version, инвалидирующую match evidence.

## Exact identity, collation и literal `0`

`zavnumber` — строка до 120 bytes; ведущие нули сохраняются, literal `0` не является ERP candidate (`specs/OBJECT-DETAILS-EDITING-001.md:34`, `app/InstallationProcess/ObjectDetailsFieldRegistry.php:17-35`). Legacy column и Bitrix `order_number` имеют `utf8mb4_bin`; equipment persistence и Bitrix readers сравнивают через `BINARY`, то есть case/bytes exact (`app/InstallationProcess/BitrixOrderDocumentLinksSchemaMigration.php:11-15`, `app/InstallationProcess/MariaDbEquipmentFacts.php:20-25`, `app/InstallationProcess/MariaDbBitrixOrderDocumentLinksRead.php:8-13`).

Текущие consumers ведут себя неодинаково:

- ERP candidate reader делает `TRIM`, исключает `NULL`, empty, literal `0` и JSON string `null`; затем transport/store сопоставляет точный resulting string (`app/InstallationProcess/MariaDbErpEquipmentFactsCandidates.php:12-15`). Значит, whitespace legacy values нормализуются перед ERP request, но persistence exact-match с неприведённым effective value потенциально оставит их unmatched.
- Equipment writer при zero matches пишет `OBJECT_NOT_FOUND`, при нескольких exact object matches — `OBJECT_AMBIGUOUS`; никаких equipment facts объекту не назначает (`app/InstallationProcess/MariaDbEquipmentFacts.php:22-29`).
- Bitrix readers считают missing только `null`/empty и делают exact binary lookup. Literal `0` может искать папку `0`, хотя UI показывает его как отсутствующий (`app/InstallationProcess/MariaDbBitrixOrderDocumentLinksRead.php:8-17`, `app/YiiRuntime/Views/objects.php:26`, `app/YiiRuntime/Views/construction-control.php:17`).
- Effective SQL различает отсутствие JSON key и explicit JSON null: наличие override key перекрывает legacy; `NULLIF(...,'null')` используется не во всех consumers одинаково (`app/InstallationProcess/MariaDbEffectiveObjectDetails.php:7-10`, `app/InstallationProcess/MariaDbErpEquipmentFactsCandidates.php:14`).

План auto-assignment обязан закрепить одну canonical factory identity normalization до записи: trim policy, literal `0` как missing, запрет пустого/null, сохранение значимых ведущих нулей и exact binary comparison после normalization. Нельзя silently fold case, punctuation или leading zeros. Перед применением нужно проверить ноль/ровно один effective owner под блокировкой; zero ERP candidate остаётся no-op/diagnostic, несколько local owners — ambiguity/block.

## Итоговая маршрутизация

Единственный будущий владелец mutable effective fingerprint — общий object-details mutation owner с revision CAS и append-only history. UI edit и system assignment вызывают его с разными authority policies. Training OTIZ direct writer должен быть маршрутизирован через него либо явно изолирован и блокировать auto-match. Importers/backfills остаются insert-once immutable/retired; schema, restore, demo и fixtures не получают права назначать factory identity. Любая revision или source-version change между match и apply отменяет назначение и требует нового расчёта.
