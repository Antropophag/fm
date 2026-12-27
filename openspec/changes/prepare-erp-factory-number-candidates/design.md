## Актуальный scope — 14.12.2026, продолжение runtime

Решения владельца: ежедневное заполнение **всех** пустых номеров ФКР Москвы, включая объекты без даты старта; год старта — только фильтр. Обязательны совпадающие грузоподъёмность и скорость; остановки проверяются, когда указаны в FM, этажность их не заменяет. DaData/LLM исключены полностью. Работа и выкладка на существующий dev разрешены; production fm.shlz.ru запрещён. Gate1–5, harness admission, CI/PR/review ceremony отменены как блокирующий процесс; необходимые focused checks и сохранность истории обязательны. UNKNOWN characteristics/source identity не дают права на запись.

## Context

Существующий runtime сохраняет schema44/address/offline assembly и schema45 snapshots/corrections. Этот этап завершает ежедневную обработку и быстрый административный read model. Исходные исследования остаются в docs/operations/erp-factory-number-research-20261209.md; первичные выгрузки и секреты вне Git.

## Goals / Non-Goals

Goals: свежий bounded read-only каталог, сохранённое детерминированное сличение, local corrections, ежедневные jobs, быстрые страницы и уведомления владельцу. Non-goals: изменение1С, массовая замена занятых номеров, платные/LLM fallback, production rollout. Назначение принадлежит FactoryNumberLinkApplication из соседнего change.

## Decisions

### Source and authority

NativeErpFactoryNumberCatalogSource использует существующий SQL Server transport с read-only intent, timeout, жёстким верхним пределом и проверкой counts до/после. Дата производства и суффикс номера не используются как фильтр. Начиная с версии v6 выбираем номера по дате документа опросного листа с 01.01.2024 включительно и добавляем действующие номера ФМ без ограничения даты. Для каждого номера запрашиваем всю группу документов, включая старые дубликаты. Исторический лист без привязки участвует только в проверке уникальности. Договор не ограничивает выборку. Частичная/обрезанная выгрузка не публикуется. Исчезновение/изменение строк видно в следующем полном снимке. Завершение SQL scan само по себе не подтверждает ETL freshness и unit/order semantics.

Справочник capacity/speed/stops должен иметь первичное основание расшифровки. Владелец14.12 поручил самостоятельно составить справочник. Допустима воспроизводимая расшифровка по exact retained known-number anchors с counts/provenance и проверенными исключениями12 прежних ошибок FM. Сырые majority guesses без такого основания не становятся authority. Explicit stops anchors берутся только из отдельного поля FM и не включают собственные auto assignments. Неизвестные refs, unit identity, lifecycle и completeness semantics остаются UNKNOWN. Диагностический снимок может быть свежим и полным по SQL scan, но qualified=false; номера по нему не записываются.

### Local deterministic resolution

Сопоставление опирается на сохранённые house_fias_id и структурные компоненты FM; source address_ref не считается государственным ФИАС. Полный подъезд сохраняет буквы:1,1а,1б,1л,1п различны. При точном подъезде прочие явно заданные подъезды доступны отдельно; неизвестный лифт/подъезд остаётся потенциальным конкурентом. Ошибка/противоречие text и house evidence требует сличения.

Переиспользуется current FM binding, retained references и непротиворечивый houseId из JSON адреса доставки1С при exact number/address tuple. Это доказывает дом, не оборудование. Ручная correction/alias сохраняет original, reason, actor, source hash, catalog revision, receipts и историю; сохраняются RBAC/CSRF/CAS и исходные права FM editing.

Для qualified_unique нужны capacity+speed, stops при явном наличии в FM, известная единица действующего заказа, отсутствие конфликтов и взаимно однозначный competitor graph. Floors не заменяет stops.0/null/пустая строка FM означают отсутствие номера. Уже заполненные значения остаются неизменными.

### Durable daily work and caching

Existing Jobs queue запускает один daily slot в 02:02 Europe/Moscow; пропущенное время сворачивается в текущую обработку. Отдельная scope lock исключает параллельные run; job replay не повторяет публикацию/назначения/письмо. Source I/O выполняется вне object transactions. После FM или address correction scheduler подбирает pending rematch.

Matching fingerprint включает source content, current FM inputs, house catalog, dictionary, policy и correction revisions. Если fingerprint прежний, match/result projection переиспользуются; successful source fetch time обновляется отдельно. Новые заказы, изменения исходного адреса, FM данных или каталогов запускают пересчёт. Старый снимок нельзя выдавать за свежую выгрузку. Ошибка сохраняет прежний published head и диагностируется.

### Saved SQL projection

FactoryNumberCandidatePublicationApplication и MariaDbFactoryNumberReconciliationStore публикуют snapshots/results и SQL-проекцию атомарно. Schema46 добавляет meta, object/source rows и houses. GET читает только готовые строки через WHERE/ORDER/LIMIT, lightweight counts и отдельный bounded house lookup; GET не вызывает matching или remote I/O.

Поиск по адресу/полному подъезду/регномеру/номеру; фильтры status, reason, program, planned start, number empty/filled. Отсутствие даты не исключает объект из daily. SQL wildcard в поиске трактуется буквально. Статусы имеют цвет и текст: требует сличения, недостаточно данных, не найдено, готов к заполнению, заполнен ранее, заполнен автоматически. Проблемы сверху; заметная пагинация сверху/снизу,25/50/100. Дата последнего успешного fetch отделена от даты сличения; pending/error сохраняют truthful status.

### Notifications

Получатель — только явно настроенный email владельца из существующего FM account. Complete run сравнивает полный набор текущих проблем с durable fingerprints; новые/изменившиеся состояния дают одно сводное outbox письмо. Повтор неизменного не отправляет письмо. Решение и повторное возникновение проблемы создают новую generation. Source failure не разрешает прежние object problems; ошибка доставки не откатывает назначение. Outbox/worker retries сохраняют идемпотентность. Никаких писем операторам1С.

### Schema and delivery

Forward-only schema46 составлена из projection/daily/notification/link owners, сохраняет44/45 и историю. Исторические paid tables45 сохраняются исключительно для совместимости; исполняемого paid path нет. Readiness и recovery inventory обновляются. Dev обновляется узким overlay поверх реально работающей home assembly с backup; полный migration catalogue не запускается из-за исторического gap14. Production запрещён. Точечные synthetic regressions, preservation checks и authenticated HTTP/browser smoke — текущая проверка; отменённые gates не объявляются GREEN.

### Сличение v6

Индекс строится по дому и полному подъезду. Строки с неопределённым подъездом внутри дома конкурируют с точными. Если в ФМ подъезд неизвестен, ни одна строка дома не считается точной. При отсутствии адреса сначала проверяются сохранённая правка и подтверждённый дом из заказа; без них лист остаётся в источнике, но не становится кандидатом. Соседние подъезды хранятся один раз на дом в закрытой проекции `entrance` и читаются одним дополнительным запросом для домов текущей страницы. Исторические публикации читаются в прежнем формате.

Для уже заполненных номеров результат `existingNumberCheck` хранится отдельно от предложения. Смена статуса диагностики при следующей публикации может вызвать штатное уведомление владельцу. Для применения нового отбора нужен свежий ежедневный снимок, а не только локальный пересчёт старого.

### Matching policy v4

Неразобранные строки без доказательства конкретного дома остаются отдельной source queue. Они не создают произвольные связи со всеми объектами Москвы. Possible competitors учитываются только в известных/доказанно возможных домах; неизвестный подъезд внутри известного дома продолжает блокировать однозначность. Явно неактивные/отменённые строки не становятся предложениями заполнения. Версия matching входит в fingerprint, manifest и проверку assignment.

Daily cache хранит компактную ссылку на exact immutable publication, а не второй монолитный JSON источника; это сохраняет packet bounds и восстанавливает run после commit-before-ack.
