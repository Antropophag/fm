# Верстка пользователей и интеграций — 20.12.2026

Простыми словами: собрать страницы пользователей в компактный блок, убрать второй вертикальный скролл таблицы и упорядочить состояние интеграций в существующем стиле shlz-ui.

## Контракт ADMIN-LAYOUT-001

Авторизованный администратор открывает GET /pilot/admin/users или /pilot/admin/integrations.
1. Номера страниц пользователей находятся рядом (промежуток не более16px), текущая страница обозначена; переходы сохраняют поиск, статус и роль. Пагинация имеет внутренние отступы минимум12px. На одной странице25строк таблица не имеет собственной вертикальной прокрутки; горизонтальная прокрутка на узком экране остаётся внутри таблицы.
2. Интеграции сгруппированы по источнику: документация Битрикс с очередью/попыткой/успехом и историей; кадры с попыткой/успехом и несопоставленными работниками; ERP с попыткой/успехом и диагностикой; фоновые ошибки отдельно. Между разделами минимум24px, внутри единые отступы минимум16px. Состояние и пояснение результата читаются отдельными строками.
3. При1440,768и390px документ не имеет горизонтального переполнения; широкие таблицы прокручиваются внутри, без вертикального лимита. Пагинация доступна с клавиатуры; каждая очередь сохраняет остальные page-параметры.
4. Формы добавления, поиск, фильтры, редактор пользователей и все данные интеграций сохраняются. Неизвестность, ошибка, отсутствие запусков и успешный пустой результат остаются разными состояниями. GET не запускает обмен и не меняет факты; права, CSRF, экранирование и источники данных неизменны.

5. По дополнительному поручению владельца20.12 глобальное уведомление об обновлении офлайн-компонента не вставляется поверх каждой страницы ни при ожидающем worker, ни после активации новой версии. Обычная работа не перекрывается; UPDATE_WAITING продолжает отклонять offline-ready, контекстные индикаторы/сообщения стройконтроля сохраняются. Нельзя принудительно активировать worker, перезагружать страницу, очищать cache/очередь или скрывать предупреждение об изменении учётной записи.

## Маршрут

Bounded PRESENTATION correction of established behavior; root authors regression; separate sol/low executor authors implementation under AGENTS bounded-fix rule. Independent final review by separate sol/low agent; planner owns required reviews. No schema, financial, auth, domain, persistence, adapter or deployment changes. Existing isolated HTTP/browser fixtures cover rights, escaping, read-only integration facts and user forms. Full local suite prohibited; focused local checks and exact-source CI. Merge/deploy not requested. Evidence outside Git. Dedicated worktree fmonitor-2-users-integrations-layout; base64ffc4f32964118234512a7dda6e65ed26589628.

## RED evidence

`php tests/Yii2/yii2_admin_layout_001_test.php` reproduces separated page links, nested vertical scroll and insufficient pagination padding at1440/768/390px. `/tmp/admin-layout-users-red.log`. `php tests/Yii2/yii2_integration_status_001_test.php` reproduces disconnected integration summaries/details; `/tmp/admin-layout-integrations-red.log`. Initial test selector errors corrected before intended RED. Dependencies installed from unchanged Composer lock. Planner selected preliminary review and separate executor because delivery records/registry are governed paths; actual implementation will be delegated after independent Gate3.

## Расширение и первое ревью

Owner добавил постоянный глобальный offline update banner. Причина: lifecycle вставляет его в body и при waiting, и при уже активированном FIELD_UPDATE_READY. Исправление ограничено глобальной презентацией; worker/protocol/identity/offline readiness не меняются. Gate3 первый возврат: накапливать все integration геометрические ошибки, проверить каждый pager и sibling параметры, отдельные строки статуса/деталей, все четыре секции и однозначное authorship. Все пять замечаний включены в пересмотр тестов; первичные failed logs сохранены.

## Реализация и проверка

Gate3 APPROVED: `reviews/tests/admin-layout-20261220.md`; root authored contract/tests, separate `/root/layout_executor` (gpt-5.6-sol/low) authored five application files; independent `/root/layout_assessment` (same model/effort) authored neither. Users consume shared pagination, no capped table wrapper; five columns fit desktop. Integrations use four consistent source groups, deployed stylesheet instead of CSP-blocked inline CSS, responsive summaries, bounded horizontal tables, independent page parameters. Global lifecycle banner removed only; UPDATE_WAITING/authentication/data protection unchanged.

Focused host browser GREEN: `/tmp/admin-layout-users-green.log`, `/tmp/admin-layout-integrations-green.log`; users screenshots `/var/folders/yc/548th18156s39y3kx0xc05tc0000gn/T/yii-user-access-3fa929ce5c47`, integrations `.../yii-user-access-fc9a381fdf3a`. First batched visual pass found stretched status pills and pager specificity; executor corrected both in one batch. Final confirmation captured with prepared GREEN below. Impeccable detector returned[] findings. Existing user create/activate/role/block/unblock/filter/logout flow, Bitrix read-only status matrix, shared pagination, FIELD-CACHE-RETENTION worker suite all passed (`/tmp/admin-layout-user-flow.log`, `admin-layout-documents.log`, `admin-layout-cache.log`). Planner-required Compose,18verification tests,59architecture tests and runtime storage passed.

Cutover initially reported exactly two expected asset digest mismatches (pilot.css and generated checklist-sw.js); complete failure inventory in `/tmp/admin-layout-assets.log`. Root refreshed only these digest literals from actual HTTP asset responses; response/cache/security expectations unchanged. Final cutover check log `/tmp/admin-layout-assets-green.log`. No local full suite. Early profile RED is valid supplemental evidence; matching direct-command RED was retained because this plan maps direct PHP argv. First test author review returned once for matrix completeness; all five findings fixed before implementation. Final review and exact-source GitHub CI follow; no merge/deploy.
