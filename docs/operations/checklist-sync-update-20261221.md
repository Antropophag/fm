# Чеклист при ожидающем обновлении — 21.12.2026

Простыми словами: после обновления сайта открытые вкладки удерживают прежний
офлайн-компонент. Совместимая работающая версия должна продолжать открывать
чеклисты и синхронизировать сохранённые действия без закрытия остальных вкладок.

## Контракт CHECKLIST-SYNC-UPDATE-001

Уточнение существующих RELIABLE-FIELD-OFFLINE-001 A3/A5/A8/A9, без смены
протокола или формата IndexedDB. Public seam: FMonitorFieldLifecycle.ready,
используемый открытием checklist session и подготовкой объектов.

1. Авторизованная страница с active worker protocol=3 и непустой generation
   проходит прежние проверки identity и открывает локальное хранилище, даже если
   следующий worker находится в waiting, installing или установка закончилась
   неудачей. Ожидание нового worker не должно задерживать совместимый active worker.
   Сценарий применяется одинаково к первой и последующим открытым вкладкам.
2. При отсутствии active/controller первая установка по-прежнему ожидает
   активации. Если зарегистрированный worker ещё activating, до его активации
   локальное хранилище не открывается. Если рабочий worker не отвечает, имеет
   несовместимый protocol, отсутствующую generation или redundant state,
   readiness отклоняется до открытия/миграции локального хранилища.
3. Совместимость не является подтверждением пользователя: tombstone, чужой actor
   или epoch mismatch требуют прежнего подтверждённого входа. Ожидающее обновление
   не обходит AUTH_REQUIRED. Никаких принудительных skipWaiting/clients.claim,
   reload, unregister или удаления CacheStorage/IndexedDB/очереди. Существующие
   pending операции/Blob сохраняются; изменение не создаёт серверных фактов.
4. Успешная readiness разрешает существующий session/sync flow; обычное ожидание
   обновления не отображается как «Ошибка синхронизации». Реальная
   несовместимость остаётся contextual error без глобального update banner.

5. Контракт выдачи public assets сохраняет HTTP status, Content-Type, Cache-Control,
   security headers и scope worker. Изменённые байты lifecycle закономерно меняют
   shell generation и отпечаток rendered worker; фиксированный oracle должен
   соответствовать новой проверенной сборке.

## Диагностика, маршрут и авторство

Owner сообщил ошибку во всех чеклистах fm.shlz.ru с домашнего ПК; logout/login и
reload с очисткой кеша не помогли. Локальный детерминированный репродуктор вызывает
production lifecycle, задавая compatible active + waiting: UPDATE_WAITING с точным
пользовательским сообщением. Тот же active без waiting проходит. Причина —
безусловный отказ до FIELD_RUNTIME_INFO; дополнительное ожидание installing
блокирует уже работоспособный active. Масштаб реального инцидента и состояние
конкретного браузера пока UNKNOWN; подтверждён общий воспроизводимый дефект.

Dedicated worktree: fmonitor-2-checklist-sync-update-error; base
5de98a207e7c60bfde8d52292a2f1ffd500ae667. Root — контракт и regression tests;
отдельный executor — минимальный production fix; независимый reviewer не автор.
Owner явно разрешил gpt-5.6-luna/low вместо недоступного sol/low в этой задаче.
Planner выбирает reviews/CI. Только bounded local checks, full matrix через
exact-source GitHub CI. Merge/production deploy отдельно не запрошены.

Область чувствительна к доступу к локальным данным и последовательности migration;
сохраняются compatibility/identity gates. Серверные права, replay, schema, финансовые
данные, импорты, deployment dependencies и backup format не меняются.
Проверки: lifecycle fault matrix; существующие production worker generation,
private-cache/logout и recovery tests. Полные evidence вне checkout:
/tmp/fmonitor-checklist-sync-update-error. Пользовательские данные не очищать.

## Дополнительное подтверждение и проверка исправления

Публичный asset https://fm.shlz.ru/pilot/assets/field-offline-lifecycle.js
считан21.12 без учётных данных. Репродуктор на полученных production bytes даёт
тот же UPDATE_WAITING при compatible active + waiting и проходит без waiting.
Production-read evidence: /tmp/fmonitor-checklist-sync-update-error/production-repro.log.
После исправления та же четырёхсценарная диагностика проходит.

Исполнитель: Luna/low agent fix_sync, изменён только lifecycle initialize.
Root автор regression matrix; independent reviewer Luna/low agent review_sync.
Gate3 approved: reviews/tests/checklist-sync-update-20261221.md.
Focused worker suite:17 lifecycle cases плюс прежние private-cache/generation tests;
recovery suite:18cases GREEN. Planner category checks: compose delivery/restart,
18 verification tests и59 architecture fixtures GREEN. Full local suite не запускался.
Браузерная проверка и independent final review фиксируются отдельными evidence.

## Разрешение поставки и уточнение проверки ресурсов

Owner21.12 явно разрешил после успешного CI слить PR342 и выложить через штатный
корпоративный GitLab на fm.shlz.ru. Это заменяет прежнюю границу no merge/deploy.
Сохраняются backup, штатная pipeline, проверка версии/health и данных.

Первый CI50831815484: e2e FAILED; полный inventory собирается до correction push.
Focused production cutover выявил старый pinned hash rendered checklist-sw.js.
Независимый расчёт из полного списка versioned shell assets воспроизводит baseline
47ee49f0 и candidate1f25f22b; единственный изменённый asset — lifecycle.
Proof: /tmp/fmonitor-checklist-sync-update-error/worker-fingerprint-proof.json.
Первый локальный запуск в integration profile также обнаружил два отсутствующих
SHLZ icon resources окружения. Повтор в browser profile (с полным public package)
оставляет ровно один отказ — worker fingerprint. Assertions HTTP/security не менять.

Correction authorship: root updates existing test oracle only; production fix и
17case regression остаются неизменными. Gate3 delta review подтверждает oracle
по независимому proof, затем final review. Для Gate3 baseline replay временно восстанавливает прежний production lifecycle
при новом тестовом oracle; после RED/review возвращаются точные ранее одобренные
байты реализации. Новое поведение не вводится.

## Полный inventory первого CI и смежный browser oracle

CI50831815484 завершён: ровно2 REGRESSION_FAILURE —
`yii2_admin_layout_001_test.php` (старое ожидание UPDATE_WAITING для совместимого
active+waiting и ошибочная трактовка любого active RPC как forced activation),
`yii2_production_web_cutover_001_test.php` (старый worker fingerprint).
`verify` и `Quality Graph` — производные от этих двух failures. Все прочие
исполняемые группы GREEN. Полные logs и inventory:
/tmp/fmonitor-checklist-sync-update-error/ci-first-failure-inventory.json.

Root корректирует browser oracle: compatible waiting ready, отдельный incompatible
waiting остаётся UPDATE_WAITING без глобального баннера, auth warning/hide сохранён.
Forced activation проверяется отсутствием сообщений именно waiting worker,
а разрешённый active runtime handshake проверяется отдельно. Геометрия, paging,
неизменность пользовательских фактов и все HTTP/security assertions сохраняются.
Production bytes не меняются; независимый delta review перед correction push.
