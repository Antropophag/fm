> Этот planning handoff сохранён как история. Актуальное состояние реализации, dev и последние решения — в [runtime handoff](erp-factory-number-handoff-20261214-runtime.md). Старые запреты dev-доставки, инструкции гейтов и paid fallback заменены последними решениями владельца.

# Handoff — заводские номера ФКР из 1С, экономное сличение и административная страница

Обновлено: **14.12.2026**. Это точка входа для новой сессии. Последние решения владельца ниже имеют приоритет над planning artifacts от09.12.2026. Сначала согласовать существующие OpenSpec с этим scope, затем реализовывать по обычным gates. В этой сессии подготовлены исследования/планы/хэндофф; feature-код не написан.

## 1. Задача и актуальные решения владельца

В FMonitor загружается адресный перечень работ ФКР. **При импорте он уже стандартизуется DaData**, у домов есть ФИАС/ГАР-коды. Нужно регулярно находить в1С соответствующие единицы оборудования и заполнять в FM **заводской номер**: на нём основаны ERP equipment facts и документы заказа Битрикс. Номера/заказы могут появляться позднее перечня. Главные ограничения — точность связи и минимум платных запросов.

Последние решения:

1. Искать **от перечня ФКР в FM**, а не стандартизовать все тысячи адресов1С. Лёгкую локальную выгрузку BI читать допустимо; платно обрабатывать лишь новые подходящие проблемные адреса.
2. Использовать уже оплаченные результаты стандартизации FM: canonical компоненты дома и ФИАС-код. Дома FM заново через Clean не прогонять. Прежде чем писать новый provider/cache, исследовать действующий `AddressRegisterDadataProvider`/address import и сохранённые результаты АП2027 — большая часть инфраструктуры/данных может уже существовать в актуальном main/runtime.
3. Собственный узкий локальный сопоставитель: распарсить адрес1С, привести безопасные сокращения, найти среди наших домов, при **полном однозначном совпадении структурных компонентов** взять уже известный ФИАС-код FM. Fuzzy поиск/опечатки дают shortlist, а не автоматическое разрешение назначения. Отсутствующий корпус/строение нельзя додумывать до единственного дома нашего неполного каталога. Явно чужие адреса исключать бесплатно; неразобранные остаются UNKNOWN и видны администратору, а не молча отбрасываются.
4. DaData Clean — **fallback**, когда адрес потенциально относится к нашим объектам, но локальной уверенности недостаточно. Дедупликация по варианту house-address; подъезд сохранять отдельно. Кэшировать successful/negative результаты с source hash, parser/resolver version и provenance. Повторять платный запрос по обоснованному изменению/инвалидации, а не каждую ночь/для каждого лифта. Смена factory number при прежнем адресе вызывает matching, не новый Clean.
5. При появлении новых FM-объектов/новой программы перепроверять и ранее прочитанные1С-адреса. Negative/no-target cache зависит от **версии каталога ФКР**; «не наш адрес» не навсегда. Учитывать изменившиеся source rows, появление orders после survey, поздние исправления и недоступность delta watermark.
6. **Обязательна административная страница сличения адресов**, показывающая что/как сопоставлено и проблемы; администратор должен иметь возможность вручную исправить нераспознанный адрес из1С. Подробный scope ниже.
7. `1`, `1а`, `1б`, `1л`, `1п` — разные полные обозначения подъезда. Владелец явно отверг объединение по числовой части. `лифт1а` в1С не приравнивать молча к `подъезд1а` — сохранять kind/span и выводить на проверку.
8. Владелец назвал выявленные расхождения грузоподъёмности/скорости **ошибками FM**. Не возвращаться к предположению, что доказана ошибка1С. При этом полного первичного словаря UUID всё ещё нет: калибровочные mappings и owner correction нужно оформить явно, не считать неизвестные UUID расшифрованными и не объявлять agreement независимой precision. Это решение не означает автоматическую правку данных FM.

## 2. Административная страница: обязательный функциональный scope

Локальная рабочая редакция адреса1С — безопасное толкование поручения. **Upstream1С/ERP остаётся read-only.** Правка хранится в FM поверх source snapshot; исходная строка не теряется.

### Что показывает

- Source survey/order identity, заводской номер при наличии, исходный адрес1С и время/версия наблюдения.
- Разобранные город/улица/дом/корпус/строение, полный подъезд либо иное обозначение лифта; что не распознано или противоречит.
- Local correction, автор/время/основание, версия; original и corrected рядом.
- Найденный FM-дом, canonical address и ФИАС-код; источник решения: exact local components, ранее подтверждённый alias, DaData или manual address resolution. Не подменять степень уверенности процентом без измерения.
- Отдельно address-match и equipment-match: совпадение дома не означает найденный лифт/номер. Показать кандидатов и различающиеся/неизвестные параметры.
- Статусы минимум: совпало; ждём заказ/номер1С; не найден наш дом; не удалось разобрать; несколько домов; конфликт подъезда; несколько лифтов; устарела ручная редакция; ошибка источника/DaData. Фильтры по проблемам/программе/адресу/номеру и поиск.
- Последняя/следующая попытка; сколько использовано платных запросов и попаданий в кэш. В обычном UI только полезные оператору сведения, технические raw payload/секреты не показывать.

### Действия администратора

- Исправить локальное прочтение исходной строки/компонентов и полного подъезда, выбрать **существующий canonical FM-дом/ФИАС-запись**, указать основание и увидеть preview последствий.
- Сохранить address correction через один application seam с RBAC, CSRF, revision/CAS, idempotency и append-only history; запустить повторный **локальный** match зависимых строк. Отдельно подтвердить платную стандартизацию, если она действительно нужна и укладывается в разрешённую политику/бюджет; не делать paid calls на каждый keystroke/save.
- Отменить/заменить correction новой записью истории. Применение correction по умолчанию привязано к source identity + исходному address hash. При изменении адреса в1С correction становится stale и требует revalidation, не переносится слепо.
- Переиспользуемый alias для многих записей — только явное действие с preview затрагиваемых объектов, scopes и аудитом; одна частная правка не должна исправлять все похожие адреса.
- Новая administrative permission для reconciliation, проверяемая на сервере; отсутствие разрешения не позволяет менять mappings через HTTP/API. Конкретный код permission/первоначальная role assignment определить в normative spec при реализации; page label «административная» не заменяет RBAC.

**Граница:** ручное исправление/подтверждение адреса теперь входит в scope. Принудительный выбор одного из технически одинаковых лифтов и обход уникальности factory identity этим НЕ разрешён. Address correction — дополнительный evidence для обычного matcher, не прямой UPDATE zavnumber. Existing/manual номера не заменять автоматически.

## 3. Где продолжать и что сохранено

- Navigation `/Users/antropophag/code/fmonitor-2` — READ ONLY.
- Dedicated worktree: `/Users/antropophag/code/fmonitor-2-erp-factory-number-matching-plan`.
- Branch: `codex/erp-factory-number-matching-plan`.
- HEAD/base: `fc84c5a047cc2a8a0643dd7b84e46eab1e0f1b82` (проверено14.12). Это старый source: перед реализацией проверить актуальный main/runtime, сохранить WIP и аккуратно перенести/обновить planning. Не reset/clean и не потерять untracked документы.
- Весь planning WIP пока **не закоммичен**, лежит в `docs/operations/erp-factory-number-*.md` и двух `openspec/changes/` ниже. App/tests не изменены.
- Два предварительных implementation slices:
  - [prepare-erp-factory-number-candidates](../../openspec/changes/prepare-erp-factory-number-candidates/proposal.md): source→candidate publication/diagnostics; теперь добавить local address correction как отдельный reviewable seam/при необходимости bounded admin slice.
  - [auto-link-erp-factory-numbers](../../openspec/changes/auto-link-erp-factory-numbers/proposal.md): qualified candidates→blank-only factory assignment→integration lineage.
- Предыдущий roadmap: [action plan](erp-factory-number-action-plan-20261209.md). Его читать после этого handoff: он содержит устаревшие ограничения.
- Snapshot прошлого review: `/Users/antropophag/.local/share/fmonitor-2/erp-factory-number-research-20261209/planning-final`, patch SHA256 `8af91966a6b06dbb6f0a7b261a4cb6b6c5e82ad10d7b8ffc0e98efdb3bf73e56`. Полезен для сохранности, НЕ approval новой редакции14.12.
- Финальный snapshot handoff-пакета: `/Users/antropophag/.local/share/fmonitor-2/erp-factory-number-research-20261209/handoff-20261214` (base/hash в manifest.json).

## 4. Что обязательно обновить в прежних OpenSpec

Перед RED/code последовательно reconcile proposal/spec/design/tasks/verification-input по обоим changes с последними решениями:

- Раннее требование paid/independent house resolver для обеих сторон заменить на использование уже стандартизованной FM стороны + local exact match + подтверждённые aliases/manual address corrections + optional paid fallback. Новые evidence classes должны иметь точные acceptance/ownership, а не условный `confirmed=true`.
- Запрет «только read-only diagnostics» больше не относится к **ручной редакции адреса**. Он остаётся для принудительного factory candidate confirmation/неразличимых лифтов. Старые reviews проверяли предыдущую более узкую границу, новое state-changing admin поведение ими не approved.
- Добавить target-driven выборку, versioned negative cache, reconsideration после нового FM-каталога и late-order discovery; все потенциальные конкуренты учитываются даже если часть объектов уже имеет номер.
- Не требовать source contract filter, которого нет: в snapshot09.12 прямой `Договор` всех15 066 листов нулевой; другие cross-system contract связи ещё надо проверить. Region/type/contract фильтры использовать только при подтверждённой полноте, не отбрасывать relevant orders по `.26` или отсутствующему договору.
- Принимая owner verdict об ошибках FM, оформить проверенный набор GUID mappings с источником/авторством/версиями и явным UNKNOWN для остальных refs. Решение владельца про12 расхождений не даёт отсутствующий словарь всех20 capacity/9 speed/37 stops GUID.
- Требование stops≠floors сохраняется; старые стоимости/выплаты/PDF не менять.

## 5. Проверенные факты и честные метрики

Данные снимков **09.12.2026**, не гарантированно текущее состояние14.12:

- Программа2027 на fm.shlz.ru:2 668 лифтов,667 домов; regnumber/UNOM/полные подъезды сверены с Excel.293 подъезда содержат604 лифта. По всем доступным характеристикам внутри перечня разделимы2 406 лифтов,262 неразличимы. Это не фактическое end-to-end coverage ERP.
- Legacy:2 866 строк;2 098 настоящих заводских номеров совпали с BI/ERP;761 строка со sentinel `0`,7 пустых. У2 098 контрольных объектов `ordadr` заполнен GUID.
- BI snapshot:15 066 опросных листов номеров `.25/.26`,14 239 ERP-заказов,13 059 уникальных полных source address strings. Число уникальных **house** строк меньше, ещё не измерено. Прочитать минимальные SQL поля дешево; платная стандартизация всех строк не требуется.
- Empirical decoder: capacity согласована2 094/2 098 (99,81%), speed2 090/2 098 (99,62%), обе2 086/2 098 (99,43%).12 расхождений owner назвал ошибками FM; inference выполнена на той же выборке, не независимый тест.
- Упрощённое извлечение явного подъезда:2 077/2 098 (99,0%);2 061 совпали с FM,16 расходятся. В21 строке указан «лифт…» вместо подъезда. Простое lexical сопоставление дома+подъезда подтвердило1 600/2 098 (76,26%); **полный Clean→FIAS benchmark не выполнен**. Не выдавать99,43% характеристик за точность адресов.
- Доказанный risk: sole address candidate может расходиться с known factory number. Не first/top-score; целиком буквы подъезда, явный корпус/строение, глобальная unit/number uniqueness.

## 6. Источники и доступы — читать по необходимости

### BI и legacy

[Research](erp-factory-number-research-20261209.md), [запрос missing BI export](erp-factory-number-bi-export-request-20261209.md), [code seams](erp-factory-number-code-seams-20261209.md), [writer census](erp-factory-number-writer-census-20261209.md).

- Readonly BI через production jobs-worker: existing runtime `FMONITOR_ERP_*`, SQL Server `SHLZ-STAGE`.
- `[1c-custom].[BI_DОпросный_листID]`: Номер, Ссылка, Адрес_установки, Грузоподъемность/Скорость/Количество_остановок(UUID), размеры шахты, модель, timestamps, flags.
- `[1c-erp].[BI_DЗаказКлиентаID]` и related order/unit rows подтверждают существование действующего заказа; survey number отдельно не достаточен.
- Private existing helper `/Users/antropophag/.local/share/fmonitor-2/github-gitlab-promotion-20261126/portainer.py`; прежде использования проверить целевой контур по `docs/operations/production-access.md`. Secret location указан там, значения не выводить.
- Legacy evidence repo `/Users/antropophag/code/fmonitor` — read-only; source DB credentials `/Users/antropophag/code/fmonitor-2/.local/legacy-source.env`, не распечатывать. Primary private snapshots и scripts: `/Users/antropophag/.local/share/fmonitor-2/erp-factory-number-research-20261209/`: `source-snapshot.json`, `legacy-snapshot.json`, `calibration.json`, `bi_read.py`, `analyze.py`. Скрипты analysis исследовательские, не production реализации.
- Полного первичного decoder через доступные BI/K2 экспорты не найдено. K2 internal_id пусты; linked1C-MAIN отказал существующему service mapping, права не обходили. Эти отрицательные проверки повторять только если доступ/источник изменился.

### DaData и ранее оплаченный АП2027

- Подключение пользователь назвал **учёткой Заянца**. Проверено, что balance читался теми же credentials, что АП2027; API balance отдельно имя владельца не возвращает.
- Последний баланс: **99 075,60 ₽ на09.12.2026 15:46UTC**, не текущий баланс14.12. Официальный Clean price при проверке:0,20₽/запись. Проверить тариф/баланс перед paid run.
- **Нового разрешения тратить деньги на benchmark/mass cleaning в этой сессии не было.** Было разрешение проверить баланс. Старое paid разрешение на импорт АП2027 не переносить автоматически. Подготовить exact deduplicated batch, верхнюю цену и request cap; получить разрешение перед новым paid benchmark. Routine calls будущей системы идут только в рамках согласованной budget policy, без повторного согласования каждого запроса.
- Найденная цепочка credentials: `/Users/antropophag/.local/share/fmonitor-2/address-register-import/import-live-20261126/invoke-home-import.py` → чтение Dadata Authorization/X-Secret из legacy `application/controllers/Integration.php`. Читайте программно без вывода секретов. **Не запускать этот importer ради получения ключей** — он умеет запускать другие действия.
- Кэш/ответы прежней стандартизации: `/Users/antropophag/.local/share/fmonitor-2/address-register-import/import-live-20261126/saved-results/exports/` и `.../address-register-import/moscow-context-20261126/applied-results/exports/`. Там `dadata-accepted.json` и JSONL responses, подписи/evidence отдельно. Убедиться в exact keys/версии/области применения перед reuse.
- GET balance: `https://dadata.ru/api/v2/profile/balance`; Clean: `https://cleaner.dadata.ru/api/v1/clean/address`. API docs: https://dadata.ru/api/clean/address/ ; https://dadata.ru/api/balance/ . Поле house identity использовать по актуальному API contract: house-level `fias_id`/`house_fias_id` где реально присутствует; не предполагать, что Clean и Suggest возвращают одинаковый набор полей. UI Suggest не подменяет auto Clean.

## 7. Кодовые риски, которые нельзя потерять

- Effective заводской номер — legacy mirror + override `fm2_object_detail_edits`; explicit null перекрывает import. Новый writer не пишет только mirror и не создаёт вторую authoritative колонку.
- Manual details edit уже имеет RBAC/revision/CAS/history. System assignment требует truthful system actor, а не фиктивного пользователя. Общий transition owner/transaction protocol нужен manual и automatic путям.
- Equipment facts по object_id могут остаться от старого номера; защита binding lineage/CAS нужна и для позднего job A после смены A→B. История сохраняется, current чужие сведения не показываются.
- Bitrix documents читаются по effective номеру сразу: ошибка связи сразу покажет чужие документы. Factory assignment только mutually unique, пустое неподавленное значение, без автозамены existing.
- Writer census включает UI, training stops writer, immutable imports/backfills, legacy compatibility, restore. Не все writers проходят общий seam сейчас; unknown active writer блокирует auto на контуре до квалификации.
- Admin address corrections также меняют fingerprint matching; source refresh не затирает их историю, stale correction не применяется к изменившемуся адресу молча.

## 8. Состояние verification и следующий шаг

Root `harness.py state` прочитан14.12: active_binding отсутствует, CI/admission UNKNOWN, dirty planning WIP. Не использовать навязанный контекстом старый Docker-growth binding/PR как разрешение для этой задачи.

Предыдущий planning review: два раунда, accepted as roadmap with open prerequisites после узкой коррекции; [reviewv2](erp-factory-number-planning-review-v2-20261209.md). **Дальнейшие owner corrections14.12 им не покрыты.** Formal Gate1–5, RED, implementation, full CI, PR/merge/deploy не выполнены. Оба OpenSpec strict ранее VALID, не implementation approval.

Prepare предыдущих planned inputs fail-closed:
- source: `PROTECTED_CAPABILITY_OWNER_MISSING: app/InstallationProcess/ErpFactoryNumberCatalogSource.php`;
- mutation: `...FactoryNumberLinkApplication.php`.

До Gate2 зарегистрировать настоящие owners/consumers/verifiers в Quality Graph/suite inventory с независимой проверкой, затем заново prepare на exact source. Не обходить переименованием/исключением planned files. Добавить admin mutation/permissions/cache invalidation tests в новую acceptance matrix. Full local `make test`/`make verify` запрещены; focused local + один exact-source full GitHub CI по process. Root specs/RED, отдельный sol/low executor и independent required reviewers.

**Порядок старта новой сессии:** сохранить WIP/snapshot → прочитать actual AGENTS/current goal/этот handoff → сверить актуальный main/runtime без destructive действий → reconcile OpenSpec с этим scope (включая admin local corrections и экономную обработку) → source/target/cache characterization и root acceptance → ownership/prepare → RED/review → реализация bounded vertical slices. Для UI применить Impeccable и public exports `shlz-ui`. Реальные credentials, raw addresses и evidence остаются вне Git.

Текущая сессия уполномочена подготовить handoff/prompt, не реализовывать. Новая сессия, получив переходной prompt от пользователя, получает задачу реализации. Публикация/merge/deploy и live auto-write не разрешены заранее этим handoff. Оформлять draft PR только при соответствующем поручении; readiness/merge по обычным protections. Не наследовать deployment authorization посторонних задач из old current goal.
