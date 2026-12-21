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
