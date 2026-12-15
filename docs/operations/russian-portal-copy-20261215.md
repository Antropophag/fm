# Русский интерфейс портала — 15.12.2026

Владелец поручил исправить английские подписи во всём пользовательском портале одним быстрым PR без серии гейтов. Это ограниченное исправление представления; root пишет реализацию и проверки. Независимая финальная проверка отдельным агентом сохраняется. Предписанная sol/low недоступна среди моделей инструментов; reviewer использует доступную унаследованную модель.

## Критерии

- Паспорт объекта показывает русские подписи для известных полей, включая импортированные; неизвестные внутренние имена не становятся подписями. Значения и история сохраняются.
- Пользовательские страницы, вход/восстановление пароля, сообщения и справка используют русский текст. Исключения: административные страницы, собственные имена продуктов, форматы файлов, адреса почты, введённые пользователем данные.
- Внутренние API/поля/коды и права не меняются. Проверяется реальный рендер Yii без базы и focused checks; полный локальный make test/verify запрещён.
- Один draft PR в GitHub; merge/deploy не входят в поручение.

## Проверки

Проверено:
- `php tests/Yii2/russian_portal_copy_001_test.php`: PASS. До исправления реальный Yii-render воспроизводил ошибку `Russian passport label: Год` (expected true, actual false). После — все подписи/идентификаторы, unknown-field fallback, все стадии входа и восстановления, справка.
- `node tests/Yii2/russian_portal_errors_001_test.mjs`: PASS; русские сообщения и форматы сохраняются, английские native/сохранённые ошибки получают русское сообщение, пустые состояния не меняются.
- `node tests/Yii2/reliable_field_offline_worker_001_test.mjs`: PASS — faults/identity, generation/privacy, совместимость до обновления базы.
- `node tests/Yii2/reliable_field_offline_recovery_001_test.mjs`: PASS, 17 случаев.
- `php tests/Yii2/offline_indicator_001_test.php`: PASS, 7 browser-сценариев. Первоначальный прогон выявил отсутствие нового presentation helper в test double; fixture теперь использует настоящий helper из store, загруженный вместе с mock одним init script.
- `python3 tests/Yii2/runtime_help_001_test.py`: PASS, 5 HTTP-проверок.
- Синтаксис изменённых PHP/JS, focus contract, Impeccable detector и `git diff --check`: PASS. Просмотрены desktop/mobile login и паспорт; скриншот входа в справке переснят из реального view.

## Независимая проверка и границы

Root — автор реализации и регрессий. Агент `/root/portal_audit` независимо проверил весь diff и заключительный delta: APPROVED, открытых замечаний нет. Два P2 (старые ожидания plain error/локатор входа) и P3 (порядок init scripts) исправлены. Модель reviewer унаследована, точный runtime ID недоступен; developer identity Codex/GPT-6, не sol/low. Одна итоговая проверка с одним корректирующим delta; дополнительной gate-серии нет.

Root role package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261215T073048Z-b5b2413a11/package.json`. Planner выбирает full CI; полный локальный suite не запускался. Формальная reviewer-package admission без сериализованных mapped evidence не пройдена; по явному поручению владельца не превращаем оформление gate в блокирующую серию. CI до публикации UNKNOWN, после PR запускается штатным GitHub consumer, без дополнительного dispatch. Не объявляем отложенные gates GREEN.

Аудит охватил действующие пользовательские Yii views, helpers/controllers, клиентские сообщения/офлайн и справку. Административные поверхности, бренд/форматы и пользовательские значения не переводились. Живой production не изменён и не использовался для тестовых записей.

Исходная база: `637924a49746b45f4dba6b7baf1f99f43f34a526`. Просмотренный source snapshot (app/public/tests/catalog, без этой служебной записи): `/tmp/fmonitor-russian-copy-preview/reviewed-source.patch`.


SHA-256 snapshot: `ab0e78d8955330c04d171db92ff2b8ae1a9fcd17cc6d7dc4c4798edf991feb88`.

## Продолжение до production — 15.12.2026

Владелец: «Доведи до готовности. Зеленый СИ - мердж, далее выкладка на прод через МР в гитлаб». Это отменяет исходное ограничение на merge/deploy для текущей поставки. GitHub — Antropophag; GitLab — ts.grishin, серверный deployment job. Корпоративный production fm.shlz.ru; dev не заменяет production.

CI run49489002533 обнаружил отсутствие внешнего shlz-ui checkout в unit job при новом тесте русских подписей. Локально воспроизведено с `FMONITOR_SHLZ_UI_ROOT=/nonexistent/fmonitor-russian-copy-test php tests/Yii2/russian_portal_copy_001_test.php`. Unit oracle теперь подменяет только PreopeningAssetBundle пустым базовым AssetBundle через штатную конфигурацию Yii assetManager; реальные views и все проверки текста/значений сохраняются, внешние assets остаются под существующей e2e проверкой. Тот же reproducer — PASS после исправления. Полный failed-job inventory собирается до следующего push.

В e2e том же run найден единственный устаревший locator `Если для этого email` в `email_password_browser.mjs`; обновлён на русский текст `Если для этой почты`. Сценарий первого пароля, восстановления и отзыва сессии сохранён. Другие e2e проверки в этом run прошли.

Integration (2/2): единственный failure — статические hashes `checklist.js`/`checklist-sw.js` в production web cutover contract, изменившиеся из-за переведённых сообщений и версии offline assets. Обновлены два accepted hash; status/cache/MIME/security headers, route/no-write/security assertions сохранены. Новые bytes подтверждены CI HTTP responses и локальным вызовом штатного asset controller.

Полный failed-job inventory первого CI собран до push: unit (новый render fixture), e2e (старый recovery locator), Integration (2/2) (два JS hashes), Integration (1/2) (два ожидания того же нейтрального recovery текста в password_recovery_001_test.php). Verify и опубликованный Quality Graph закономерно красные вследствие этих четырёх тестов, отдельных ошибок в них нет. Все четыре причины исправлены; production-код относительно860a3b36 не менялся. Исходные логи, inventory и разрешение владельца сохранены вне Git в `~/.local/share/fmonitor-2/russian-portal-production-20261215/`. Runtime safe-error correlation уже PASS в первом CI. Независимый reviewer одобрил исправления unit fixture, browser locator и двух hashes; заключительный delta ожиданий recovery также APPROVED, открытых замечаний нет.
