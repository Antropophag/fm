# Независимое planning review — ERP factory-number matching

Дата: 2026-12-09.

## Объект и границы review

Проверены planning-only artifacts change `auto-link-erp-factory-numbers` и документы исследования:

- `openspec/changes/auto-link-erp-factory-numbers/{proposal.md,design.md,tasks.md,verification-input.json}`;
- `openspec/changes/auto-link-erp-factory-numbers/specs/integrations/erp-factory-number-link/spec.md`;
- `docs/operations/erp-factory-number-{research,code-seams,address-options,bi-export-request,planning-delivery}-20261209.md`.

Review выполнен независимым автором, не создававшим candidate. Reviewed base: `fc84c5a047cc2a8a0643dd7b84e46eab1e0f1b82`. Initial reconstructible planning snapshot: `/Users/antropophag/.local/share/fmonitor-2/erp-factory-number-research-20261209/planning-review-v1`, SHA-256 patch `457e03e360fd19fb2e9341739867eafc809af498c73ddb65aac68b1d3d7e27f5`. После capture проверен явный planning delta: уточнённый task 2.2 и новые `bi-export-request`/`planning-delivery`; app/code не менялись. Финальный capture обязан включить этот delta и данный review.

Это review полноты и согласованности плана. Оно не является Gate 3/test approval, Gate 5/code approval, RED/GREEN evidence, CI result, разрешением реализации или rollout. Код feature не проверялся и, согласно planning record, ещё не начат. Попытка `harness.py prepare` с implementation `planned_paths` завершилась `PROTECTED_CAPABILITY_OWNER_MISSING` для `app/InstallationProcess/ErpFactoryNumberCatalogSource.php`; обхода policy, Gate 2/3/5 или CI не было.

## Findings

### P0 — нормативный scope уже требует решения, которое proposal явно откладывает

`proposal.md` относит выбор между технически одинаковыми лифтами без общего идентификатора к `NEEDS_GRILL` будущего расширения и утверждает, что в этом slice такие случаи остаются исключениями без записи. Одновременно requirement `Observable results and controlled exceptions` требует ручное подтверждение кандидата через общий seam, scenario `Ambiguity is visible` показывает оператору два одинаковых кандидата, а task 5.1 поручает реализовать confirmation. Design D4 также включает manual confirmation спорной связи.

Это не только UI: выбор создаёт factory binding, немедленно меняет видимые Bitrix documents и запускает equipment refresh. Для двух неразличимых единиц у плана нет факта, позволяющего доказать, какой выбор правильный; человеческий click сам по себе такого факта не создаёт.

**Correction:** выбрать одну согласованную границу до Gate 1. Рекомендуемый первый change: ambiguity остаётся read-only diagnostics/hold, обычная защищённая ручная форма сохраняется, но candidate confirmation не входит в normative acceptance и tasks. Если owner отдельно разрешит confirmation, нужен самостоятельный requirement/change с допустимым evidence, полномочием, reason taxonomy, four-eyes/approval rule при необходимости, последствиями ошибочного выбора и компенсацией. Удалить противоречие между proposal, spec, design и task 5.1.

### P1 — Gate 2 остаётся заблокирован до одобренной регистрации защищённой границы

Harness fail-closed отклонил planned owner `ErpFactoryNumberCatalogSource.php` как `PROTECTED_CAPABILITY_OWNER_MISSING`. Обновлённый task 2.2 теперь честно фиксирует этот результат, запрещает обход переименованием/удалением path и требует сначала зарегистрировать capability/public verifiers с сохранением consumer frontier. `planning-delivery` также правильно не объявляет generated plan, lane или reviews. Это устраняет прежнюю неполноту плана, но не сам blocker: конкретный owner/mapping ещё не существует и planner package не создан. Изменение `.quality-graph/verification-policy.json` должно описывать реальную ownership boundary, а не только сделать prepare зелёным.

**Correction:** исполнить task 2.2 до Gate 2: принять repository-approved ownership decision для ERP catalog boundary, зарегистрировать точный capability owner и mapped consumers/public verifiers, независимо проверить policy delta, затем заново выполнить `harness.py prepare` на actual base/source. До успешного prepare план не implementation-ready, а Gate 2 заблокирован. Нового изменения planning prose для этого finding не требуется, если final handoff сохраняет этот статус.

### P1 — критерий доказанной пары оставляет две write-authority неоднозначности

Spec разрешает дом по «подтверждённому house-level identity **или versioned подтверждённому адресу**», но не задаёт, кто и по каким machine-checkable признакам подтверждает второй вариант. Design одновременно называет verified house qualified GAR/FIAS identity либо explicit crosswalk. Формулировка spec допускает реализацию, где versioned результат parser/normalizer фактически становится authority, хотя research и address-options это запрещают.

Кроме того, D4 требует decoded capacity и «не менее одного квалифицированного common parameter при его наличии», а task 1.5 оставляет required-parameter policy на будущее. Не определено, какие поля обязательны для каждого source/order type, когда известные speed/stops/model обязаны совпасть, и может ли отсутствие всех дополнительных полей оставить capacity единственным доказательством. Это особенно существенно при зафиксированных одинаковых лифтах и десяти legacy disagreement cases с единственным адресным кандидатом.

**Correction:** перед RED сделать acceptance исчерпывающим: перечислить допустимые house evidence classes и точные quality/actuality gates; удалить общий escape hatch «versioned подтверждённый адрес» либо определить отдельный signed/manual crosswalk contract. Задать versioned required-parameter matrix по source/order type, включая правило для missing fields и запрет применения policy к snapshot другой версии. Добавить independently derived scenarios, где house text совпадает без authority, capacity совпадает при известном speed conflict, а дополнительный параметр отсутствует только у одного кандидата.

### P1 — глобальная уникальность и гонки заявлены шире, чем инвентаризированы writers

Plan правильно требует единую reservation, census существующих значений и общий guard для manual edits/imports. Однако canonical factory-number identity не определена: spec сохраняет строку и разрешает только source-contract trim, design требует unique «canonical factory number», а текущие consumers используют exact/binary number. Неясно, считаются ли `00123.26`, `123.26`, варианты регистра/Unicode/пробелов одной reservation или разными значениями, и какой source contract управляет уже существующими/manual номерами.

Также tasks требуют доказать, что «другие writers не обходят guard», но `verification-input.json` перечисляет главным образом новый seam и manual edit store. Нет явного полного inventory всех import/backfill/migration/compatibility writers `zavnumber`, их lock/version behavior и disposition. Design признаёт, что неквалифицированный writer должен блокировать auto на затронутых объектах, но не определяет, как такие объекты обнаруживаются и когда блок снимается.

**Correction:** добавить отдельный pre-implementation writer census с file/public-seam inventory и одним disposition для каждого writer: routed through transition owner, proven immutable/retired, or explicit auto-ineligible fingerprint guard. Нормативно определить identity/equality key отдельно от display value и доказать совместимость с ERP, Bitrix exact lookup и legacy leading-zero semantics. Добавить scenarios для двух текстовых представлений одного source identity, concurrent bare import и reservation seeding duplicate/quarantine. Обновить `planned_paths` только после census и затем recompute plan.

### P1 — один declared vertical slice фактически объединяет несколько независимо рискованных deliveries

Change одновременно планирует новый BI catalog/dictionary contract, address provider/importer, matcher, durable nightly orchestration, schema/actor evolution, global reservation migration, refactor manual edit transaction ownership, equipment lineage, UI diagnostics/confirmation, backup/restore и controlled production rollout. Это противоречит процессному требованию одного небольшого vertical behavior slice и делает Gate 2 package трудно обозримым. Source/dictionary/scope/resolver пока `UNKNOWN`, а tasks 3–5 уже описывают production mutation path; phase ordering в design помогает, но OpenSpec task state и Done definition всё ещё связывают их как один admission unit.

**Correction:** разделить минимум на два delivery changes/packages с самостоятельными specs и exact-source reviews: (1) read-only qualified snapshot + deterministic shadow decisions + diagnostics; (2) atomic blank-only assignment + reservation/manual-import coordination + downstream lineage. Provider/importer qualification может быть prerequisite или отдельным adapter change. Rollout/canary остаётся отдельной operator authorization после реализации. Не переносить `UNKNOWN` source contracts в fixtures так, чтобы shadow adapter completion воспринимался как готовность mutation slice.

## Подтверждённые сильные стороны

Research честно отделяет эмпирические GUID correlations и legacy agreement от authoritative dictionary/ground truth; реальные числа не выданы за precision. План fail-closed относится к неполной пагинации, freshness, unknown lifecycle/scope, missing parameters и unresolved competitors. Matching graph детерминирован и не использует first/top-score; адрес и полный подъезд разделены, ranges/confusables не схлопываются. Assignment помещён в один application owner с truthful system actor, idempotency, CAS/fingerprint и append-only evidence. Stale equipment jobs и immediate Bitrix projection распознаны как связанные риски; предусмотрены lineage guard, durable outbox, сохранение истории и отсутствие silent unassignment. Shadow/default-off, backup/restore, bounded jobs, provider budgets и запрет live rollout при `UNKNOWN` сформулированы честно.

## Verdict

`CHANGES_REQUESTED` для implementation readiness.

План содержит качественную исследовательскую базу и правильное fail-closed направление, но P0 scope contradiction блокирует принятие Gate 1, а protected capability registration/prepare остаётся честно записанным техническим blocker до Gate 2. Остальные P1 findings нужно закрыть в согласованных planning artifacts до подготовки RED package. После исправлений требуется новый planning snapshot и независимый повторный planning review; это не заменит последующие planner-required Gate 3 и Gate 5.
