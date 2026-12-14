# Итог dev-поставки14.12.2026

Автоматически заполнено **448** ранее пустых заводских номеров. Существующие номера и остальные поля сохранены;448 system events, повторный запуск —0новых назначений. Итоговая projection revision7. Созданы2коалесцированные задачи обновления ERP equipment facts и Bitrix documents.

Runtime image `fmonitor2-runtime:erp-daily-20261214-06562c9981d7`, image ID `sha256:33052fb727b00a00be656af0f5db8326306430152e9dc8c6d888cb6e1d1f3b83`. Все источники, evidence и проверки — private runtime-completion-20261214; производственные данные fm.shlz.ru не менялись.

Владелец отдельно поручил самостоятельно составить справочник. Получены4capacity,2speed и9physical-stops mappings. Основания: exact retained pairs,12ранее подтверждённых FM errors и32совпавших по дому/подъезду текущих prefilled FM anchors;1house-conflicting anchor исключён. Floors не использованы как stops; неизвестные/слабые refs остаются UNKNOWN. Runtime не обучается на собственных автоматических назначениях.

Новая unit identity — точная отдельная строка заказа с quantity1; для нового назначения требуются posted/nondeleted order, допустимый активный статус и текущий/будущий производственный либо отгрузочный план по московской дате. Исторический заказ не назначается новому объекту только по адресу. Неразобранные адреса без привязки дома остаются отдельной очередью; неизвестные конкуренты внутри того же дома блокируют неоднозначную пару.

Чистая проверка на реальных данных и shadow через application seam дали448would_assign без изменений FM. Затем применены те же448с актуальными CAS/uniqueness checks.2495номеров остались пустыми и доступны с причинами в административной очереди.

---

# ERP factory runtime — продолжение14.12.2026

## Scope и решения владельца

Ежедневный охват — все пустые заводские номера ФКР Москвы, включая объекты без даты старта. Capacity/speed обязательны; stops проверяется при наличии в FM, floors не заменяет stops.0 означает пустое значение. DaData и LLM исключены. Production fm.shlz.ru не меняется.

Gate1–5, harness admission, CI/PR/review ceremony отменены владельцем как блокирующий процесс для dev. Выполнены необходимые focused checks, реальные проверки источника и независимый просмотр изменений; отменённые gates не объявлены GREEN. Полный локальный make test/verify не запускался.

## Реализация

- Source: bounded streaming через существующий SQL Server connection; все пронумерованные survey без фильтра года; полный exact count и fail-closed на обрезанном/изменяющемся наборе. Явно немосковские адреса и неподдержанные номера исключаются из declared diagnostic scope с отдельными счётчиками. Исходные flags/refs сохраняются.
- Daily: existing durable Jobs queue,02:00 Europe/Moscow, один scope lock, coalescing rematch, стабильная публикация и отдельные attempt IDs. Recovery after commit before ack и failed cache isolation проверены.
- Cache: semantic fingerprint текущих source/FM/catalog/dictionary/corrections; неизменный набор не пересчитывается. Отдельный parser-version/raw-address syntax cache переиспользует неизменные адреса при новых заказах; house authority и competitor graph не кэшируются вслепую.
- Assignment: единый effective номер, blank-only, manual-null hold, текущие FM address/registration/entrance/technical fingerprint и details revision, publication freshness, global uniqueness, truthful system actor, append-only receipts/history. Заполненные значения и source import mirror не перезаписываются.
- Consumers: effective-number lineage защищает equipment current facts после manual/auto change и от позднего ответа старого номера; история сохраняется.
- Email: только явно настроенный owner email, durable outbox, semantic dedup, повтор после разрешения/рецидива. Ошибка источника не закрывает прежние object problems. Письмо содержит русские причины, адреса и ссылки; первые50 проблем и полная очередь вFM.
- UI: SQL projection создаётся атомарно с publication; GET/houses/scopes не запускают matcher. Поиск, status/reason/program/planned-start/number filters;25/50/100, верхняя и нижняя пагинация. Daily source freshness отделена от времени projection и source authority.
- Schema46: additive projection/daily/notification/link owners, runtime readiness и recovery inventory. Schema44/address/offline assembly и45 сохранены. Исторические paid tables45 не используются runtime.

## Проверки

Синтетические focused проверки: saved SQL pages/RBAC/literal search, source adapter truncation, parser cache reuse/version, blank assignment/replay/expiry/address race, manual-null/duplicate/competing publications, late equipment lineage, notification dedup/recurrence/rollback, daily recovery, schema/recovery inventory+replay, FM edit invalidation, address correction, preview safety, HTTP и browser regression.

Read-only source smoke на dev:118596 numbered surveys scanned,41457 linked orders scanned,47905 Moscow/unknown strict-number surveys retained,12005 orders retained,241 models;17498 unsupported numbers и53193 explicitly outside Moscow excluded. После streaming optimization peak147324928bytes,106.683s. Это доказательство transport/declared scan, не semantic qualification.

HTTP baseline прежней версии: главная1.689s, поиск1.794s, page2 1.740s. Authenticated requests к реальному dev; временная сессия удалена.

## Границы автоматического заполнения

Автоматически назначаются только квалифицированные взаимно однозначные пары. Неизвестные refs, слабые наблюдения, исторические/неподтверждённые заказы, расхождения и одинаковое оборудование остаются в очереди; существующий номер не заменяется. Owner-authorized self-built dictionary и primary order-line evidence заменили прежнюю зависимость от отсутствующего готового BI dictionary.

## Сохранность и авторство

Исходный WIP сохранён вне Git в `~/.local/share/fmonitor-2/erp-factory-number-research-20261209/resume-20261214-192739` (127файлов, diff/index/status/archive/SHA256 manifest). Root — решения/specs/SQL projection/UI integration/tests/deploy; sol/low исполнители — source/daily, assignment/lineage, notifications/cache и независимый просмотр. Работа только в dedicated worktree; navigation read-only. Коммиты/push/PR/merge не выполнялись.

Private delivery evidence: `~/.local/share/fmonitor-2/erp-factory-number-research-20261209/runtime-completion-20261214/`. Три private home-compatible overlay файла сохраняют shared mutation/import capabilities, отсутствующие в dedicated baseline. Они проходят lint и focused link safety через auto_prepend; целевые home поля/provenance не удаляются.

## Dev delivery

Выкладка46 выполнена:138таблиц,129 predecessor tables побайтно по старым колонкам сохранены; replay migration applied=false. Image после cachefix `fmonitor2-runtime:erp-daily-20261214-ed0a3e44b99d`, id `sha256:287bb05897fdfa58c87b9f230e7abd252274a63342c15bd6d2c6575e04868c0b`.

Первый daily run действительно опубликовал свежий source, но full source cache JSON превысил max_allowed_packet16MiB. Сбой исправлен компактной ссылкой на immutable publication; восстановление не повторило publication. Job5721 completed наattempt3; source observed2026-12-14T17:00:03.339689Z, revision4, email intent15 delivered только владельцу. Auto links0 на этом диагностическом источнике. Paid attempts0.

Authenticated dev smoke: bare URL200/0.516s; поиск0.292s;page2 0.385s;startYear2026 0.244s/309объектов;number=empty0.222s/2943;pageSize100 0.306s/100строк;source0.242s. Page1/page2 не пересекаются; верхняя/нижняя пагинация. Все4services healthy. Следующий этап по новой команде владельца — self-built dictionary и primary order-line identity, затем проверка автоматического заполнения. Backup перед новым slice: `release-20261214/backup-runtime46/database.sql`,399668492bytes, плюс inputs/overlay/deployment snapshot. Применяется только migration46 через narrow owner; historical14 и полный migration catalogue не запускаются.

## Финальный readback

Authenticated HTTPS: status=assigned возвращает448, number=empty2495, startYear2026 309; pageSize100 возвращает100строк, соседние страницы не пересекаются. Source queue47905. Основная страница0.430s; остальные проверки0.199–1.113s. Все4services healthy; readiness ok. Email15 delivered, второе сводное уведомление16 на момент readback pending в durable outbox. Производственные данные не изменялись.
