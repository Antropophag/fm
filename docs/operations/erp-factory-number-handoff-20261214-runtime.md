> Продолжение завершено на dev: [итоговый отчёт](erp-factory-number-completion-20261214.md).448номеров заполнены, ежедневная обработка/письма/SQL-проекция включены. Текст ниже — сохранённая предыдущая точка передачи.

# Handoff: завершение автоматического получения заводских номеров ФКР

Актуальная точка продолжения после dev-реализации и обсуждения ежедневной автоматизации 14.12.2026. **Этот документ заменяет прежний planning handoff и resume prompt.** Последние требования ниже имеют приоритет над прежними противоречащими разделами OpenSpec. Старые исследования нужны как evidence, а не как основание вернуть отменённые ограничения.

## 1. Начало следующей сессии

1. Продолжить в существующем `/Users/antropophag/code/fmonitor-2-erp-factory-number-matching-plan`, branch `codex/erp-factory-number-matching-plan`, HEAD `fc84c5a047cc2a8a0643dd7b84e46eab1e0f1b82`. Прочитать там `AGENTS.md` и `docs/operations/current-delivery-goal.md`. Navigation `/Users/antropophag/code/fmonitor-2` — READ ONLY.
2. Сохранить весь большой незакоммиченный/untracked WIP. Не выполнять reset/clean/stash/rebase и не заменять дерево старым snapshot. В этой сессии commits/push/PR/merge не создавались. Backup текущего WIP указан в разделе 10.
3. Коротко уточнить только два открытых продуктовых решения из раздела 3. Пока ответа нет, можно готовить сохранённую проекцию, быструю страницу и source adapter; не выбирать молча охват реальных автоматических назначений.
4. Обновить существующие OpenSpec `prepare-erp-factory-number-candidates` и `auto-link-erp-factory-numbers` под финальный scope. Удалить смысловые противоречия старых разделов с новыми решениями, не создавать ещё один параллельный план.
5. Довести недостающие source/job/assignment/notification/UI части до проверяемого результата на dev. Не начинать заново уже работающий matcher/адресные corrections. Данные и история сохраняются.

**Режим работы:** пользователь прямо отменил проектные гейты и дважды остановил агента за продолжение церемонии. Gate1–5, harness admission, CI/PR/review ceremony не блокируют текущую dev-доставку. Не возобновлять их молча. Выполнять необходимые focused checks, проверки сохранности данных и реального пользовательского экрана. Полный локальный `make test`/`make verify` запрещён. Отложенные проверки не объявлять GREEN. Отмена гейтов не делает неподтверждённые характеристики или неоднозначный номер достоверными.

## 2. Последняя постановка пользователя — целевой результат

Пользователь предложил и попросил оценить следующий режим, затем поручил подготовить передачу для завершения в новой сессии:

- Оставить текущий детерминированный механизм; запускать раз в сутки.
- Сначала адрес, включая полный подъезд; затем технические характеристики.
- При однозначном совпадении автоматически присваивать номер1С объекту FM с незаполненным номером.
- Если адрес совпал, но характеристики расходятся, показывать проблему на административной странице и отправлять информационное письмо администратору — самому пользователю.
- В таблице различать успешно сличенные, не сличенные и проблемные объекты цветом/метками; добавить полноценные поиск и фильтры.
- Оптимизировать ежедневную обработку: использовать сохранённые результаты, не искать заново неизменившиеся адреса.
- Ускорить страницу и сделать заметную работающую пагинацию.
- **DaData не нужна вообще.** Это уже не просьба «пока отключить»: в данном процессе не проектировать платный fallback, не запрашивать баланс/ключи и не включать API.
- **Распознаёт наш алгоритм, не LLM.** Обычный код, воспроизводимые правила, структурные данные, кэш; никаких LLM/API или ручной агентской разметки адресов в runtime.

Уточнения пользователя, уже принятые и частично реализованные:

- Контур — только ФКР Москвы. Московская область не равна Москве. Явно другие регионы исключаются; неясная география остаётся на сличение.
- Главные поля таблицы — читаемые адреса FM и1С рядом. GUID и технические коды спрятаны; названия параметров/состояния по-русски.
- Подъезд сравнивается целиком: `1`, `1а`, `1б`, `1л`, `1п` различны. При наличии точного подъезда другие явно известные подъезды этого дома не должны создавать ложную неоднозначность в основной таблице. Неизвестный «лифт» не приравнивать молча к подъезду.
- `0` в заводском номере FM означает «не заполнен», как null/пустая строка. Цель — получить номер1С, а не сравнивать его отличие от0. Заполненные номера не перезаписываются.
- FM исправляют администраторы FM. Данные1С исправляют операторы непосредственно в1С; витрины BI read-only. Локальное исправление прочтения адреса1С внутри FM сохраняет оригинал и историю.
- Для оценки качества пользователь сузил статистику до планового старта в2026. Это **не подтверждённое решение навсегда ограничить ежедневную обработку этим годом**.

## 3. Два вопроса остались без ответа

Агент задал их в последнем ответе. Пользователь вместо ответа попросил handoff:

1. Ежедневный охват: все объекты ФКР Москвы с пустым номером или только плановый старт2026? Рекомендация агента — все, а год старта использовать как фильтр. **Рекомендация не согласована.** У объектов без даты нужна явная политика включения; год программы не подменяет дату старта.
2. Обязательные характеристики: грузоподъёмность и скорость; остановки — если они указаны в FM. Этажность не заменяет остановки. Это соответствует прежнему design-направлению, но пользователь не ответил на финальное уточнение состава.

Не спрашивать заново разрешение работать в dedicated worktree, сохранять WIP, менять dev, делать таблицу или отказаться отDaData — всё это уже задано. Production deploy/изменения `fm.shlz.ru` не разрешены.

## 4. Предложения агента, ещё не подтверждённые пользователем

Использовать как проектные рекомендации, не выдавать за принятые требования:

- Запуск в02:00 Europe/Moscow; один активный run, восстановление после падения без дублей.
- Одно сводное письмо о **новых/изменившихся** проблемах со ссылками на строки, без ежедневного повторения неизменного конфликта. Ошибка ночной обработки также уведомляется. Получатель — пользователь; email брать из его FM account/config, не изобретать адрес и не рассылать другим сотрудникам.
- Отдельное состояние «недостаточно данных», а не «совпало» или «расхождение».
- Ручной запрет автоматического заполнения конкретного объекта; поведение явной ручной очистки номера нужно согласовать с existing manual-hold contract.
- Изменение адреса/подъезда/характеристик, source evidence или каталога инвалидирует соответствующие результаты. Новый заказ в ранее известном доме тоже вызывает проверку оборудования. Ненайденные не кешируются навсегда.
- Источник обновляется перед ежедневным сличением; при неудачной/неполной выгрузке сохраняется последний успешный результат, существующие номера не удаляются.
- Только взаимно однозначное соответствие; один номер нельзя назначить нескольким объектам. Перед commit повторно проверяются актуальные FM данные и пустота номера.
- Статусы с текстом и цветом: автоматически заполнен, заполнен ранее, не найден, недостаточно данных, требуется сличение. Проблемы сверху. Поиск: адрес/полный подъезд/регномер/заводской номер. Фильтры: статус, причина, программа, плановая дата старта. После ручной правки — адресный пересчёт объекта.

## 5. Что реально работает сейчас

На dev действует диагностическое сличение и local address correction. **Ночной job, свежая автоматическая выгрузка1С, запись заводских номеров и письма ещё не реализованы/не включены.** Наличие `numberProposal` не является разрешением на запись.

Основные файлы в `app/InstallationProcess/`:

- `FactoryNumberMatchApplication.php`: чистый matcher; нормализация Москва/77, типов улиц, е/ё, порядка порядкового номера/титула, сокращений; индексы домов; полный подъезд; техническое сличение; сохранение неоднозначностей. Точные подъезды в `candidates`, остальные в `otherEntranceCandidates`; `numberProposal` — только диагностическое предложение. Противоречие text/houseId → `address_reference_conflict`, proposal отсутствует.
- `FactoryNumberMoscowScope.php`: явная география без угадывания неизвестного города.
- `FactoryNumberTargetValue.php`: пустота номера, включая0.
- `FactoryNumberSnapshotPreparation.php`: pure подготовка из current FM facts, native import binding/provider evidence, retained legacy references и экспортированных orders. Не вызывает сеть/модель. Не теряет известный ФИАС из-за неразобранного текста. Адрес/регномер изменился → прежний binding не переносится; смена одного подъезда дом не обнуляет.
- `FactoryNumberSnapshotRefresh.php`: читает effective текущие FM значения и `fm2_address_import_objects`, вызывает preparation и существующий publication owner. История append-only.
- `FactoryNumberCandidatePublicationApplication.php`, `MariaDbFactoryNumberReconciliationStore.php`: bounded snapshot chunks, heads/revisions, corrections/receipts/rematch queue.
- `FactoryNumberAddressCorrectionApplication.php`: read/preview/execute, разрешения, локальные исправления/aliases/revoke, optimistic revisions. UI преимущественно покрывает per-row correction; полноценные alias/revoke controls ещё не завершены.
- `FactoryNumberMatchInvalidation.php` вызывается existing FM details transaction.
- `ProductionFactoryNumberReconciliationFactory.php` связывает owners.

Source house proof берётся из **JSON адреса доставки ERP-заказа** (`address_value.houseId`), а не из internal survey `address_ref`. Нужны exact number + raw address survey/order, согласованный JSON.value, непротиворечивый houseId, неудалённый заказ. Сохраняются order IDs, payload hashes, source snapshot/address hash. 1С IDs не обязательно RFC UUID: для них нельзя требовать version/variant как для обычного UUID. Доказательство дома не доказывает physical unit identity/характеристики.

CLI `bin/fmonitor2-factory-reconciliation.php`:

```sh
php -d memory_limit=512M bin/fmonitor2-factory-reconciliation.php refresh --scope=<hash> --orders=/absolute/orders-export.json
php -d memory_limit=512M bin/fmonitor2-factory-reconciliation.php rematch --scope=<hash>
```

`orders` принимает list / `orders` / `results.orders`. `--legacy=/absolute/legacy-export.json` нужен только для начального переноса retained references; затем они хранятся в target snapshot. `rematch` перечитывает текущий FM, используя сохранённое source evidence. **Эта команда сама не получает свежие survey rows из1С.** Для настоящего daily процесса нужен source reader и новая публикация полного/валидного снимка. Нельзя просто запускать старый JSON каждую ночь и называть это синхронизацией.

UI: `app/YiiRuntime/Controllers/FactoryNumberReconciliationController.php`, `Views/factory-number-reconciliation.php`, соответствующие Assets CSS/JS/bundle, MainNavigation. Обычная ссылка без scope выбирает опубликованный scope. Адреса — первые колонки, технические ссылки закрыты в details. Поиск, program и два coverage-фильтра есть, но полноценный filter UX/статусная раскраска ещё впереди.

## 6. Почему страница медленная и что сделать

Проверено по коду:

- `FactoryNumberAddressCorrectionApplication::context()` загружает весь input и вызывает pure matcher.
- `read()` фильтрует и делает `array_slice` **после** полного пересчёта.
- Controller затем вызывает `houses()`, который повторно строит весь context. `scopes()` тоже читает большие inputs для labels.
- Внизу view есть «Назад/Дальше» и номер страницы; пользователь её не воспринимает как доступную пагинацию. Это не SQL pagination и не устраняет стоимость обработки.

Нужна сохранённая индексируемая проекция результатов: фоновые jobs/коррекции публикуют её, GET страницы читает только нужные строки через WHERE/ORDER/LIMIT и лёгкие counts. Dropdown домов должен иметь отдельный дешёвый запрос. Отображать дату последнего успешного run, прогресс/ошибку следующего, заметные page controls/25-50-100. Не запускать matching/remote source IO в GET. Проверять реальный authenticated URL, не ограничиваться health и гостевым303.

## 7. Статистика и границы доказанного

Последний снимок1С —09.12.2026,15 066 опросных листов; в сохранённой выборке номера .25/.26, query также допускал .27 (их не было).14 239 orders. Factory suffix не определяет год программы FM. Пользователь считает, что за эти дни источник существенно не изменился: не списывать дефекты парсера на устаревание.

После последнего dev refresh:

| Показатель | Все FM | Плановый старт2026 |
|---|---:|---:|
| Объектов | 2 976 | 309 |
| С адресными кандидатами | 1 215 | 297 (96,1%) |
| Без кандидатов | 1 761 | 12 (9 адресов) |
| Предложений номера при пустом FM | — | 258 |
| Номер заполнен ранее | — | 33 |

У старт2026 ещё7 объектов с найденным адресом и пустым номером требуют сличения;11 из12 ненайденных имеют пустой номер. Эти строки статистики пересекаются, не складывать их как disjoint buckets. Выборка2026 определялась по `fm_maintable.workdatestart`, как plannedStartDate в текущем registry. Остальные2 667 — программа2027 с отсутствующей датой старта; один объект программы2027 имеет старт2026 и включён в309. Фильтр по старту в UI пока не реализован.

7 047 source rows остаются в московской/неясной очереди;8 019 явно других регионов исключены.899 известных домов, все2 976 retained FM FIAS references сохранены.3 794 source rows получили привязанное house evidence из orders.8 объектов с противоречием адрес/ФИАС требуют проверки.

Раньше было заявлено, что у228 объектов нетФИАС. Это было **ошибкой нашей загрузки компонентов**, не отсутствием исходного binding; исправлено. Pure local experiment обещал до81 дополнительных candidates, production code дал+73 без потери прежних совпадений; неоднозначные случаи не принуждались к совпадению.

«Улица не найдена в разобранных строках» не равно отсутствию её в1С. Шенкурский/Голубинская/Сталеваров и некоторые другие названия не встретились даже в raw snapshot; Берёзовая аллея/Яна Райниса встречались в неподдержанных формах с другими домами. Private audit содержит списки, не повторять необоснованное обобщение.

**Реальные prerequisites auto-write:** текущий source marked incomplete/unqualified, orderId/unitId/lifecycle authority не установлены для всех rows; numeric capacity/speed mappings частично эмпирические, authoritative stops mapping отсутствует. `numberProposal` может существовать при этих пробелах и даже техническом расхождении — для ручного просмотра. Не переключать flags наtrue ради заполнения258 объектов. Нужно закончить источник/словарь и однозначную связь с действующим заказом/единицей.

## 8. Где реализовывать оставшееся

- Source/словари: старый [research](erp-factory-number-research-20261209.md), [BI export request](erp-factory-number-bi-export-request-20261209.md), [code seams](erp-factory-number-code-seams-20261209.md). Старые отрицательные проверки K2/linked server не повторять без новых оснований.
- Ежедневный job: существующие `app/Jobs/JobsSchedulerProcess.php`, `MariaDbEquipmentFactsScheduler.php`, `MariaDbJobsSession.php` и worker registry. Использовать текущую durable jobs infrastructure, не второй независимый cron внутри веб-запроса.
- Email: `app/Jobs/MariaDbOutbox.php`, `OutboxDispatchScheduler.php`, `OutboxDeliveryHandler.php`, `SmtpTransport.php`. Дедупликация по новому/изменённому problem fingerprint, ошибки письма не откатывают номер. Пользователь запросил письма себе; не отправлять операторам1С/другим людям.
- Assignment: effective номер — legacy mirror + `fm2_object_detail_edits`; explicit null перекрывает import. Использовать единый application transition с CAS/history/system actor, не обновление только mirror. [Writer census](erp-factory-number-writer-census-20261209.md) — технические факты для безопасной реализации, не повод вернуть gate ceremony.
- После назначения защищать lineage ERP equipment facts/Bitrix documents: поздний job со старым номером не должен публиковать чужие current facts. При изменении/исчезновении source не стирать ранее назначенный номер автоматически.
- SQL projection/caches: существующая схема45 имеет snapshot/results chunks, но read UI их как indexed materialized projection пока не использует. Новую migration согласовать с фактическим frontier; схема44 уже занята и сохранена совместимой зависимостью.

Приёмка следующего этапа: один дневной run читает актуальные источники, повторно не обрабатывает неизменное, однозначно заполняет только eligible empty FM и фиксирует историю; конфликты/unknown не записывает; письмо админу не дублируется; ручная правка вызывает нужный rematch; UI читает готовые страницы быстро, с поиском/фильтрами и различимыми состояниями. Сбой источника/процесса сохраняет предыдущие результаты и не создаёт повторных записей. Это ещё не выполнено.

## 9. Dev и доступы (без секретов)

Рабочий URL: **https://fmonitor.antropophag.ru/pilot/admin/factory-number-reconciliation**. `fm.antropophag.ru`, как пользователь сокращал название, не имеет DNS. Production `fm.shlz.ru` в этой работе не менялся.

Последняя подтверждённая конфигурация (перед новой выкладкой перечитать remote state):

- SSH: `ssh -o BatchMode=yes -o ConnectTimeout=10 antropophag@192.168.0.148 'wsl -d Ubuntu-24.04 -- python3 -'` с Python через stdin.
- Compose project `fm2-local-antropophag`; app services `php`, `web`, `jobs-worker`, `jobs-scheduler`; всеhealthy на последней проверке.
- Release `/home/antropophag/.local/share/fmonitor-2/erp-reconciliation-dev-20261214/release-20261214`.
- State `/home/antropophag/.local/share/fmonitor-2/erp-reconciliation-dev-20261214/deployment.json`.
- Image `fmonitor2-runtime:erp-preview-20261214-structured-address-15eafc9e6b`.
- Image ID `sha256:3af84a4d1d1c4d2b171984b262d1e9d6bd0bc1f9a80f1be796cf375a2ed1b1ae`.
- Scope `7e25ce5a869e31302ab048dc797293812c3f8bc3039248f8786604a7d96d3de7`, revision2, run `cab1c5ec-563e-4f8e-883e-b00aa063a180`.
- В контейнере код `/workspace/fmonitor-2`, DB `fmonitor2`, prefix `fm2_` (таблицы, например, `fm2_fm2_factory_match_heads`, mirror `fm2_fm_maintable`). Trusted host `fmonitor.antropophag.ru:443`.
- Volumes `fm2-local-antropophag_database`, `_state`, `_secrets`, `_caddy-data`, `_caddy-config`.

**Важные особенности dev deploy:**

- Home — специальная assembly со schema44/address/offline изменениями. Не заливать dedicated worktree поверх home wholesale: шесть overlap-файлов ранее разрешены отдельно. Navigation и старый `/home/antropophag/code/fmonitor-2` не являются исходником текущего runtime.
- Compose inputs: release `source/deploy/runtime/compose.yaml`, `inputs/home.yaml`, `inputs/effective.json`, `inputs/candidate.env`. Env содержит секреты, не печатать. `home.yaml` закрепляет image; смены env недостаточно — effective.json должен override image для app/CLI services.
- Overlay `release/overlay/`, `Dockerfile.overlay` с chmod0755 каталогов перед build-id. `.dockerignore` пропускает только Dockerfile/overlay, не backups/env/private snapshots.
- Schema45 применена **узко**, совместимая44 сохранена. Есть исторический gap receipts migration14. **Не запускать полный migration catalogue / make update / generic migrate:** это переиграет чужую историю. Для нового изменения сначала выяснить реальный следующий slice.
- Backup initial rollout: release `backup/database.sql`, `state.tar`, `secrets.tar`, `old-inputs`;129 таблиц после45, сохранение119 предшествующих таблиц было проверено. Последние refresh не меняли master id/address/entrance/factory-number hash, paid attempts0.
- Runtime readiness перед cutover публикует новый build attestation; затем быстро переключить все4app services. DB/gateway не пересоздавать.
- Не запускать старый `remote-deploy.py cutover` повторно: он рассчитан на первичную backup/migrate/grant/publish последовательность. Для следующих updates опираться на свежий `structured-address-deploy-remote.py`, заменяя payload/tag и выполняя только нужные шаги.
- Bootstrap пароль изenv не подошёл для обычного логина; пароль не менялся. Authenticated HTTPS smoke выполнялся с временной Yii-сессией существующего reconciler через штатный identity/user API; сессия удалялась после проверки, credentials не выводились. Пример: private `structured-address-http-remote.py`. Не сбрасывать пользователю пароль ради теста.

BI read-only доступ: существующий production jobs-worker с `FMONITOR_ERP_*`, SQL Server `SHLZ-STAGE`; перед использованием читать `docs/operations/production-access.md`. Private helper `~/.local/share/fmonitor-2/github-gitlab-promotion-20261126/portainer.py`. Секреты остаются в конфигурации, не вGit/выводе. Legacy repo `/Users/antropophag/code/fmonitor` — read-only; env `/Users/antropophag/code/fmonitor-2/.local/legacy-source.env` читать программно без вывода. Эти доступы позволяют чтение; не разрешают менять production.

## 10. WIP, evidence и проверки

Backup текущего WIP: `/Users/antropophag/.local/share/fmonitor-2/erp-factory-number-research-20261209/resume-20261214-runtime-wip-162428`. Там binary diff отHEAD, index diff, status и архив текущих tracked/untracked изменённых файлов с SHA256 manifest. Создан без изменения index/ветки. Исходный pre-resume WIP отдельно: `~/.local/share/fmonitor-2/erp-factory-number-research-20261209/resume-20261214-original-wip` (patch SHA `0afb48d473092c3a7e05a8951daa3a4c39e3d7fe7510211ead22dff344997b41`).

Private base `~/.local/share/fmonitor-2/erp-factory-number-research-20261209/`:

- `source-snapshot.json`, `legacy-snapshot.json`, `calibration.json`, `bi_read.py` — исходные исследования/доступы. Адреса, JSON первичных данных и секреты в репозиторий не копировать.
- `urgent-dev-20261214/`: deploy scripts/logs, `structured-address-deploy-remote.py`, `structured-address-http-remote.py`, их `.stdout/.stderr`; `start-year-statistics.json` — live расчёт2026.
- `urgent-dev-20261214/unmatched-analysis-20261214/`: `live-snapshot.json` до structured refresh, `production-prepared-input.json`, `production-prepared-preview.json`, `production-prepared-report.json`, diagnostics scripts/results. Исследовательские Python scripts не являются runtime распознаванием: алгоритм перенесён в PHP owners.
- Home overlay original assembly: `~/.local/share/fmonitor-2/urgent-dev-20261214/final-overlay-20261214T1704`; поздние runtime patches находятся в remote overlay и dedicated worktree. Старый manifest не описывает последние байты.

Focused checks проходили (повторять релевантные изменениям, не всю матрицу):

- `tests/InstallationProcess/erp_factory_number_preparation_001_test.php`
- `tests/InstallationProcess/erp_factory_number_refresh_001_test.php`
- `tests/InstallationProcess/erp_factory_number_candidates_001_test.php`
- `tests/InstallationProcess/erp_factory_number_address_grammar_001_test.php`
- `tests/InstallationProcess/erp_factory_number_address_coverage_001_test.php`
- `tests/InstallationProcess/erp_factory_number_entrance_fill_001_test.php`
- `tests/InstallationProcess/erp_factory_number_preview_safety_001_test.php`
- `tests/InstallationProcess/erp_factory_number_manual_evidence_001_test.php`
- `tests/Yii2/erp_factory_number_reconciliation_001_test.php`
- `tests/Yii2/erp_factory_number_reconciliation_browser_001_test.php`

Browser snapshots private `/tmp/fm-reconciliation-entrance-fill-20261214/` и предыдущие `...table-final...`. Последний HTTPS smoke: обычная ссылка200, all2976, counts1215/1761, source7047, фильтры работают, два пользовательских примера имеют по одной основной строке, нетGUID в основном тексте; все4services healthy. Это функциональная проверка текущего preview, не подтверждение производительности или auto-write готовности.

Полный журнал этапов: [dev preview](erp-factory-number-dev-preview-20261214.md). В нём ранние цифры/ошибочные предположения сохранены как история; актуальное состояние — этот handoff и remote readback. Старый [handoff](erp-factory-number-handoff-20261214.md) читать только по ссылкам на исторические исследования.
