# Автоматическое присвоение заводского номера: существующие кодовые швы

Дата исследования: 2026-12-09. Это planning-only разбор текущего кода; live-вызовы, delivery binding и реализация не выполнялись. Исследование не подтверждает доступность или состав реальных BI-данных.

## 1. Где сейчас живёт эффективный заводской номер

Каноническое чтение уже определено классом `MariaDbEffectiveObjectDetails`: исходное значение берётся из `fm_maintable.zavnumber`, а наличие ключа `zavnumber` в `fm2_object_detail_edits.values_json` полностью перекрывает import, включая явный `null` (`app/InstallationProcess/MariaDbEffectiveObjectDetails.php:7-21`). Карточка объекта повторяет ту же модель: накладывает edits на legacy-строку и выдаёт `factoryNumber` из результата (`app/InstallationProcess/MariaDbYiiObjectCard.php:72-96`). Очередь объектов также строит SQL через `MariaDbEffectiveObjectDetails::sqlValue`, то есть использует effective, а не только legacy-значение (`app/InstallationProcess/MariaDbYiiObjectQueue.php:71`, `app/InstallationProcess/MariaDbYiiObjectQueue.php:152-153`).

Поле уже входит в общий реестр редактируемых деталей как nullable string длиной до 120 байт (`app/InstallationProcess/ObjectDetailsFieldRegistry.php:7-15`, `app/InstallationProcess/ObjectDetailsFieldRegistry.php:17-35`). HTTP-форма разрешает оператору менять его вместе с адресом и регистрационным номером (`app/YiiRuntime/Views/object-card.php:158`), а POST создаёт `ObjectDetailsEditCommand` с `expectedRevision` (`app/YiiRuntime/Controllers/ObjectCardController.php:168-179`).

Следствие для плана: новым authoritative отображаемым значением должен оставаться effective `zavnumber`. Не следует вводить второе «автоматическое» поле, которое читатели должны будут самостоятельно приоритизировать, и нельзя обновлять только `fm_maintable.zavnumber`: такой update будет невидим, если уже существует override в `values_json`.

## 2. Существующий write seam и его ограничения

Публичный application seam ручного изменения — `ObjectDetailsEditApplication::edit`: он нормализует patch, строит fingerprint из actor/object/revision/patch и передаёт всё store (`app/InstallationProcess/ObjectDetailsEditApplication.php:4-12`). Store в одной транзакции:

- проверяет активного пользователя, роль `fkr_operator`/`manager` и grants `objects.details.edit` + `objects.read` (`app/InstallationProcess/MariaDbObjectDetailsEditStore.php:18-23`, `app/InstallationProcess/MariaDbObjectDetailsEditStore.php:44-49`);
- блокирует installation case и current edit row, проверяет request replay и `expectedRevision` (`app/InstallationProcess/MariaDbObjectDetailsEditStore.php:20-30`);
- обновляет current projection только optimistic-CAS переходом ревизии и добавляет неизменяемое событие с old/new snapshots (`app/InstallationProcess/MariaDbObjectDetailsEditStore.php:30-37`).

Схема закрепляет один current row на объект, уникальные `(object_id, revision)` и `request_id`, а UPDATE/DELETE истории запрещены триггерами (`app/InstallationProcess/ObjectDetailsEditingSchemaMigration.php:14-23`). Общая история карточки объединяет process events и object-detail events, упорядочивая их детерминированно (`app/InstallationProcess/MariaDbYiiObjectCardProjection.php:149-168`).

Этот seam нельзя вызывать nightly-job от имени фиктивного пользователя. `ObjectDetailsEditCommand` требует положительный integer `actorId` (`app/InstallationProcess/ObjectDetailsEditCommand.php:5-10`), authorization требует живого UI-пользователя, а event schema хранит только `actor_user_id`/display snapshot и допускает лишь `event_type='object_details_changed'` (`app/InstallationProcess/ObjectDetailsEditingSchemaMigration.php:15-17`). У автоматического решения сейчас нет честного system provenance, confidence/match evidence или причины отказа.

Безопасный будущий seam — отдельная application-команда уровня InstallationProcess, например `assignFactoryNumber`, с явно фиксированным system actor, детерминированным operation/request id, ожидаемой ревизией и evidence snapshot. Она должна владеть тем же переходом current details + append-only history в одной транзакции. Общую низкоуровневую CAS/историческую механику разумно выделить из `MariaDbObjectDetailsEditStore`, чтобы ручная и автоматическая команды не дублировали запись. При этом авторизация различается: UI сохраняет RBAC-проверку, job принимает только точный internal system authority и не получает HTTP seam.

Перед такой реализацией требуется schema-решение для provenance. Подмена system actor техническим пользователем скрывает источник решения. Предпочтительнее расширить историю полями actor kind/id и match evidence либо завести отдельное append-only событие назначения, которое проецируется в общую историю. Любой вариант должен сохранить существующие события и читателей.

## 3. Что уже умеет ERP equipment sync и чего не умеет

Действующий ERP sync работает в обратном направлении относительно новой задачи. Сначала `MariaDbErpEquipmentFactsCandidates` читает только уже известные effective `zavnumber` и формирует ограниченный список заказов (`app/InstallationProcess/MariaDbErpEquipmentFactsCandidates.php:5-15`). Затем ERP SQL ищет эти номера в `BI_DЗаказКлиентаID` и возвращает только даты комплектности/отгрузки (`app/InstallationProcess/MariaDbErpEquipmentFactsSource.php:12-33`). Delivery также принимает именно список существующих номеров, делает bounded chunks и нормализует только `sourceOrderNumber`, readiness/first/full shipment dates (`app/InstallationProcess/NativeErpEquipmentFactsDelivery.php:17-45`).

Значит, текущий адаптер не может обнаружить заводской номер для объекта без номера. В нём нет запроса полного/дельта-каталога ERP-заказов по адресу и параметрам лифта, нет нормализации адреса, набора параметров оборудования, ranking/confidence или обработки нескольких кандидатов. Точные BI-таблицы и поля для этого обязан определить отдельный источник исследования; их нельзя вывести из существующего SQL.

Локальная сторона содержит потенциальные признаки для сопоставления: imported detail payload и effective manual overrides для `floors`, `stops`, `weight`, `speed`, `pittype`, `pitmaterial`, `lift_type`, `paired` (`app/InstallationProcess/MariaDbEffectiveObjectDetails.php:16-21`). Legacy snapshot явно импортирует адрес, подъезд, этажность, грузоподъёмность, скорость, тип/материал шахты и paired (`app/InstallationProcess/MariaDbLegacySourceSnapshot.php:15-16`, `app/InstallationProcess/MariaDbLegacySourceSnapshot.php:36-46`). Однако их семантическая совместимость с ERP пока не доказана: справочники, единицы, null/unknown, адресные корпуса/строения и значение подъезда требуют нормативной нормализации.

Текущий persistence equipment facts матчится строгим binary equality effective `zavnumber`; ноль кандидатов и несколько объектов записываются как diagnostics, а единственный match получает current/history дат (`app/InstallationProcess/MariaDbEquipmentFacts.php:20-29`). Сами даты хранятся по `object_id`, а номер — только как HMAC evidence (`app/InstallationProcess/EquipmentFactsSchemaMigration.php:13-17`). После смены номера старые current equipment facts не перепривязываются и не очищаются автоматически. Поэтому assignment-транзакция/последующий reconcile должны явно решить stale-fact policy; иначе карточка продолжит показывать факты прежнего заказа до следующего successful sync или дольше (`app/InstallationProcess/MariaDbYiiObjectCardProjection.php:184-205`).

## 4. Bitrix и чертежи/документы заказа

Имеющаяся интеграция — не отдельный объектный binding, а current projection папок Bitrix по `order_number`. Полная валидированная выдача атомарно заменяет таблицу (`app/InstallationProcess/OrderDocumentLinksApplication.php:5-22`, `app/InstallationProcess/MariaDbBitrixOrderDocumentLinks.php:14-18`); схема индексирует exact binary `order_number` (`app/InstallationProcess/BitrixOrderDocumentLinksSchemaMigration.php:14-24`). Имена одиночных/диапазонных папок разворачиваются в номера заказов (`app/InstallationProcess/BitrixOrderDocumentFolderMapper.php:5-18`).

Карточка и отдельный reader каждый раз находят документы по текущему effective `zavnumber` (`app/InstallationProcess/MariaDbYiiObjectCard.php:95`, `app/InstallationProcess/MariaDbYiiObjectCard.php:108-112`, `app/InstallationProcess/MariaDbBitrixOrderDocumentLinksRead.php:15-17`). Поэтому новое автоматическое назначение немедленно «перепривяжет» видимые чертежи/документы без отдельной записи связи и даже до следующего Bitrix sync, если таблица уже содержит такой номер. Это полезно, но рискованно: ошибочный номер сразу открывает документы другого заказа. Multiple distinct links сейчас остаются списком; object-level подтверждения соответствия нет.

В исследованном `app/` отдельной интеграции чертежей, кроме Bitrix order-document links, не найдено. Следовательно, план не должен предполагать второй drawing API. Если под «чертежами» имеется иной контур, это UNKNOWN и требует отдельного контракта/адаптера.

Rebind policy должна быть частью acceptance: новое назначение вступает в силу атомарно для всех effective-number consumers; старые ссылки перестают показываться; отсутствие/несколько папок не превращают match в подтверждённый; документная ссылка может служить дополнительным evidence только при заранее определённой надёжности, но не побочным write-owner.

## 5. Jobs и nightly orchestration

У проекта есть durable Jobs seam. Scheduler process каждую секунду вызывает зарегистрированные schedulers (`app/Jobs/JobsSchedulerProcess.php:17-25`), а runtime регистрирует допустимые job types, worker и scheduler compositions (`app/Jobs/JobsRuntimeCommand.php:19-21`, `app/Jobs/JobsRuntimeCommand.php:40-51`). ERP equipment и Bitrix document jobs сейчас hourly: scheduler округляет Moscow time до часа, создаёт deterministic slot/idempotency key и учитывает пропущенные slots (`app/Jobs/MariaDbEquipmentFactsScheduler.php:5-15`, `app/Jobs/MariaDbOrderDocumentLinksScheduler.php:5-24`). Handler изолирует внешний вызов и переводит failure в retryable (`app/Jobs/JobHandlerRuntime.php:14-27`).

Для nightly assignment нужен новый отдельный job type/scheduler/handler, а не побочный эффект существующего `erp.equipment-facts.sync`: текущий job имеет другой вход, receipts и authority (`app/InstallationProcess/EquipmentFactsApplication.php:9-20`). Ночной slot должен быть однозначным по Moscow date, replay-safe и catch-up bounded. Один run должен сначала получить и полностью проверить source snapshot, затем оценить кандидатов и только после этого применять команды; partial/invalid ERP response не должен назначать ни одного номера.

Следует заранее определить порядок относительно hourly jobs. Минимально безопасно: assignment после успешного source snapshot, затем equipment reconcile для новых номеров; Bitrix refresh может идти независимо, потому что links keyed by order number. Нельзя полагаться на время запуска для защиты гонок: manual edit и nightly assignment должны встретиться на общей object revision/CAS. При конфликте job обязан оставить решение неприменённым, записать диагностический outcome и переоценить объект на следующем run, а не перезаписывать ручное изменение.

## 6. Предлагаемые границы и fail-closed правила

Планируемый поток:

1. Read-only ERP adapter получает bounded, полностью валидированный snapshot кандидатов с source identity, адресом и согласованными equipment attributes. Ни один DML не выполняется до полной проверки ответа.
2. Matcher читает единый локальный snapshot effective address/entrance/equipment fields + current revision. Нормализация и scoring являются чистой детерминированной политикой с версией.
3. Только один уникальный кандидат, прошедший нормативные обязательные признаки и порог, порождает command. Zero/ambiguous/insufficient/conflicting candidates дают append-only run diagnostics, но не меняют `zavnumber`.
4. Assignment application под named/run lock и row locks повторно проверяет revision, что effective `zavnumber` всё ещё допускает автоматическое назначение, и что этот factory number не effective у другого объекта. Затем атомарно пишет current override, assignment event/evidence и idempotent request receipt.
5. Consumers продолжают читать effective `zavnumber`; equipment facts для нового номера обновляются явным reconcile, а документные ссылки лишь проецируются по exact number.

Отдельное продуктовое решение требуется для уже заполненного номера. Без него safest default: автоматически заполнять только effective missing (`null`, empty, legacy literal `0` после нормативной трактовки), никогда не менять непустой manual/import number. Повторный запуск с тем же результатом — noop/replayed. Изменение ERP-кандидата после назначения не должно молча переписать историю; это отдельный discrepancy для ручного разрешения либо отдельная явно разрешённая correction-команда.

Права: пользователю не добавляется capability для nightly job; internal handler получает точный system authority. Просмотр результата следует существующему `objects.read`; ручная коррекция сохраняет `objects.details.edit`. Для расследования нужны source/provenance, policy version, сравнивавшиеся нормализованные признаки, masked external identity и reason codes; секреты и raw ERP payload в историю не пишутся.

## 7. Основные недостающие поведения и риски

- Нет ERP discovery query для объектов без `zavnumber`; текущий source намеренно фильтруется уже известными номерами.
- Нет доказанной карты BI address/equipment fields к локальным полям, правил нормализации и threshold/ambiguity policy.
- Нет system-capable канонической команды назначения и честного provenance schema; существующий UI store требует пользователя.
- Нет уникальности effective `zavnumber` на уровне БД. JSON override не позволяет простым unique index защитить cross-object collision; проверка и блокировка/identity table должны быть спроектированы явно.
- Named lock equipment sync защищает только его собственный run (`app/InstallationProcess/MariaDbEquipmentFacts.php:9-16`), но не сериализует его с object-details edit. Общая ревизия защищает номер от ручной гонки только если assignment использует тот же CAS seam.
- Смена номера мгновенно меняет Bitrix links, но не очищает уже сохранённые equipment current facts по object id. Это главный integration rebind риск.
- История object details immutable, но current JSON сохраняет лишь последнее значение; rollback должен быть новой коррекцией, а не удалением/редактированием события.
- У existing document projection нет object ownership; наличие папки с совпавшим номером не доказывает правильность объекта.
- Нет отдельного drawings integration в текущем коде; любые обещания о нём остаются UNKNOWN.
- Nightly schedule, retention/run diagnostics, operator visibility, retry/dead-letter и backfill для существующих пустых объектов пока не определены.

Итоговая безопасная точка владения — новая InstallationProcess application-команда, переиспользующая общую CAS/append-only механику effective object details. Matcher, ERP transport, Jobs scheduler, HTTP/UI и Bitrix projection остаются адаптерами/читателями и не получают права самостоятельно менять заводской номер.
