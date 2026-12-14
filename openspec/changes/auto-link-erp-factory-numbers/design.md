## Актуальный scope — 14.12.2026, продолжение runtime

Решения владельца: ежедневное заполнение **всех** пустых номеров ФКР Москвы, включая объекты без даты старта; год старта — только фильтр. Обязательны совпадающие грузоподъёмность и скорость; остановки проверяются, когда указаны в FM, этажность их не заменяет. DaData/LLM исключены полностью. Работа и выкладка на существующий dev разрешены; production fm.shlz.ru запрещён. Gate1–5, harness admission, CI/PR/review ceremony отменены как блокирующий процесс; необходимые focused checks и сохранность истории обязательны. UNKNOWN characteristics/source identity не дают права на запись.

## Context

Это вторая самостоятельная вертикальная поставка: `ERP-FACTORY-NUMBER-LINK-001` принимает qualified candidate publication первой поставки [prepare-erp-factory-number-candidates](../prepare-erp-factory-number-candidates/design.md). Она не реализует extractor/decoder/address provider/matcher. Разделение введено после independent planning review; обе части сохраняют свои behavioral contracts; владелец отменил gate/CI ceremony для dev, source UNKNOWN не становится mutation approval.

Исследование — [research](../../../docs/operations/erp-factory-number-research-20261209.md), existing code — [code seams](../../../docs/operations/erp-factory-number-code-seams-20261209.md), полный inventory — [writer census](../../../docs/operations/erp-factory-number-writer-census-20261209.md). Ранее измеренная разделимость2 406/2 668 не гарантирует matching precision.

## Goals / Non-Goals

Goals: атомарный blank-only assignment, общий identity/ownership/CAS protocol с manual edits, truthful system actor, защита downstream lineage. Non-goals: preparation, новая candidate-confirmation/hold UI, автоматическая замена существующих номеров, выбор между одинаковыми лифтами, правки договорных/финансовых исторических фактов. Existing manual-null означает suppression для auto; обычная ручная форма сохраняется.

## Decisions

### L1. Qualified dependency and identity policy

Candidate producer contract и policy-v2 (local_exact/manual_address/confirmed_alias/provider_house, mandatory capacity+speed, explicit stops, exact number identity) нормативно определены в source change. Mutation consumer принимает только текущую публикацию, проверяет hashes/versions/expiry и input; не повторяет parser/matcher собственными эвристиками. `sourceSystem+unitUuid` и exact number обе защищены uniqueness. Нет собственного fallback decoder. Пока source prerequisite не квалифицирован, shadow mutation consumer может показывать candidate_not_ready, запись запрещена.

### L2. Writer census and deployment attestation

Каждый перечисленный writer имеет disposition из census. UI edits — route через общий owner; source importers — доказанные insert-once, matching после successful immutable import; compatibility scripts — freeze/retire до enable; home-training direct stops writer — route общего owner либо runtime auto выключен на таком контуре; restore инвалидирует candidates. Source legacy остаётся read-only evidence, изменения внешней legacy БД не являются локальным sync. New auto-ineligible condition определяется не угадыванием объектов: до полной versioned census attestation весь mutation scope данного контура заблокирован. Аттестация связывает runtime/source version, разрешённые writers/CLI/config, inventory reservations и import completion; deployment/config delta её инвалидирует.

Canonical factory equality сохраняет исходные consumer semantics: exact ASCII supported source number, правый U+0020 padding удаляется только документированным ERP adapter до записи нового значения. Existing Unicode/нестандартные/manual strings не массово исправляются, идут в census quarantine. Leading zeros/year остаются. Две текстовые формы одного unit UUID — source conflict, одна строка двух UUID — тоже conflict. Bitrix/equipment consumers должны использовать один qualified effective identity; `0` не открывает папку0 и не запускает ERP sync. Изменения legacy-only sentinel представления — явно qualified import policy, не numeric cast.

### D5. Один хозяин factory binding и truthful actor

`MariaDbEffectiveObjectDetails` остаётся единственным current read contract: `fm_maintable` + `fm2_object_detail_edits`. Нельзя создать второе «auto_zavnumber» или писать только legacy table. Link application владеет решениями, reservation и factory transition. Общий transactional repository извлекается из существующего manual store; ручной `ObjectDetailsEditApplication` делегирует factory subtransition в тот же transaction context, сохраняя атомарность patch с другими полями. Не вызывать независимую вложенную transaction с ранним commit.

Actor schema расширяется forward-only: actor_kind=`user|system`, system identity, nullable user ID только для system, сохранение старых snapshot полей/событий без их переписывания. Current updated-by metadata также поддерживает system. Фиктивная учётка для обхода `objects.details.edit` не используется. Runtime factory system authority создаётся только Jobs composition; публичный HTTP параметр `actorKind=system` не принимается. User RBAC/CSRF сохраняются.

Persistence roles (source snapshots/dictionary/address/decisions уже принадлежат prerequisite change; здесь лишь references, не новые копии; точная mutation DDL Gate1):

| Набор | Содержимое и инвариант |
|---|---|
| source snapshots / rows | Полный immutable run, минимальные source fields, watermark, versions, checksum; raw confidential payload вне public UI |
| dictionary versions | Authority/provenance, typed values/units, declared scope; неизвестные refs не default |
| address resolutions | raw hash, extracted entrance, resolver evidence/version/quality, expiry; successful evidence referenced by decision |
| match decisions | object input fingerprint/revision, source snapshot, competitors, outcome/reasons, policy version; append-only |
| link events + request receipts | assign/manual change/manual clear evidence, actor, old/new, timestamp; same request payload replay, mismatch conflict |
| active reservations | Unique source + canonical factory number, unique qualified ERP unit ID, one active binding/object; не два независимых current values |
| refresh outbox | Object + binding revision + consumer; idempotent committed refresh |

Реальное значение остаётся в effective detail projection; reservations/ledger — ownership/evidence, не альтернативная читаемая «истина». Initial seeding существующих номеров не объявляет их автоматически подтверждёнными ERP links: provenance `existing_unverified`, duplicates → quarantine. Sentinel `0` явно исключается только утверждённой import-policy. До завершения reservation census auto-write закрыт. Manual edits/imports также проходят общие guards; изменение underlying source при matching проверяется по fingerprint и общему lock protocol, а не только edit revision.

### D6. Короткая транзакция, конкуренция и запрет автозамены

Lock order: object/case → source decision/version guard → reservation keys в стабильном порядке → effective detail revision. На apply повторно проверяются eligibility, manual hold, expected revision, исходные raw/import hashes, актуальность published source, policy и отсутствие конкурирующего номера. Guard covers bare imports, меняющие данные без details revision; эти writers обязаны участвовать в object locking/version discipline. Если невозможно квалифицировать writer, auto на таких объектах заблокирован.

Success атомарно записывает current detail, reservation, link/detail history, request receipt и outbox. Любая storage error откатывает всё; не держать сеть внутри transaction. Request ID устойчив для пары object+inputRevision+evidence+policy+mode; retry не меняет его. Аналогичные новые requests для уже выполненного решения возвращают already-linked/noop без нового assignment event. Globally conflicting reservation возвращает `number_in_use`.

Первый auto режим только fill-empty. Existing number, manual null или hold не меняются. Ручная смена/очистка требует того же текущего RBAC и source ownership guards; её событие инвалидирует зависимые current facts. Массовое автоматическое исправление старых номеров, даже если кандидаты кажутся очевидными, отложено в отдельный change.

### D7. Интеграции после commit

ERP equipment facts сегодня хранят current dates по object_id, source order — HMAC. Новый consumer обязан проверять identity/revision номера на чтении и commit; старый job не записывает A после переключения на B. Добавить binding lineage к current projection либо эквивалентный qualified identity guard; ранее сохранённые facts без совпадающей lineage не выдаются за актуальные. History остаётся. Shared guard применяется и ручной смене номера, иначе новая feature усилит существующий stale-data риск.

Bitrix document lookup уже читает effective number, поэтому начинает показывать папки сразу после commit. Это не evidence правильности match. После смены номера старые документы не показываются как документы нового номера; historical PDF/order snapshots не меняются. Initial binding запускает bounded prioritized equipment refresh через outbox; shared Bitrix catalog не требует повторного полного обхода для каждого объекта. Outage после commit показывает «данные ещё не получены», а не откатывает правильный номер и не обещает готовность integrations.

### L3. Assignment consumer schedule and diagnostics

Источник публикует кандидатов ночью; отдельный durable assignment consumer получает publication ID и scope, mode=shadow по умолчанию. В auto_fill_empty применяет не более configurable100 решений за batch, по одной короткой transaction; одна active lease на scope, pause проверяется перед каждой записью. Повторный запуск coalesces latest valid publication; старый expired candidate не догоняется. Progress checkpoint/outbox позволяют восстановление после commit до acknowledge без дубля. Scheduler источника и consumer отдельно отключаемы.

В карточке — effective номер, источник/время automatic assignment и последняя причина отказа; equipment candidate list и очередь расхождений от первой поставки; локальное исправление адреса доступно только через её отдельный защищённый seam. Нет кнопки, выбирающей идентичный лифт без отдельного contract. Прежняя ручная форма остаётся, но factory patch участвует в ownership/lineage guards.

## Risks / Trade-offs

- Неверное назначение сразу меняет Bitrix lookup → только blank-only qualified pair, без first/top score, independent shadow benchmark.
- Stale equipment job → binding revision/identity CAS на read и write, сохранение history без показа чужих current facts.
- Неучтённый writer/import/restore → census attestation, общий lock/version protocol, whole-scope deny до квалификации.
- Новый system actor → additive migration/compat readers, никаких фиктивных пользователей, неизменная старая история.
- Outage после commit → номер сохранён, durable refresh и truthful unavailable downstream.

## Migration Plan

1. Принять опубликованный и квалифицированный контракт source поставки, выполнить writer/reservation census на целевом runtime. UNKNOWN закрывает auto.
2. Отдельный verification-input: protected owners/consumer frontier + root RED для actor/schema/assignment/races/lineage; independent planner-required reviews; executor.
3. Additive migrations/readiness/backup inventories, shared transactional owner/manual integration, outbox/current lineage. Rehearsal fresh/upgrade/restore/crash/races, bounded local checks.
4. Independent final review и одна exact-source CI; source/schema версии проверены перед публикацией. Никакого local full make test/verify.
5. После отдельного rollout-разрешения — backup и shadow consumer; canary проектно20 пустых объектов квалифицированного scope, ручная независимая сверка каждого номера и downstream, abort на любом wrong link. Затем расширение.
6. Выключение режима прекращает новые записи. Уже принятые links/history сохраняются; исправление — авторизованное компенсирующее событие. Исторические money/PDF неизменны. Старый runtime без actor/lineage schema не запускается после upgrade; rollback через совместимый forward fix.

## Verification

Все требования mutation spec имеют planned public tests; protected capability owner registration пока отсутствует, prepare честно blocked. Обязательны: actor spoofing/RBAC, partial multi-field patch, manual edit/null/import races, duplicate object/order ownership, source expiry/policy changes, replay/transaction failure, restore epoch/census, late ERP response, Bitrix lookup, literal0/Unicode/leading zeros, old history/PDF invariance. Schema frontiers/readiness/inventories и shared fixtures обновляются; новые domain facts только через application seam. Root спецификации/RED, отдельный sol/low executor, independent gates по planner.


### Уточнение владельца14.12 — подъезд и получение номера

При точном совпадении полного подъезда строка1С этого подъезда является основной для сличения; строки других явно заданных подъездов того же дома доступны отдельно для исправления адресов, но не создают ложную неоднозначность. 1 и1а различны. Неизвестный подъезд/маркер «лифт» не исключается как заведомо другой. Если в том же подъезде несколько возможных единиц, требуется сличение оборудования.

Цель — получить заводской номер1С для незаполненного FM. Значения null, пустая строка и0 в FM означают отсутствие номера. Номер из единственной строки с точным подъездом показывается кандидатом для заполнения, не расхождением с0. Заполненные номера не перезаписываются и не являются предметом проверки различий этой страницы. Предложение в диагностическом preview не означает квалифицированную автоматическую запись; текущая dev-выкладка её не выполняет.
