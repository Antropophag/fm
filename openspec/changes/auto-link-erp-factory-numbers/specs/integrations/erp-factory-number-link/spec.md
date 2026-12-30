## Исторический scope — 14.12.2026 (остановки обязательны с v7)

Решения владельца: ежедневное заполнение **всех** пустых номеров ФКР Москвы, включая объекты без даты старта; год старта — только фильтр. Обязательны совпадающие грузоподъёмность и скорость; остановки проверяются, когда указаны в FM, этажность их не заменяет. DaData/LLM исключены полностью. Работа и выкладка на существующий dev разрешены; production fm.shlz.ru запрещён. Gate1–5, harness admission, CI/PR/review ceremony отменены как блокирующий процесс; необходимые focused checks и сохранность истории обязательны. UNKNOWN characteristics/source identity не дают права на запись.

## Purpose

Обеспечить доказательное автоматическое заполнение заводского номера объекта монтажа из ЕРП, чтобы подключать данные оборудования и документы без массового ручного ввода и без риска незаметной привязки к другому лифту.

Простыми словами: система получает кандидатов от отдельно квалифицированного nightly-каталога; заполняет только пустой номер, когда связь подтверждается однозначно; остальные случаи показывает с причиной. Идентификатор контракта: `ERP-FACTORY-NUMBER-LINK-001`. Примеры ниже вымышлены и задают ожидаемое поведение независимо от реализации. Доказанные факты источников и технические prerequisites описаны в research/design; ни один UNKNOWN не считается разрешением записи.

## ADDED Requirements

### Requirement: Conservative eligibility for initial assignment

ФМ2 SHALL использовать только ФМ2 и 1С. До отбора по грузоподъёмности, скорости и остановкам учитываются все карточки и активные квалифицированные заказы того же дома и полного подъезда. Назначение требует одинакового количества, взаимной однозначности, согласованных адресов опросного листа и заказа (не учитывается начальный индекс) и свободного номера. Неизвестная альтернатива не исключается по дате или занятости. Существующие связи не заменяются.

#### Scenario: Два разных лифта одного подъезда
- **WHEN** двум карточкам соответствуют два различимых заказа
- **THEN** возможно два назначения, но при отсутствии одного заказа ни одно не выполняется

#### Scenario: Приёмка до монтажа
- **WHEN** акт предшествует фактическому началу (при его отсутствии — плановому) более чем на 90 календарных дней либо при наличии акта нет даты начала
- **THEN** нужна ручная проверка; ровно 90 дней или отсутствие акта само по себе не мешает назначению

#### Scenario: Противоречие внутри 1С
- **WHEN** адрес заказа отличается от адреса опросного листа либо старый снимок не содержит данных заказа
- **THEN** совпадение характеристик не разрешает автопривязку

### Requirement: Consume qualified candidate publication

Система SHALL принимать только действующее `qualified_unique` evidence от контракта ERP-FACTORY-NUMBER-CANDIDATES-001, с полной source qualification, policy-v2, dictionary/house authority и immutable publication. Наличие candidate ID само по себе не authority. Перед записью повторно проверяются expiry, текущие версии и конкурентные изменения FM/ownership. Неполные/неизвестные источники, evidence от другой версии политики, одинаковые лифты или candidate без подтверждённой unit identity дают `candidate_not_ready` без binding facts. Link change не реализует source extraction, address provider или matcher; это зависимость отдельной поставки.

#### Scenario: Candidate comes from obsolete policy
- **WHEN** current policy версия изменилась после подготовки candidate
- **THEN** assignment возвращает `candidate_not_ready`, требуется новое evidence

### Requirement: Fill empty and preserve manual intent

Система SHALL автоматически заполнять только отсутствие номера без ручного запрета/явного manual-null override. Валидный существующий номер сохраняется; его расхождение выдаёт `existing_link_conflict`, не автозамену. Явное обнуление пользователем и manual hold запрещают повторное заполнение до отдельного явного разрешения. Legacy sentinel `0` считается отсутствием только по объявленной версии import-policy с provenance, не по общему numeric cast. Остальные строковые номера, суффиксы и ведущие нули сохраняются.

#### Scenario: Existing or deliberately cleared number
- **WHEN** ночной run предлагает другой номер для заполненного объекта либо видит явный manual-null override
- **THEN** номер не меняется; результат соответственно `existing_link_conflict` или `manual_hold`

### Requirement: Authorized atomic assignment and provenance

Система SHALL изменять factory binding через единый публичный application seam. System initial-fill доступен только доверенной внутренней job authority с разрешённым режимом; HTTP-ввод не может выдавать себя за system. Ручной путь сохраняет действующий RBAC и общие guards factory identity. Успех атомарно фиксирует effective номер, reservation, revision, request outcome, append-only evidence и честного actor kind. История содержит старое/новое значение, источник/версии/политику/решение и время; фиктивный пользователь не подменяет system actor. Отказ не создаёт binding/effective facts; операционный журнал причин допустим отдельно.

#### Scenario: Unauthorized caller
- **WHEN** произвольный HTTP caller или job без нужной authority вызывает initial-fill
- **THEN** результат `authorization_denied`, binding/effective history не меняется

#### Scenario: Evidence preserved on success
- **WHEN** авторизованная команда подтверждает готовую пару на пустом объекте
- **THEN** все consumers видят один effective номер, history показывает автоматическое назначение и воспроизводимый evidence ID; исходный import и прежняя история неизменны

### Requirement: Replay concurrency and input revisions

Система SHALL повторно проверять в assignment-транзакции expected details revision, raw/import fingerprint, действующий номер/hold, policy/source snapshot validity и глобальную reservation. Полный fingerprint включает actor/mode/object/evidence/версии. Replay того же request возвращает исходный outcome без новых событий; изменённый payload под тем же request даёт `request_id_conflict`. Гонка двух jobs, ручного ввода, обнуления или import допускает не более одного согласованного победителя. Изменение адреса/подъезда/параметров после matching даёт `input_changed`, stale evidence не применяется. Deadlock retry использует тот же request, storage failure откатывает все части записи.

#### Scenario: Operator wins the race
- **WHEN** после построения решения оператор сохраняет свой номер или меняет подъезд
- **THEN** job получает `input_changed`/`already_linked`, не перезаписывает решение оператора и не создаёт вторую reservation

### Requirement: Integration identity consistency

Система SHALL активировать существующие ERP и document consumers через то же effective значение после commit. Сведения оборудования должны подтверждать текущую identity/revision номера; payload от прежнего binding или старого job не показывается как актуальный. Смена/очистка номера ручным путём инвалидирует current association прежних сведений без удаления истории. Обновление downstream durable и идемпотентно; недоступность ERP/Bitrix после commit не откатывает назначение, а показывает отсутствие свежих данных. Исторические документы, расчёты и выплаты не переписываются.

#### Scenario: Old equipment job finishes late
- **WHEN** equipment job начал читать номер A, оператор установил B, затем job A пытается записать даты
- **THEN** даты A не становятся current фактами B; история A сохраняется, для B ожидается новый refresh

### Requirement: Nightly bounded recovery

Система SHALL поддерживать конфигурируемый ежедневный слот в Europe/Moscow (default 02:02), один активный run на scope, durable slot identity, resume/checkpoints и bounded retry. Пропущенные слоты сворачиваются в один актуальный run; нет параллельного массового догоняющего исполнения. Remote reads/нормализация выполняются вне object transactions. Повторный запуск и падение после commit до acknowledge не дублируют назначения. Частично подготовленный снимок не публикуется. При недоступности зависимостей сервис ручной работы остаётся доступен, run честно сообщает blocked/failed.

#### Scenario: Crash after assignment commit
- **WHEN** worker падает после commit номера, но до acknowledge job
- **THEN** повтор возвращает сохранённый результат без второго history event и продолжает оставшиеся решения

### Requirement: Shadow rollout and non-destructive recovery

Система SHALL начинать с `shadow`: такие же решения/evidence без изменения factory values, reservations действующих назначений и downstream identity. `auto_fill_empty` включается отдельно только после квалификации зависимостей, независимой проверки размеченного benchmark и необходимых точечных проверок на dev. Снятие режима немедленно прекращает новые автоматические записи, сохраняя уже принятые факты. Backup/restore сохраняет snapshots, revisions, reservations, holds и history; восстановление не переигрывает старые решения как новые. Runtime не выполняет DDL; rollback данных — компенсирующее действие с авторством, не удаление истории.

#### Scenario: Shadow with qualified unique pair
- **WHEN** все данные подтверждают пару, но mode=shadow
- **THEN** результат `would_assign` с evidence, effective номер/история назначения и downstream связь неизменны

### Requirement: No silent unassignment on source disappearance

Система SHALL сохранять ранее принятый номер при исчезновении/отмене заказа в последующем снимке, помечать link как требующий проверки и не предъявлять новые source facts как проверенные для него. Это не разрешает дальнейшее использование отменённого кандидата для нового назначения. Автоматическая отмена/замена существующей связи вне initial-fill scope.

#### Scenario: Order disappears next night
- **WHEN** ранее связанный ERP-заказ исчез из полного нового снимка
- **THEN** номер и его история сохраняются, возникает `linked_source_changed`, автоматического переноса на соседний заказ нет
### Requirement: Canonical identity and writer census

Система SHALL сохранять identity policy-v2 из candidate contract: source namespace+unit UUID и exact ASCII factory-number key с документированным удалением только правого U+0020 padding; ведущие нули/год значимы. Известные human/import значения не переписываются нормализацией. Auto-write разрешён только после полного writer/reservation census для целевого контура: каждый writer routed через общий transition/lock/version protocol либо доказан retired/immutable, иначе весь auto scope в этом контуре блокируется `writer_not_qualified`. Нельзя молча пропустить writer или объявить его объекты безопасными по отсутствию недавних изменений. Снятие блокировки требует новой versioned census attestation после deployment/config changes.

#### Scenario: Duplicate existing identity at reservation seed
- **WHEN** два current объекта используют один и тот же номер либо один unit UUID представлен двумя номерами
- **THEN** оба остаются неизменными, census фиксирует quarantine и запрещает auto до разрешения конфликта

#### Scenario: Bare import races with assignment
- **WHEN** квалифицированный import меняет source address/entrance/number после построения candidate
- **THEN** общий object lock и fingerprint/revision не допускают применения старого evidence; импорт и assignment не могут независимо победить

#### Scenario: Unknown writer on target contour
- **WHEN** обнаружен активный maintenance writer вне census или он не участвует в guard protocol
- **THEN** новые auto назначения заблокированы целиком в этом scope до новой квалификации, существующие номера сохранены

### Requirement: Address corrections invalidate candidate lineage

Система SHALL повторно проверять source address hash, target catalog revision и current correction/alias revision перед assignment. Ручное исправление адреса даёт только house/entrance evidence по candidate policy-v2; оно не является выбором factory number, подтверждением параметров или обходом possible competitors. Появление/отмена correction либо расхождение характеристик после publication требует rematch; прежний candidate непригоден. Factory-number-only update источника использует прежний valid house cache, но новую unit/order publication.

#### Scenario: Correction changes after preview
- **WHEN** после публикации кандидата оператор исправил дом/подъезд или source1С изменил исходный адрес
- **THEN** старый candidate не применяется, `input_changed` без binding facts, требуется новый local match

#### Scenario: Address corrected but equipment conflicts
- **WHEN** дом подтверждён current correction, но FM и1С расходятся по обязательной характеристике либо оборудование неразличимо
- **THEN** номер не назначается, объект остаётся в приоритетной административной очереди сличения с обоими значениями и причиной
