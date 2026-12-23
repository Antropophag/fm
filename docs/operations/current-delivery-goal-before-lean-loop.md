# Подготовка оффлайн со старым worker —22.12.2026

Owner поручил быстрый PR → GitHub CI → merge → корпоративный GitLab production,
без повторного gate-цикла. Bounded fix OFFLINE-WORKER-COMPATIBILITY-001;
[контракт и маршрут](offline-worker-compatibility-20261222.md). Root regression/
implementation, focused local checks; одна независимая финальная проверка.
Очередь/фото/identity сохраняются, автоматического skipWaiting/очистки нет.

---

# Ошибка синхронизации при обновлении —21.12.2026

Owner сообщил блокировку всех чеклистов fm.shlz.ru сообщением о закрытии вкладок.
Контракт CHECKLIST-SYNC-UPDATE-001; [диагностика и маршрут](checklist-sync-update-20261221.md).
Root contract/tests, отдельный executor и независимый reviewer; владелец явно
разрешил Luna/low вместо sol/low. Сохранить pending данные и identity/compatibility
gates. Bounded local checks, full exact-source CI. Owner дополнительно разрешил
после зелёного CI merge PR342 и штатный GitLab deploy на fm.shlz.ru.

---

# Поставка фото64Мп /150 —21.12.2026

Владелец явно поручил merge PR340 и production deploy через корпоративный GitLab. Root выполняет интеграцию и штатный MR/pipeline с backup, проверкой exact source/images и health. Проверка физического телефона не является дополнительным гейтом. Разрешение на merge/deploy заменяет прежнюю planning-only границу ниже; архив оригиналов не переносить, импортированные фото и данные чеклистов не изменять. Конфликт с PR341 разрешается сохранением обеих записей; код обоих проверенных изменений сохраняется.

---

# Фото 64 Мп / 150 на раздел — issue339, 21.12.2026

Владелец поручил реализовать https://github.com/Antropophag/fm/issues/339 в отдельном delivery worktree. Контракт PHOTO-CAPACITY-001, compact correction существующей загрузки/галереи; root задаёт контракт и тесты, отдельный исполнитель и независимый reviewer используют **gpt-5.6-luna/low** по явному разрешению владельца вместо sol/low. До реализации — измерение ресурсов декодирования. Независимые reviews по planner; bounded local checks, full matrix только exact-source CI. Навигационный checkout read-only. Merge/deploy не запрошены. Оригиналы остаются локально, импортированные фото и данные чеклистов не изменяются. Подробности: [delivery record](photo-capacity-339.md).

---

# Актуальный заводской номер в стройконтроле —21.12.2026

Owner поручил перевести чтение на effective значение интеграции. Bounded READ fix: root regression/implementation, независимый Luna/low review разрешён владельцем. [Контракт и маршрут](construction-control-effective-number-20261221.md). Focused local + exact-source CI; merge/deploy не запрошены.

---

# ФИО автора расчёта ОТиЗ — 21.12.2026

Owner поручил короткое исправление и явно отменил дополнительные гейты/агентов: root regression/implementation, draft PR → зелёный CI → GitHub merge → GitLab production deploy. [Запись](otiz-author-name-20261221.md).

---

# Верстка пользователей и интеграций — 20.12.2026

Текущее поручение: исправить пагинацию/двойной скролл пользователей и структуру интеграций; убрать постоянный глобальный баннер обновления офлайн-компонента, сохранив contextual errors/readiness. Bounded PRESENTATION fix; [контракт и маршрут](users-integrations-layout-20261220.md). Root regression, separate executor; independent Gate3/final по planner. Dedicated worktree fmonitor-2-users-integrations-layout; focused local checks, full suite только CI; merge/deploy не запрошены.

---

# Параллельная поставка: восстановление адресов сличения —20.12.2026

Owner поручил исправить отсутствующие привязки домов, охватить аналогичные объекты и будущие импорты; даты производства/отгрузки не определяют актуальность сличения. Контракт ERP-ADDRESS-RECOVERY-001 + RECONCILIATION-LAYOUT-001 (контраст и одна вертикальная прокрутка); [delivery record](erp-address-recovery-20261220.md). Root specs/tests, отдельный sol low executor и independent planner-required reviews. Production repair через backup и штатную поставку, read-only источники, сохранение истории.

---

# Исправление таблицы расчёта ОТиЗ — 20.12.2026

Текущее поручение: убрать дублирующие кнопки решений под таблицей и исправить отступы пагинации. Bounded PRESENTATION fix, root regression/implementation, independent final review. [Контракт и запись](otiz-table-layout-20261220.md). Dedicated worktree fmonitor-2-otiz-calculation-table-layout; focused local checks, full suite только CI; merge/deploy не запрошены.

---

# Ускорение всего расчёта ОТиЗ одним PR — 20.12.2026

Владелец поручил подготовить все обоснованные ускорения в одном PR, с технически корректной работой с БД; затем добавил лоадер формирования расчёта в стилистике сайта. Контракт OTIZ-CALCULATION-PERFORMANCE-001; dedicated worktree fmonitor-2-otiz-batch-performance. Root спецификация/тесты/замеры, отдельные исполнители приложения, независимое ревью по planner. Формулы, история, допуск и replay сохраняются; Владелец последующим поручением разрешил довести PR до merge и выложить production через корпоративный GitLab. Bounded local checks, один exact-source CI. [Запись поставки](otiz-performance-20261220.md). Предыдущие цели ниже — история.

---

# Сопоставление чек-листов по регномеру — 19.12.2026

Владелец согласовал упрощение действующего почасового импорта. R6 в LEGACY-CHECKLIST-SYNC-001, change hourly-legacy-checklist. Root задаёт контракт и матрицу. Код и тесты раздельно sol low, независимое ревью по плану. Сохранить приоритет ФМ2 и действующую настройку production.

---

# Включение почасового импорта в production — 19.12.2026

Владелец поручил слить PR329, выложить через GitLab и включить синхронизацию. Для сохранения настройки при обновлениях дополняем hourly-legacy-checklist, LEGACY-CHECKLIST-SYNC-001 R5–R6. Root задаёт контракт и матрицу, sol low пишет тесты и реализацию раздельно, независимые ревью по плану. Секреты только вне Git.

---

# Почасовое заполнение из легаси — 18.12.2026

Владелец поручил довести hourly-legacy-checklist до готовности PR к слиянию. Контракт LEGACY-CHECKLIST-SYNC-001. Root определяет требования и матрицу тестов. По поручению владельца весь код, включая тесты, пишут отдельные gpt-6.2-sol low. Независимое ревью sol low по плану. Без слияния и включения в production.

---

# Последовательная интеграция PR315 и PR321 — 18.12.2026

Владелец поручил разрешить конфликты и последовательно слить PR315, затем PR321. Ранее в текущей сессии отменены проектные gate-циклы и ожидание длительного CI; сохраняем историю, данные и focused проверки затронутого поведения. Root выполняет интеграцию в изолированных worktrees. PR315 совмещает managed cache/session probe с актуальными русскими сообщениями, поиском и ERP assets. PR321 обновляется после merge315; production нормативы проверяются отдельно, без выдумывания значений. Предыдущие записи ниже — история.

---

# Текущая цель — managed field offline cache и UI

Owner28.11.2026 включил в тот же проход budget100МиБ/резерв200МиБ, все свои автоматически,7дней подмены (явно подтверждено), safe cleanup без потери pending. Контракт FIELD-CACHE-RETENTION-001; change `manage-field-offline-cache`. Root specs/tests; отдельный sol/low executor; независимые planner-required Gates3/final. Три UI-исправления прежнего поручения сохраняются. Только bounded local checks, full suite один exact-source CI. Merge/deploy не запрошены.

---

# Текущая цель — offline construction-control UI correction

Поручение28.11.2026: проверить без сети привычный стройконтроль, убрать кнопку документарного закрытия при сохранении15% пояснения, выровнять текст общих фото. Scope/authorship/acceptance: [delivery record](offline-construction-checklist-ui-20261128.md). Выделенный worktree `fmonitor-2-offline-construction-checklist-ui`; root tests/spec, sol/low executor, independent final review. Локально bounded checks; полный suite только CI. Merge/home deploy этим поручением не запрошены. Предыдущая цель сохранена ниже.

---

# Ошибка создания расчёта ОТиЗ — 18.12.2026

Текущее поручение: исправить SERVICE_UNAVAILABLE при «Новый расчёт» на fm.shlz.ru. Установлен лимит MariaDB SQL-пакета 16 МиБ, недостаточный для текущего снимка. Bounded operational/configuration fix: 64 МиБ без изменения финансовой логики и данных; [контракт и evidence](otiz-calculation-packet-20261218.md). Dedicated worktree `fmonitor-2-otiz-calculation-packet`. Root — контракт/тест; отдельный executor — configuration fix; независимое preliminary/Gate3 и final review; focused checks и draft PR с exact-source CI. Старые задачи ниже — история.

---

# Таймаут страницы ОТиЗ после загрузки — 18.12.2026

Контракт OTIZ-PORTFOLIO-TIMEOUT-001. Запрос /pilot/otiz возвращает 504; публичное чтение занимает 65 секунд из-за проверки JSON на каждый объект. Ускорить чтение без изменения финансовых данных и освободить сессию до SQL. Root пишет тесты и контракт, отдельный исполнитель меняет приложение, финальное ревью независимое. Поставка через GitHub draft PR/CI и корпоративный GitLab с согласованным ускоренным маршрутом; незавершённый CI не объявляется зелёным. После выкладки обязательна проверка страницы ОТиЗ с авторизацией.

---

# Коэффициент шахты с сеткой —17.12.2026

Контракт MESH-SHAFT-COEFFICIENT-001. Добавить mesh=1.25 без переименования существующего123/glass и без переписывания истории. Root tests/spec, отдельный executor двух каталогов, независимое финальное ревью. Owner разрешил GitHub draft PR + CI и параллельную поставку через корпоративный GitLab до завершения GitHub CI. Проверки, ревью, backup сохраняются; ожидание CI перед этой поставкой отменено явно.

---

# Исправление совместных15% за документы —17.12.2026

Owner требует маленькой правкой убрать отдельные10% заПТО и5% за декларацию: последние15% возникают только при обоих документах. Контракт DOCUMENTARY-PROGRESS-PAIR-001. Root tests/spec, separate executor production readers, independent final review; прежняя отмена проектной gate-серии сохраняется. Поставка GitHub draftPR → exact-head greenCI → merge → corporate GitLab MR/deploy. Сохранённые расчёты/выплаты не переписываем, schema неизменна.

---

# Исторические закрепления — 17.12.2026

Owner поручил подготовить и применить состав255 объектов по подписанным распоряжениям, включая уволенных без новых выплат им. Данные и точная операция проходят независимое ревью; перед записью нужен свежий проверенный backup. Для совместимого чтения исторического состава разрешена небольшая правка; owner отдельно требует draft GitHub PR → зелёный exact-head CI → merge → корпоративный GitLab MR/deploy. Прямая правка production-кода запрещена. Проектная gate-серия отменена, независимое ревью сохраняется. Контракт HISTORICAL-ASSIGNMENT-COMPOSITION-001. Root — контракт/тесты/операция; отдельный executor — production implementation; независимый reviewer не автор. Запись составов не открывает работы, не заполняет фактические даты/чек-листы/ПТО и не создаёт выплаты. Предыдущие цели ниже — история.

---

## Учёт существующей зависимости фабрики — 16.12.2026

Fast CI run49805660763 выявил смену fingerprint существующего вызова ProductionInstallationProcessFactory → MariaDbLegacyInstallationObject после добавления processPrefix. Ровно существующая запись084c944362d3a6fc заменена41f70ffa4a6e80ed: класс и направление зависимости прежние, число исключений не увеличено. Новый prefix проверен split-namespace интеграционными сценариями; архитектурные правила не ослабляются.

## Завершение PR321 — 16.12.2026

Owner поручил довести PR до зелёного CI без новых агентов/гейтов. Run49791156930: полный список16падений собран до исправлений. Root исправляет namespace договорного норматива (native process prefix отдельно от legacy), явные нормативы в happy-path fixtures, наблюдение PDF через Poppler, актуальные UI/asset contracts и native dependencies в Yii2 package. Fira Sans перенесён в deploy/dependencies/fonts и включён в dependency cache digest без встраивания app-кода в dependency image. Выполняются только конкретные упавшие проверки; полный local suite запрещён, затем exact-source GitHub CI.

## Исправление бланка Хритова — 16.12.2026

Owner отклонил самодельную PDF-вёрстку: нужны исходные колонтитулы, бланк, Fira Sans и разметка. Root заменяет TCPDF-вёрстку заполнением очищенных DOCX/XLSX источников и изолированной конвертацией LibreOffice с встраиваемым Fira Sans. Сборка сохраняет старые документы; новые PDF используют исходные формы. Dependencies runtime/test: LibreOffice Writer/Calc, Poppler, Fontconfig. Без дополнительных гейтов/агентов по owner override, тот же PR321 и локальный стенд.

## Исправление открытия ФН7 — 16.12.2026

Локальный объект1443: оригинал сохранён, открытие отклонено control_engineer_not_eligible. Закреплённый инженер имеет status=1 и нужную роль, activation_state=pending_password. Новое имя состояния ожидания пароля не учитывалось alongside ранее поддержанных invited/pending_invitation. Root исправляет eligibility без предоставления прав входа, показывает конкретную причину pending в UI, дополняет регрессию. Прежний тест приглашённого инженера менял не выбранного пользователя31 вместо73; теперь проверяет выбранного и affected_rows. Продолжаем PR321 без дополнительных гейтов по owner override.

## Ручной договорный норматив — 16.12.2026

Владелец разрешил ручной ввод норматива в карточке: календарные дни, номер договора и основание. Это отдельное значение, не расчёт из плановых дат. Сохраняется через ContractNormApplication с автором, новой редакцией и защитой повторов; прежние документы и расчёты неизменны. Root реализует в PR321 без дополнительных гейтов по явному разрешению текущей сессии.

## Уточнение владельца — быстрые исправления16.12.2026

Владелец прямо отменил повторные гейты в текущей сессии и поручил отправить исправления в PR321. Root — автор исправлений вёрстки, доступной кнопки подготовки и совместимости проверки дедупликации с новым AP fixture. Без новых агентов/reviews; focused checks и обычный PR CI. Merge/production не запрошены.

# Новые формы распоряжений и договорный норматив — 16.12.2026

Owner поручил реализацию письма Хритова16.12 10:21 и уточнил: норматив — отдельное значение договора из AP, не разница дат; без него новый PDF запрещён; тот же источник в карточке и новых расчётах. Окончательная формула включает день начала: start+N−1, 13.08+50→01.10; прежнее согласие с XLSX отменено. Контракт [ASSIGNMENT-ORDER-DOCUMENT-TEMPLATES-001](../../specs/ASSIGNMENT-ORDER-DOCUMENT-TEMPLATES-001.md), change update-assignment-order-templates, worktree fmonitor-2-hritov-assignment-templates. Root specs/tests, отдельный sol/low executor и independent planner-required reviews. Sources/evidence вне Git. Focused local only; full exact-source CI. Старые bytes/snapshots/выплаты не переписывать; merge/deploy/live import/письма не входят. Предыдущие цели сохранены ниже.

---

# Исправление паспорта объекта — 15.12.2026

Продолжение owner-authorized поставки русского интерфейса: исправить семь безымянных строк, всегда показывать отдельное количество остановок без подстановки этажности, уточнить UNOM. Dedicated worktree `fmonitor-2-object-passport-field-labels`. [Критерии и evidence](object-passport-field-labels-20261215.md). Путь поставки из текущей сессии сохраняется: green GitHub CI → merge → GitLab MR → production. Предыдущие записи ниже — история.

---

# Русский интерфейс портала — 15.12.2026

Текущее поручение: один быстрый PR с исправлением английских подписей вне админки. Owner явно отменил серию гейтов для этой текстовой правки; root — автор, отдельный агент — независимая финальная проверка. Dedicated worktree `fmonitor-2-russian-portal-copy`; предыдущие цели ниже сохранены как история и не включаются в scope. [Запись поставки](russian-portal-copy-20261215.md). Первоначально merge/deploy не входили в scope; последующим поручением15.12 владелец разрешил merge PR319 после зелёного exact-source GitHub CI, затем promotion через GitLab MR и production deploy на fm.shlz.ru. Сохранять историю GitHub/GitLab; проверять job, версию контейнеров и health после выкладки.

---

# Завершение production-активации15.12.2026

После GitLab MR!4/pipeline1100 владелец потребовал рабочий запуск функции, а не только поставку кода. Исправить постоянное подключение Jobs settings, подготовить production source/targets, включить daily/blank assignment/owner notification и проверить первый job. Использовать уже согласованные продуктовые правила; дополнительное подтверждение не требуется. [Контракт и проверки](erp-factory-production-activation.md).

# GitHub CI для ERP factory numbers — 14.12.2026

Владелец поручил прогнать изменения через GitHub CI до merge PR. Разрешены commit/push ветки и draft PR в Antropophag/fm. Сохранить WIP; полный local make test/verify не запускать. Проверить полный CI на exact PR head; до успешных checks PR остаётся draft. Dev и production в этом этапе не обновлять.

# ERP factory runtime — поставка на dev завершена14.12.2026

Записано448ранее пустых номеров, previous filled numbers и остальные поля сохранены, replay0. Работают daily/source/dictionary/assignment/notification и SQL-проекция.2495оставшихся пустых строк имеют диагностические причины. Подробности и фактические границы: [отчёт](erp-factory-number-completion-20261214.md). Production не изменён; WIP сохранён; commits/push/PR не выполнялись.

# Уточнение владельца — самостоятельный справочник14.12.2026

После проверки доступных BI данных владелец поручил: «Самому составить справочник». Составляем versioned GUID→значение по доступным точным сохранённым соответствиям, отдельно сохраняем конфликты и основания. Не обучаться на собственных автоматических назначениях. Для остановок допустимо только отдельное поле stops FM, не floors. Прежнее решение о12 выявленных ошибках FM применимо только к тем же exact observations, не к любым новым противоречиям. Новые неопознанные refs и неразличимые единицы остаются для сличения. Source order/unit identity исследуется по первичным строкам заказа, без выдуманного unit UUID.

# Продолжение ERP factory runtime — 14.12.2026

Владелец подтвердил все объекты с пустым заводским номером, включая без даты старта. Capacity/speed обязательны, stops только если указаны в FM. DaData/LLM исключены. Dev разрешён, production запрещён; большой WIP сохранён. Root — спецификации/проверки/SQL projection и интеграция; отдельные sol/low исполнители — source/daily, assignment/lineage, notifications. Gate ceremony не блокирует по owner override ниже.

# Передача для завершения ERP factory numbers — 14.12.2026

Перед продолжением обязательно прочитать [актуальный runtime handoff](erp-factory-number-handoff-20261214-runtime.md). [Переходной промпт](erp-factory-number-resume-prompt-20261214-runtime.md). Владелец завершает эту сессию из-за заполненного контекста и поручил передачу для завершения в новой. Сохранены dev и незакоммиченный WIP; далее нужны daily source/job/blank-only assignment/письмо админу, быстрая SQL-проекция таблицы и фильтры. Два продуктовых вопроса ещё не отвечены — не выдавать рекомендации агента за решения владельца. DaData исключена полностью, runtime безLLM; owner override проектных гейтов ниже сохраняется. Production не изменяем.

---

# Срочная owner-authorized dev выкладка — 14.12.2026

Владелец явно остановил проектные гейты и поручил срочно выложить текущую реализацию на dev/stage fm.antropophag.ru для совместного просмотра. Для этой поставки Gate1–5, harness admission, CI/PR/review ceremony не блокируют реализацию и dev deploy. Сохраняем WIP и данные стенда; navigation read-only. Выполняем только необходимые проверки запуска, доступа, миграции и рабочего экрана. DaData ПОЛНОСТЬЮ отключена; никаких платных запросов/стандартизации, её будут запускать отдельно вручную позже. Production fm.shlz.ru не изменяем. Этот owner override имеет приоритет над прежними ограничениями этого файла и handoff; не обозначаем отложенные gates как GREEN.

Уточнение владельца: текущий контур FM — только ФКР Москвы. Явно немосковские адреса1С исключаются из рабочей очереди; неизвестная география остаётся для проверки. Покрытие считаем по объектам FM, не по общероссийскому снимку1С. Московская область не равна Москве.

---

# Текущая цель — ERP заводские номера и административное сличение (14.12.2026)

Владелец поручил выполнить resume prompt и перейти от сохранённого planning WIP к реализации: сначала актуализировать оба OpenSpec, затем source/candidate pipeline и защищённую local address correction, затем qualified blank-only assignment с integration lineage. Последнее уточнение: вверху административной страницы нужна очередь расхождений FM/1С и неоднозначного оборудования, с обеими сторонами и выделением различий/пропусков для ручного сличения и исправления; не объявлять источник истинным автоматически.

Дополнительное явное разрешение владельца14.12: включить совместимую адресную схему44 как техническую зависимость, затем добавить сличение45, без wholesale import UI и без deploy/live writes.

Dedicated worktree `/Users/antropophag/code/fmonitor-2-erp-factory-number-matching-plan`; navigation read-only. Исходный WIP сохранён вне Git: `/Users/antropophag/.local/share/fmonitor-2/erp-factory-number-research-20261209/resume-20261214-original-wip`, patch SHA256 `0afb48d473092c3a7e05a8951daa3a4c39e3d7fe7510211ead22dff344997b41`. Root specs/tests, отдельный sol/low executor и независимые planner-required reviews. Source/PR/CI только через harness state/prepare. Локально focused checks; полный make test/verify запрещён. Paid benchmark требует exact batch/cap/стоимость и отдельное разрешение; PR/merge/deploy/live auto-write не выполнять без отдельного поручения.1С read-only, оригиналы и история сохраняются.

Handoff: [erp-factory-number-handoff-20261214](erp-factory-number-handoff-20261214.md); новые уточнения владельца и revised OpenSpec имеют приоритет над его прежней planning-only паузой. Предыдущие цели ниже — история, их разрешения не наследуются.

---

# Текущая задача — handoff сличения адресов ФКР и заводских номеров (14.12.2026)

Владелец завершает эту сессию и поручил подготовить передачу для реализации в новой сессии. В этом worktree только planning/handoff; app-код и live данные не менять в рамках текущей задачи. Последний scope: поиск от стандартизованного ФКР-перечня FM, локальное сличение с1С, минимальные расходы DaData, обязательная административная страница с versioned ручной редакцией исходных адресов1С внутри FM.

**При продолжении этой задачи сначала читать [актуальный handoff](erp-factory-number-handoff-20261214.md)**: он содержит последние решения, которые уточняют OpenSpec09.12, источники/доступы без секретов, сохранённый WIP, failed prepare blockers и порядок реализации. [Переходной prompt](erp-factory-number-resume-prompt-20261214.md). Разрешения других задач ниже не наследуются.

---

# Текущая цель — поисковые подсказки по отзыву 30.11.2026

Owner поручил прочитать последнее письмо и исправить замечания. Контракт SEARCH-SUGGESTIONS-001: автоподбор в основных поисковых полях. Ксс проверяется по существующему контракту [0,1], без изменения денег/истории. Root — scope/spec/tests; отдельный sol/low executor; независимые planner-required reviews. Worktree fmonitor-2-mikryukova-search-kss, base b8eee46c. Только focused local, exact-source CI; PR допускается поручением исправить. Merge/deploy этим поручением не запрошены. Primary email остаётся вне Git. Предыдущие цели сохранены ниже.

---

# Текущая цель — flexible address search

Поручение владельца 2026-11-27: подобрать готовое решение и интегрировать свободный поиск адреса во всех действующих разделах, включая подъезд. `игорная 10 1 1` означает дом 10, корпус 1, подъезд 1. Scope: поиск и его проекции; без изменения адресных фактов, финансовых расчётов, прав или финансовой логики. Владелец дополнительно поручил автономно довести PR до merge в main и обновить домашний стенд; ориентироваться на качественный общий поиск и best practices, а не подгонять правила под примеры.

Работа ведётся в выделенном worktree `fmonitor-2-flexible-address-search`, base `701617e03d97abe5529207f7fa1995f3996e27e6`. Root — спецификация/тесты; отдельный gpt-5.6-sol/low executor — реализация; независимый gpt-5.6-sol/low reviewer — planner-required review. Локально только bounded focused checks; полный `make test`/`make verify` запрещён. CI — выбранный planner consumer для точного source. Разрешены PR, normal protected merge и домашний deploy после проверок с сохранением данных. Предыдущие поручения ниже сохранены как история.

## Предыдущая цель — offline UI и общие фото объекта

27.11.2026 owner явно поручил оформить ВСЕ изменения текущей сессии до merge в main и выложить на домашний стенд. Прежний запрет PR/пауза local preview СНЯТЫ; обязательные независимые reviews, CI и запрет full local make test/verify сохраняются. Scope: компактные truthful offline/sync statuses, удаление custom install/manual sync UI, same-origin manifest CSP fix, общие фото текущего объекта.

Зависимость PR312 (838d935a) имеет exact-source CI SUCCESS; отдельный address import PR307 не входит в текущий PR и не merged по умолчанию. Home schema44/address runtime сохраняется при отдельной совместимой home assembly после merge нашей ветки. Текущий delivery worktree `/Users/antropophag/code/fmonitor-2-offline-minimal-main`, branch codex/offline-minimal-main, base838d935a. Session delta перенесён cleanly; home-based preview/WIP сохранён в прежней копии и `/tmp/fm-offline-home-wip-transfer`.

# Локальный preview — общие фото текущего объекта

Owner27.11.2026 поручил общие фото текущего лифта, кнопки снизу у «Все фото»; scope уточнён ответом «К текущему объекту целиком». Change `add-object-general-photos`, контракт OBJECT-GENERAL-PHOTOS-001. Root specs/tests/preview; отдельные sol/low executors, reviews/CI pending по текущему local-preview разрешению. Не публиковать PR до согласования. Предыдущий WIP/цели сохраняются ниже.

# Локальный визуальный preview — до согласования

Новый owner scope: минимализм чек-листа, убрать routine saved-actions портянку, объяснить номер заказа над процентами. Контракт CHECKLIST-MINIMAL-001 в текущем delivery record. Root tests/preview, отдельный executor implementation; остаёмся local preview без PR.

Последний отзыв: компактная группа справа «Доступно оффлайн: N объектов» + точка рядом. Count из фактической offline preparation, без раскрытия/кнопок. Цвета: подготовка синий, ready зелёный, partial янтарный, error красный.

27.11.2026 пользователь явно поручил сначала сверстать локально и открыть в браузере; НЕ начинать публикацию PR до согласования вёрстки. Это task-specific preview authorization; formal gates/CI остаются отложенными, не approved. Scope/status ниже сохраняются.

# Текущая цель — компактная офлайн-индикация

Поручение владельца27.11.2026: уменьшить индикатор, убрать кнопку установки, исправить установку через браузер. Контракт и authorship: [delivery record](compact-offline-indicator-20261127.md). Worktree `/Users/antropophag/code/fmonitor-2-compact-offline-indicator`; base bfe88ccd. Root spec/tests, отдельный executor, независимые planner-required reviews. Только bounded local checks, full suite через exact-source CI. Прежняя цель сохранена ниже как история.

---

# Домашняя сборка надёжной оффлайн-работы —27.11.2026

Владелец разрешил любые необходимые тесты на домашнем fmonitor.antropophag.ru. Сборка сохраняет действующий address-register/schema44 runtime `f6f67aeb533f8c7b688a8d904eb7a54b688bafe9` и добавляет независимо проверенный feature `838d935af4da76d93eb7900b1416b8eec457f13a`. Ожидаются ровно два этих родителя, без новых бизнес-изменений. Корпоративный периметр, main/PR merge, реальные imports/paid providers и downgrade не входят.

Рабочая копия: `/Users/antropophag/code/fmonitor-2-reliable-field-offline-home-release`; navigation read-only. Полная прежняя домашняя цель сохранена в `openspec/changes/reliable-field-offline/home-previous-delivery-goal.md`, feature goal — в родительском commit. Предыдущие подготовленные home worktrees/ветки остаются нетронутыми.

Контракт `specs/RELIABLE-FIELD-OFFLINE-001.md`, основной verification-input и отдельный read-order RED lineage сохранены. Root проверяет точное сохранение address/feature paths и сборку; независимый sol/low reviewer проверяет весь candidate и новый operator binding. Тяжёлые browser consumers выполняются последовательно; локальный полный make test/verify запрещён. Source/CI читать через harness state; обе новые exact-source CI обязательны до выкладки.

Домашний runtime не остановлен и не изменён. Перед deploy обязательны новый review binding с точными parents/CI/helper hashes, свежий read-only preflight, reviewed schema44 operator, backup и сохранение всех таблиц/истории. Hardware Android/FortiClient/iPhone остаётся UNKNOWN. Impeccable обновляется отдельной задачей.

Независимый final assembly review APPROVED: source4a8a1778, package20261127T130845Z-faa6f51a02;14/14 focused GREEN,140 address +69 feature paths сохранены точно. Initial missing dependencies исправлены locked Composer install без source/lock changes, failed setup evidence сохранено. Следующий шаг — exact two-parent commit/home CI и новый operator binding; live contour по-прежнему не менялся.
