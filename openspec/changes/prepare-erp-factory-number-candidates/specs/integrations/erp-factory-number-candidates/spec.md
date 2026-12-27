## Актуальный scope — 14.12.2026, продолжение runtime

Решения владельца: ежедневное заполнение **всех** пустых номеров ФКР Москвы, включая объекты без даты старта; год старта — только фильтр. Обязательны совпадающие грузоподъёмность и скорость; остановки проверяются, когда указаны в FM, этажность их не заменяет. DaData/LLM исключены полностью. Работа и выкладка на существующий dev разрешены; production fm.shlz.ru запрещён. Gate1–5, harness admission, CI/PR/review ceremony отменены как блокирующий процесс; необходимые focused checks и сохранность истории обязательны. UNKNOWN characteristics/source identity не дают права на запись.

## Purpose

Подготовить квалифицированный каталог оборудования ЕРП с локальными адресными corrections и воспроизводимые кандидаты для заводского номера объекта FM, не изменяя действующие номера или интеграционные связи.

Простыми словами: ночная проверка объясняет, какие соответствия доказаны, а какие неизвестны/неоднозначны. Контракт `ERP-FACTORY-NUMBER-CANDIDATES-001`; назначение номера выполняется отдельным change `auto-link-erp-factory-numbers`.

## ADDED Requirements

### Requirement: Source qualification and complete snapshots

Система SHALL принимать для qualified_unique публикации только полный, квалифицированный и свежий снимок объявленного source scope с версиями источника, dictionary, address resolver, политикой scope и временем среза. Наличие строк и успешный HTTP/SQL ответ недостаточны. Неполная пагинация, достигнутый лимит, неизвестная свежесть ETL, конфликт версий, устаревшие обязательные справочники или истёкший freshness budget SHALL давать `source_not_ready` без назначений. Предыдущий снимок не заменяет свежий незаметно. Ошибка одной обязательной части блокирует публикацию нового снимка целиком; проверенный независимый scope допускается только как отдельный снимок.

#### Scenario: Truncated source
- **WHEN** источник вернул 500 строк, признак следующей страницы есть, а следующая страница не получена
- **THEN** run получает `source_not_ready`, ни один заводской номер и интеграционная связь не изменяются

### Requirement: Ограничение каталога по дате документа и действующим номерам

Система SHALL выбирать номера опросных листов с датой документа от 01.01.2024 включительно и существующие номера ФМ независимо от даты. Для проверки уникальности каждого номера SHALL учитываться исторические дубликаты. Документы до границы без действующей привязки не становятся самостоятельными кандидатами. Год программы и договор не ограничивают подбор.

#### Scenario: Старый дубликат
- **WHEN** у действующего листа появился второй действующий лист с тем же номером до границы отбора
- **THEN** номер нельзя назначить автоматически, даже если у старого листа нет адреса

#### Scenario: Проверка уже заполненного номера
- **WHEN** в ФМ внесён номер лифта из другого подъезда
- **THEN** результат проверки номера содержит `entrance_conflict`, замена не предлагается и не выполняется

### Requirement: Authoritative parameter decoding

Для v1 auto-qualified пары обязательны capacity_kg и speed_m_s, известные с обеих сторон; все явно доступные квалифицированные сравнимые признаки MUST NOT противоречить. Explicit stops при наличии в FM требует известного source stops; floors его не заменяет. Система SHALL сравнивать технические величины только после расшифровки по квалифицированному versioned справочнику с единицами, семантикой поля, автором и первичным evidence либо явно проверенным mapping с основанием. Эмпирическая корреляция legacy, шифр модели и значение по умолчанию MUST NOT подменять квалифицированный mapping. Решение владельца о12 ошибках FM сохраняется как отдельное evidence, не даёт полного словаря остальных UUID и не меняет FM характеристики автоматически. Неизвестный/конфликтный GUID даёт `dictionary_unknown`; различие обязательных известных характеристик — `parameter_conflict`. Этажность здания и количество остановок MUST NOT автоматически приравниваться. NULL/ноль/неизвестное значение не доказывают совпадение.

#### Scenario: Same capacity, different source meaning
- **WHEN** FM содержит этажность 12, BI содержит число остановок 11, отдельного числа остановок в FM нет
- **THEN** система не объявляет эти значения совпадающими или конфликтующими значениями одного поля; stops остаётся unavailable и не устраняет конкурентов

#### Scenario: Unknown dictionary reference
- **WHEN** для обязательной грузоподъёмности кандидата отсутствует authoritative GUID mapping
- **THEN** qualified_unique не публикуется, сохранена диагностика `dictionary_unknown`

### Requirement: Exact house and full entrance identity

Система SHALL устанавливать дом по policy-v2: canonical FM house/ФИАС с сохранённым provenance и полному однозначному local exact совпадению структурных компонентов, current manual address correction, explicitly scoped confirmed alias либо сохранённое qualified house evidence. Голое совпадение текста/флаг confirmed недостаточны; улица, номер дома, корпус/строение и регион сохраняют смысл. Internal UUID адресного справочника MUST NOT автоматически трактоваться как ФИАС GUID. Подъезд сравнивается отдельно, целиком, после безопасной нормализации регистра/внешних пробелов; `1`, `1а`, `1б`, `1л`, `1п` различны. Latin/Cyrillic confusables, диапазон, несколько подъездов, неизвестная секция, конфликт между structured и free text дают `address_review_required`; fuzzy/parser вывод сам по себе не разрешает запись. Исходная строка и evidence преобразований сохраняются.

#### Scenario: Lettered entrances are distinct
- **WHEN** дом совпадает, у FM подъезд `1а`, а у ERP `1`
- **THEN** кандидат не считается соответствующим подъезду; буква не отбрасывается

#### Scenario: Range is not a single entrance
- **WHEN** в ERP указан подъезд `1-3`
- **THEN** он не разворачивается в три разрешённых автоматических соответствия и получает `address_review_required`

### Requirement: Eligible equipment and program scope

Система SHALL различать опросный лист, действующий заказ и отдельную единицу оборудования. Для записи требуется квалифицированная связь с действующим, неудалённым, неотменённым, нетестовым заказом нужного типа и единственным заводским номером. Номер опросного листа без подтверждённой order identity не переносится. Identity policy-v2: source namespace + UUID единицы оборудования являются первичным ключом, номер — точная строка из квалифицированной source записи. Для auto поддержан ASCII формат `[0-9]+\.[0-9]{2}`; убирается только документированный правый padding U+0020. Ведущие нули и суффикс значимы; Unicode lookalikes/иной whitespace/формат дают `number_format_unknown`. Две строки номера для одного unit UUID дают `source_identity_conflict`, не два оборудования. Один номер с двумя unit UUID также блокируется. Existing/manual нестандартные номера сохраняются и отправляются в census, не переименовываются автоматически. Scope задаётся target FM-программой и versioned полной mapping-политикой; доступный подтверждённый договор/позиция используется как дополнительное evidence. Недоступный/пустой direct Договор не является фильтром исключения, contract/region/type filters требуют доказанной полноты; суффикс номера `.26` и календарная дата не задают год замены. Количество больше единицы без unit identity, конкурирующая редакция/заказ или неизвестный lifecycle дают `order_not_qualified`/`scope_unknown`. Отсутствие заказа сохраняется как `waiting_order` и перепроверяется при позднем появлении заказа.

#### Scenario: Program and manufacture years differ
- **WHEN** объект программы 2027 связан подтверждённым договорным mapping с действующим заказом `51000.26`
- **THEN** суффикс `.26` не исключает его; без договорного mapping сам суффикс не включает заказ в программу

### Requirement: Mutual uniqueness with unresolved competitors

Система SHALL учитывать полную группу FM-объектов и ERP-единиц в подтверждённом доме/подъезде/scope. Публикация qualified_unique допускается только для взаимно однозначной доказанной пары, не имеющей unresolved possible competitors с неизвестными значениями. Один номер не может одновременно принадлежать двум объектам; известные reservations учитываются глобально, за пределами текущего batch. Sorting, first match, highest score или случайное разрешение симметрии MUST NOT назначать номер. Два одинаковых лифта без дополнительного общего идентификатора дают `ambiguous`.

#### Scenario: One arrived order for two identical lifts
- **WHEN** в FM два лифта, включая уже имеющие номер, по 400 кг в одном подъезде, а в ERP пока одна подходящая единица
- **THEN** ни одному не присваивается номер: два FM-объекта конкурируют за одну ERP-единицу

#### Scenario: Missing parameter is a competitor
- **WHEN** у одного ERP-кандидата подтверждены 400 кг, у второго грузоподъёмность неизвестна, остальные identity поля совпадают
- **THEN** неизвестный кандидат не отбрасывается ради уникальности первого, автоматической записи нет

### Requirement: Versioned bounded address processing

Система SHALL использовать только локальный детерминированный разбор и сохранённые bindings. Кэш содержит адресный hash, версии parser/catalog/correction. Изменение только номера не инвалидирует разбор дома. Новые дома и заказы пересматривают прежние no-target. DaData, paid fallback и LLM запрещены.

#### Scenario: Same nightly input
- **WHEN** новый run видит прежний адрес и действующую версию валидного кэша
- **THEN** повторный разбор и matching неизменных входов не выполняется; проверка остальных условий назначения всё равно выполняется

### Requirement: Observable results and controlled exceptions

Система SHALL показывать пользователю с `objects.read` в рамках доступного объекта состояние проверки и понятную причину отсутствия номера. Список кандидатов с различающимися/неизвестными признаками доступен только действующим полномочиям редактирования/операционного контроля. Административная страница с `erp.factory_number.reconcile` позволяет локальные address corrections по требованиям ниже. Подтверждение заводского кандидата, ручной выбор неразличимых лифтов и новая hold UI не входят в этот change. Обычная защищённая ручная форма сохраняется отдельным действующим поведением; raw credentials и чужие объекты не раскрываются.

#### Scenario: Ambiguity is visible
- **WHEN** два технически одинаковых кандидата подходят одному объекту
- **THEN** UI сообщает «Не удалось однозначно определить оборудование» и показывает допустимые кандидаты уполномоченному оператору; номер не заполнен, статус интеграции не GREEN

### Requirement: Read only nightly candidate publication

Система SHALL запускать подготовку кандидатов через durable daily slot (default 02:02 Europe/Moscow), bounded paging/normalization, один active run/scope, checkpoint/resume и coalesce missed slots. Никакой результат, включая `qualified_unique`, MUST NOT менять factory number, active binding reservations, object-detail history или downstream identity. Неизвестные prerequisites сохраняются как причины неготовности, не approval. Published candidate содержит source snapshot, dictionary/policy/resolver versions, target input fingerprint/revision, полный competitor set и expires_at; TTL не превышает минимальный freshness budget всех зависимостей. Consumers получают лишь атомарно опубликованный полный snapshot. Replay не дублирует versioned publication.

#### Scenario: Unique result is still read only
- **WHEN** квалифицированный complete snapshot даёт единственную доказанную пару
- **THEN** публикуется `qualified_unique` evidence, effective номер и связанные интеграции не меняются

#### Scenario: Restart during preparation
- **WHEN** worker упал до полной публикации либо пропустил несколько ночных слотов
- **THEN** partial snapshot не виден consumer; возобновление/coalesced новый run завершается не более одной публикацией на immutable input и policy version

### Requirement: Exact policy and evidence compatibility

Система SHALL применять immutable policy-v2 из design с evidence classes local_exact/manual_address/confirmed_alias/retained_house, required matrix capacity+speed и правилами explicit stops. Policy/dictionary/source версии входят в candidate hash; смена любого входа требует нового candidate. Нормализованный текст дома, вероятная GUID расшифровка или отсутствие одного обязательного поля не дают `qualified_unique`.

#### Scenario: Same text without house authority
- **WHEN** parser выдаёт одинаковый адрес дома для FM/ERP, но нет canonical FM house authority/provenance или полного structural evidence
- **THEN** результат `address_review_required`, candidate не qualified

#### Scenario: Speed conflicts despite matching capacity
- **WHEN** дом/подъезд/scope и400кг совпадают, FM speed=1, source speed=1.6 м/с
- **THEN** результат `parameter_conflict`, назначаемого candidate нет

#### Scenario: Mandatory field missing on one side
- **WHEN** capacity совпадает, но speed отсутствует у одного кандидата или FM
- **THEN** результат `parameter_unknown`, такой узел сохраняется possible competitor и не устраняется ради другой пары

#### Scenario: Two numbers point to one equipment identity
- **WHEN** source прислал unit UUID U с номерами `00123.26` и `123.26`
- **THEN** это `source_identity_conflict`; нельзя объединить по numeric cast или опубликовать две qualified единицы

### Requirement: Authorized candidate publication and access

Система SHALL разрешать publication только доверенной внутренней source-job authority; HTTP caller не может публиковать произвольное доказательство или повышать diagnostics в qualified. Чтение ограничено existing objects.read scope, детали кандидатов — existing edit/operations permissions. Попытка неавторизованной публикации даёт authorization_denied без нового evidence publication; технический security audit допустим.

#### Scenario: Fake qualified candidate
- **WHEN** пользователь передаёт объект с type=qualified_unique через неподдержанный HTTP/system spoofing вход
- **THEN** публикация отвергнута, кандидат не виден mutation consumer и factory значения неизменны

### Requirement: Target driven reconsideration and honest parsing

Система SHALL сохранять все прочитанные source identities и отличать no_target от unparsed UNKNOWN. Новые FM-дома/программы, изменения source/заказов/номеров и target параметров вызывают rematch соответствующих retained rows. Без надёжного watermark используется bounded complete scan с diff, не timestamp-only исключение поздних orders. Отсутствующие компоненты корпуса/строения MUST NOT достраиваться по единственному дому неполного FM-каталога. Full entrance сохраняет kind/span; «лифт1а» не равен «подъезд1а».

#### Scenario: New target invalidates no target
- **WHEN** прежний source адрес имел no_target при catalog revision7, а revision8 добавляет соответствующий дом
- **THEN** строка повторно сличается локально, прежний negative не скрывает её и новый Clean не требуется для exact совпадения

#### Scenario: Factory number arrives later
- **WHEN** действующий заказ/номер появляется у ранее прочитанного адреса, имеющего valid house cache
- **THEN** equipment matching запускается вновь, paid request count не увеличивается

#### Scenario: Missing corpus in incomplete catalog
- **WHEN** source содержит дом10 без достаточного сведения о корпусе, а единственный target — дом10 корпус1
- **THEN** local_exact не возникает, результат требует address review, корпус1 не додумывается

#### Scenario: Lift marker is not an entrance
- **WHEN** source содержит «лифт1а», target — подъезд1а
- **THEN** kind/span сохраняются, автоматического entrance match нет до явной квалифицированной адресной редакции

### Requirement: Administrative address reconciliation

Система SHALL предоставлять отдельную административную страницу с permission `erp.factory_number.reconcile`, проверяемым на сервере для чтения и действий. Initial grant отсутствует; назначение через existing access administration отдельно. `access.administer`, `objects.read` или `objects.details.edit` сами по себе не дают reconciliation permission. Административный список показывает original source survey/order/номер/observation, parsed компоненты, correction рядом с original, canonical FM house/ФИАС, метод/основание, автора/время/revision, отдельно address/equipment candidates и известные/unknown параметры. Фильтры problem/program/address/number, поиск и pagination сохраняются при возврате после действия. Last/next attempt, cache hits и paid request count видны; secrets/raw SQL/payload скрыты, пользовательский текст escaped. Минимальные состояния: matched, waiting_order, no_target, unparsed, ambiguous_house, entrance_conflict, ambiguous_equipment, stale_correction, source_error, provider_error.

Объекты с расхождением данных FM/1С, пропущенными/нерасшифрованными обязательными характеристиками или equipment ambiguity SHALL отображаться отдельной приоритетной группой вверху списка, до обычных результатов, при тех же фильтрах и scope. Стабильная сортировка/пагинация не скрывает их на поздних страницах. Для каждого объекта значения FM и1С показаны рядом с происхождением/временем и различиями по полному подъезду, capacity, speed, stops и прочим доступным квалифицированным параметрам; missing_in_fm/missing_in_1c/unknown_unmapped выделены отдельно от different; совпадение дома не скрывает конфликт параметров. Ни FM, ни1С не объявляются автоматически правильными. Source rows с конфликтом не должны исчезать только потому, что matcher исключил proven edge. При отсутствии различий явно показывается «По доступным данным оборудование неразличимо». Это не кнопка принудительного назначения.

#### Scenario: Equipment ambiguity precedes normal results
- **WHEN** подходящий фильтрам список содержит matched объектA и ambiguous_equipment объектZ с кандидатами400/630кг
- **THEN** Z находится в верхней группе независимо от алфавита/времени,400 и630 показаны рядом как различие, A следует после проблемной группы

#### Scenario: Indistinguishable equipment
- **WHEN** два кандидата имеют одинаковые известные параметры, а общий различающий идентификатор отсутствует
- **THEN** верхняя группа прямо сообщает неразличимость; неизвестная характеристика не выдаётся за совпадение, выбрать номер принудительно нельзя

#### Scenario: Unauthorized administrator label
- **WHEN** пользователь с access.administer без erp.factory_number.reconcile открывает admin route или вызывает correction API
- **THEN** access denied, source/candidates не раскрыты, correction/history не созданы

### Requirement: Versioned local address correction

Система SHALL разрешать уполномоченному пользователю preview и сохранение локального прочтения адреса/полного подъезда либо выбор существующего canonical FM house/ФИАС с обязательным основанием. Source1С, original snapshots и factory values не изменяются. Один application seam владеет save/replace/revoke/explicit alias; HTTP требует CSRF и session actor, сервер проверяет permission/scope/current source address hash/correction revision/catalog revision. Preview привязан к actor/command/затрагиваемым source identities. Успех атомарно добавляет correction event, revision, receipt и local rematch; прежняя история не переписывается. Execute повторяет все проверки preview. Request replay exact payload/actor возвращает тот же outcome без нового event; другой payload с тем же ID — request_id_conflict; stale revision/hash — input_changed; недействующий canonical house — house_not_available; пустое основание — reason_required; storage failure откатывает всё. Paid provider не вызывается ни preview, ни save/revoke/rematch, ни вводом текста.

Частная correction привязана к source identity+address hash. Изменение upstream адреса делает её stale и требует новой явной validation; refresh не уничтожает историю. Alias для многих rows создаётся только отдельным explicit действием с preview полного affected set, exact variant/scope и audit; обычная correction не распространяется автоматически. Отмена/замена добавляет superseding event. Address correction меняет только evidence дома/подъезда и не обходит equipment uniqueness/unknown competitors.

#### Scenario: Local correction preserves source and number
- **WHEN** пользователь с permission подтверждает preview исправления source строки на canonical домH и подъезд1б с причиной, revision0 и valid CSRF
- **THEN** возникает correction revision1 с original hash/actor/reason; local rematch обновляет диагностику, original1С и effective factory number прежние, paid calls=0

#### Scenario: Two admins and replay
- **WHEN** два администратора сохраняют разные preview от revision0, затем победитель повторяет тот же request
- **THEN** ровно одна correction revision1, проигравший получает input_changed, replay не добавляет event; изменённый payload прежнего request даёт request_id_conflict

#### Scenario: Source address changes
- **WHEN**1С меняет адрес source identityS после сохранения correction для hashA
- **THEN** correctionA остаётся в истории со статусом stale, не применяется к hashB; dependent publication непригодна для assignment до rematch/revalidation

#### Scenario: Private correction is not a shared alias
- **WHEN** две строки1С имеют похожий адрес, пользователь исправляет только первую
- **THEN** вторая не изменяется; массовый alias требует отдельного preview точного списка и явного действия

#### Scenario: Address resolution cannot break equipment tie
- **WHEN** correction однозначно подтверждает дом, но два технически одинаковых лифта остаются возможными
- **THEN** результат ambiguous_equipment остаётся в верхней группе и номер не назначается

#### Scenario: Missing CSRF and rollback
- **WHEN** HTTP correction не имеет valid CSRF либо persistence завершается ошибкой до commit
- **THEN** никаких correction/revision/receipt/rematch facts не появляется, original и factory history сохранены

### Requirement: Manual discrepancy correction in owning system

Система SHALL предоставлять очередь ручного сличения данных, а не только выбора кандидатов. При расхождении известного параметра, отсутствии значения, unknown GUID, несовпадении номера или неоднозначности сохраняются FM и1С значения, units, source identities/observation и объяснение проблемы. Администраторы FM исправляют FM через существующее авторизованное редактирование с сохранением RBAC/CAS/history. Операторы1С исправляют данные непосредственно в1С по информированию от администраторов1С; витрины BI и upstream1С из FMonitor MUST NOT изменяться. Local override характеристик1С не создаётся. Адресная локальная интерпретация остаётся отдельным явно разрешённым действием и не меняет технические характеристики.

Страница SHALL давать переход в существующую карточку FM для исправления при наличии действующего permission, сохранять обратный путь/фильтр и предоставлять читаемые source survey/order/номер и различия для ручной передачи ответственным1С. Автоматическая отправка сообщений не входит. После изменения FM или поступления исправленного snapshot1С запускается local rematch; пункт не считается решённым от нажатия «проверить»/передачи сообщения, только по новым фактам. Если витрина ещё не обновилась, остаются прежние расхождение и observation time. Ручная смена номера продолжает действующие ownership/lineage guards второй поставки, не является force-match.

#### Scenario: Known conflicting data stays at top
- **WHEN** дом и подъезд совпадают, FM содержит400кг,1С630кг, поэтому qualified equipment edge отсутствует
- **THEN** объект всё равно находится в верхней очереди с400/630, units и source identity; оператор видит необходимость ручной проверки, а не только «кандидат не найден»

#### Scenario: FM correction resolves mismatch
- **WHEN** администратор FM исправляет ошибочное значение через existing authorized edit, сохранив append-only историю
- **THEN** local rematch использует новую effective revision; строка покидает верхнюю очередь только если конфликт фактически устранён и других проблем нет, paid calls=0

#### Scenario: Upstream correction waits for source refresh
- **WHEN** оператор1С исправил характеристику в1С, но новый BI snapshot ещё не поступил
- **THEN** FMonitor сохраняет расхождение с прежним observation time; после свежего snapshot local rematch пересчитывает статус без UPDATE витрины и без local parameter override


Система SHALL отделять paid provider attempts от бесплатных BI reads/rematches в метриках. Local exact/current correction/qualified cache проверяются до provider; pure equipment conflict/missing или incomplete source/target/dictionary не допускают paid fallback. TTL expiry без нового обоснованного invalidation не разрешает вызов. Batch должен иметь exact variant hashes, tariff, maximum cost и request cap; concurrent workers дедуплицируются по одному house key. Reservation до запроса и unknown outcome после crash/timeout учитываются в cap; recovery не повторяет неизвестно завершённый запрос без явного разбора. Budget отказ и provider ошибка не меняют factory/correction facts.

#### Scenario: Default zero paid policy
- **WHEN** есть сложный source адрес либо parameter conflict при default cap0
- **THEN** paid calls=0, queue сохраняет review/UNKNOWN, бесплатное локальное сличение продолжается

#### Scenario: Deduplicated quota boundary
- **WHEN** два worker одновременно обрабатывают один house variant для трёх лифтов при cap1
- **THEN** резервируется и выполняется максимум один request; каждый full entrance сохранён отдельно, spend не превышает cap

#### Scenario: Unknown outcome after sending
- **WHEN** request зарезервирован, отправка началась и worker упал либо истёк timeout до receipt
- **THEN** request учитывается как potentially spent и не отправляется повторно обычным retry; budget/unknown outcome сохраняются после recovery

#### Scenario: Same house and changed equipment
- **WHEN** меняются только factory number, параметры, dictionary или order lifecycle, а house evidence неизменно
- **THEN** новый local match обновляет queue/candidates, paid house cache переиспользуется и запрос не возникает

### Requirement: Alias membership and correction invalidation

Система SHALL связывать alias preview с hash полного affected set и каждой source identity/address hash/revision, catalog/scope revision. Execute при изменении membership/любого bound input отвергается input_changed, не расширяет alias молча. Revoke/replace также проверяет current source/correction revision. Новые FM/source parameter/dictionary/order lifecycle/unit/number/correction/alias/catalog/scope revisions инвалидируют dependent publications и запускают local rematch; неизменный house cache сохраняется. Tombstone/source disappearance не считается устранением расхождения и сохраняет source_changed/UNKNOWN.

#### Scenario: Alias set changes after preview
- **WHEN** между preview alias и execute появилась новая подходящая source row либо изменился адрес существующей
- **THEN** execute возвращает input_changed без correction/alias facts; требуется новый preview affected set

#### Scenario: Both systems change during reconciliation
- **WHEN** FM revision и source parameters изменились после предыдущего совпадения
- **THEN** прежняя publication invalid, queue использует новую пару revisions; при исчезновении source строка остаётся source_changed/UNKNOWN, не matched

#### Scenario: Exact house is not complete equipment scope
- **WHEN** local_exact подтверждает дом, но source snapshot incomplete
- **THEN** qualified_unique не публикуется независимо от одного видимого подходящего лифта

### Requirement: Preserve established address schema before reconciliation storage

По отдельному разрешению владельца14.12 система SHALL сохранить значение migration44 как существующую AddressRegisterImport schema из0809c920, включить её совместимую семитабличную family после43 и только затем добавить reconciliation migration45. Existing44 DDL/rows/claims/attempts/cache versions/identities/receipts/chunks и AUTO_INCREMENT сохраняются; нельзя назначать44 ERP-таблицам либо переносить весь импортный интерфейс как скрытую зависимость. Migration проверяет существующие таблицы до создания недостающих siblings; drift блокирует обновление без repair/частичных изменений. Повтор совместимой migration идемпотентен. Readiness read-only проверяет текущую схему; backup inventory включает обе families и counters. Старые facts и исходный factory/address mirror не переписываются.

#### Scenario: Populated43 upgrades through compatible44
- **WHEN** каноническая migration выполняется над заполненной43 со старыми процессными фактами и sequence gaps
- **THEN**44 добавляет ровно существующую address family,43 rows/DDL/counters неизменны, повтор не создаёт дубликатов

#### Scenario: Existing44 is preserved before45
- **WHEN** адресные таблицы44 уже существуют в совместимой форме с сохранёнными import/cache facts
- **THEN** проверка совместимости их принимает без recreate/reinterpretation;45 добавляет свои таблицы отдельно и не меняет44 rows/history/counters

#### Scenario: Partial or incompatible address family
- **WHEN** часть44 отсутствует, а оставшиеся совместимы либо одна имеет нарушенную uniqueness/check/FK/collation
- **THEN** совместимая partial family дополняется; при любом drift отказ происходит до создания siblings/45, существующие таблицы и факты неизменны


### Requirement: Reconciliation45 preserves recoverable evidence

Схема45 SHALL расширять совместимую44 десятью таблицами D15 и включать их в canonical migration, readiness и backup/restore. На fresh/upgrade/replay сохраняются все прежние rows, DDL, receipts и next IDs. Перед созданием отсутствующих таблиц проверяются все имеющиеся siblings; несовместимость не вызывает repair или частичное создание. Readiness SHALL быть read-only. Source publication, corrections, receipts, pending rematch, cache, approved quotas и unknown paid attempts остаются recoverable; восстановление меняет publication epoch, не стирая историю.

#### Scenario: Interrupted migration resumes
- **WHEN** после compatible44 создан только допустимый префикс новых таблиц45
- **THEN** повторная migration создаёт только недостающие таблицы и сохраняет existing rows/DDL; incompatible sibling отвергается до любого CREATE

#### Scenario: Default access remains denied
- **WHEN** зарегистрирована отдельная роль erp_factory_reconciler с permission erp.factory_number.reconcile
- **THEN** ни один пользователь не получает её автоматически; objects.read и право исправления FM проверяются отдельно, existing broad roles не расширяются

#### Scenario: Restored unknown paid attempt is not retried
- **WHEN** backup содержит quota reservation и paid attempt unknown
- **THEN** restore сохраняет их вместе с cache/history/receipts, автоматический повтор и возврат quota не происходят; publication epoch требует нового rematch


### Requirement: Prefer the full entrance and propose missing numbers
Система SHALL при наличии точного полного подъезда показывать для основного сличения его строки1С и строки с неизвестным отношением лифт/подъезд. Явно другие подъезды дома SHALL быть доступны отдельно и не создавать ложную неоднозначность. Неразличимые единицы того же подъезда остаются неоднозначными. Отсутствие точного подъезда не разрешает выдавать соседний подъезд за совпадение.

В диагностическом preview null, пустая строка и0 в FM SHALL означать незаполненный заводской номер. Единственная строка с точным подъездом и валидным номером1С SHALL показываться как кандидат для заполнения, с сохранением предупреждений о характеристиках; это не автоматическое разрешение записи. Заполненное значение SHALL сохраняться; сравнение его отличия от номера1С не входит в эту очередь получения номеров.

#### Scenario: В доме известны только другие подъезды
- **WHEN** для полного подъезда ФМ нет ни точных, ни неопределённых строк, но в доме есть другие подъезды
- **THEN** результат — `entrance_conflict` без сравнения чужих характеристик; соседние строки доступны отдельно на сохранённой странице, без копирования в каждый результат

#### Scenario: Entrance 1 versus 1a
- **WHEN** у FM подъезд1, заводской номер0, а в1С присутствуют строки подъездов1 и1а
- **THEN** основная строка — подъезд1, его номер показан кандидатом для заполнения;1а доступен отдельно

#### Scenario: Already filled exact entrance
- **WHEN** у FM подъезд4а с заполненным номером, а1С содержит4а и другие подъезды этого дома
- **THEN** основная строка —4а; поле помечено «Уже заполнено в FM», замена не предлагается


### Requirement: Deterministic retained address preparation
Подготовка адресов SHALL выполняться алгоритмом безLLM и платного провайдера: текущие effective FM facts, native house binding и сохранённые компоненты имеют явный provenance; изменённый адрес не наследует stale binding. Сохранённый ФИАС не теряется при нераспознанном коротком тексте. Повторный запуск над теми же данными детерминирован, каталог имеет стабильный content hash.

#### Scenario: ERP delivery house evidence
- **WHEN** номер и исходная адресная строка survey/order совпадают, JSON.value адреса заказа согласован, houseId однозначен, заказ не удалён
- **THEN** алгоритм сохраняет привязанное к snapshot/address hash evidence дома с order IDs/payload hashes и использует его для поиска среди известных FM house_fias_id
- **AND** доказательство дома не заменяет проверку полного подъезда, оборудования и разрешения записи номера

#### Scenario: Conflicting house references
- **WHEN** ФИАС из1С противоречит найденному по тексту домуFM
- **THEN** текстовая пара остаётся видимой с конфликтом дома, автоматическая квалификация и предложение заполнения не выдаются

#### Scenario: Autonomous repeated refresh
- **WHEN** runtime вызывает refresh/rematch повторно
- **THEN** читаются текущие FM facts, используется сохранённое source evidence, новая revision публикуется append-only; прежние snapshots и номераFM не изменяются; LLM и DaData не вызываются

### Requirement: Проверка уже заполненных номеров

Отдельная вкладка «Расхождения» SHALL показывать по одной строке на требующий проверки заполненный номер объекта, не выдавая недостаток данных за доказанную ошибку. Строки и счётчики по причинам сохраняются при публикации. Чтение вкладки требует права сличения, поддерживает поиск, фильтры и страницы и не изменяет номера.

#### Scenario: Возможная перестановка
- **WHEN** у двух объектов одного дома номера взаимно указывают на чужой полный подъезд, у каждого номера единственный владелец и единственный подтверждённый лист, а в каждом подъезде ровно один точный кандидат без конкурентов
- **THEN** оба объекта видны первыми с обоими номерами и ссылкой на парную карточку, даже если поиск оставил одну строку
- **AND** одностороннее расхождение подъезда не помечается как перестановка

#### Scenario: Различие и отсутствие сведений
- **WHEN** характеристики обоих источников известны и различаются
- **THEN** вкладка показывает значения ФМ и 1С для проверяемого номера, а не для соседнего кандидата
- **AND** при отсутствии данных без установленного различия строка попадает в отдельную категорию, как и отсутствующий в снимке номер

### Requirement: Saved pages and daily notifications

Система SHALL читать административные страницы из сохранённой SQL-проекции, с server-side filtering/pagination, без matcher/source I/O на GET. Daily scope SHALL включать все пустые номера ФКР Москвы;0 считается пустым, отсутствие даты не исключает объект. Уведомления SHALL направляться только владельцу и дедуплицироваться по semantic fingerprint, с новой generation после разрешения и повторения проблемы.

#### Scenario: Repeat unchanged source
- **WHEN** новый successful fetch имеет прежний source/FM/catalog/correction fingerprint
- **THEN** сохранённые results переиспользуются, updated fetch time виден, новых назначений и писем нет

#### Scenario: Source failure after prior success
- **WHEN** новая загрузка обрезана или недоступна
- **THEN** прежние results сохраняются, ошибка видна и дедуплицированно уведомляется; прежние object problems не считаются разрешёнными
