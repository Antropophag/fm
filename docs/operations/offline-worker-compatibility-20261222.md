# Совместимость подготовки оффлайн — 22.12.2026

Владелец поручил быстрый PR, GitHub CI и production deploy через корпоративный
GitLab, явно отменив повторный цикл проектных гейтов. Bounded correction;
root — автор регрессии и реализации. Сохраняются focused checks, exact-head CI,
штатная поставка с backup и независимая финальная проверка без gate-цикла.

## OFFLINE-WORKER-COMPATIBILITY-001

Существующий worker protocol3 без managed-cache команд не должен приниматься
новой страницей подготовки за поддержку этих команд. Публичный runtime handshake
добавляет capability `managed-field-cache-v1`; основной protocol3 и формат очереди
не меняются. Совместимый старый worker продолжает обычную работу checklist/identity.
Необязательная регистрация поколения клиента выполняется только при capability.

Подготовка перечня и чтение сохранённого списка проверяют capability до managed
RPC. При отсутствии/неверном списке capabilities отображается «Обновите ФМ2» и
предлагается закрыть все вкладки/окна приложения ФМ2 и открыть портал при наличии
связи. Это не ошибка пароля: оффлайн-экран не предлагает повторный вход только
из-за обновления. Поддерживаемый worker сохраняет прежний flow; реальный отказ
авторизации/подготовки не превращается в успех или требование обновления.

Не выполнять skipWaiting, claim, unregister, принудительный reload или очистку
данных. Pending операции/фото, identity/epoch, серверные права и история неизменны.
Глобальный баннер не возвращается. Schema/финансы/import/deploy dependencies не
затронуты. Меняются версии assets и штатный fingerprint worker.

## Воспроизведение

Chrome active147/build1bde63eb, waiting155/buildbde399b8. Реальный старый скрипт
возвращает protocol3, но не обрабатывает FIELD_SET_OWN_OBJECTS/FIELD_CACHE_STATUS.
Новый клиент через3000мс показывает «Подготовка не удалась». Два повтора3000/3001мс;
текущий worker отвечает2мс. После штатного переключения на155 перечень ready0,
включая reload. Evidence внеGit: /tmp/fm2-offline-diagnosis-20261222 и
~/Documents/FM2-launch-2026-12-21/notes/offline-preparation-diagnosis-20261222.md.

Регрессии: реальный worker handshake; очередь с пустым own-набором и старым
protocol3/неверными capabilities; совместимый managed worker; реальный отказ;
оффлайн-shell без ложного reauth; lifecycle старого active+waiting без unsupported
RPC, с сохранёнными identity проверками. Полный suite только GitHub CI.

## Проверка candidate

Регрессия сначала RED на unsupported FIELD_CLIENT_GENERATION у старого worker;
после изменения GREEN. Публичная очередь проверяет отсутствующие/пустые/неверные
capabilities, поддерживаемый worker и реальный отказ; shell — отсутствие ложного
reauth. 18 lifecycle cases, recovery18 и managed cache retention GREEN.
Focused browser: offline_indicator_001 и yii2_admin_layout_001 GREEN; production
web cutover GREEN. Новый worker fingerprint a7477844 вычислен независимо; алгоритм
на baseline воспроизводит прежний1f25f22b. Evidence /tmp/fm2-offline-diagnosis-20261222.

Независимая финальная проверка: Luna/low review_worker_compatibility, APPROVED,
без замечаний; reviewer не автор. Для продолжения того же checklist-update
исправления использована ранее разрешённая владельцем замена недоступного sol/low.
Дополнительный gate-цикл отменён владельцем; full local suite не запускался.

## Коррекция CI

Run50906520911: полный terminal job/log inventory сохранён вне Git. Fast FAILED:
два sql_ownership fingerprints на строках с UI token `update-required`, который
общая regex распознаёт как SQL UPDATE. SQL не добавлялся. Token согласованно
переименован в `refresh-required` в JS/CSS; checker и baseline не меняются.
Derived verify FAILED. E2E, integration1/2, governance и unit остановлены после
известного отказа для перехода к исправленному source; их статус CANCELLED,
не GREEN. Во всех собранных logs REGRESSION_FAILURE отсутствует. Новый commit
получает полный CI; старый запуск не используется как подтверждение приёмки.

Focused correction: make architecture-check (8rules + HTTP qualification),
worker regression, production web cutover и offline browser indicator GREEN.
Новый fingerprint0cc45c95; baseline oracle воспроизведён. Независимый reviewer
review_worker_compatibility повторно проверил только delta: APPROVED, findings0.
