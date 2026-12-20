# Исправление нижней части таблицы ОТиЗ — 20.12.2026

Простыми словами: убрать дублирующий список кнопок решений/удержаний под расчётом и вернуть внутренние отступы панели страниц. Основание — скриншот владельца20.12.2026 17:41.

## Контракт OTIZ-TABLE-LAYOUT-001

GET /pilot/otiz/calculations/{id}, авторизованный пользователь, существующий расчёт.
1. В черновике решения и удержания открываются из соответствующих строк в обеих группировках. Под таблицей нет отдельного списка кнопок на весь расчёт; JSON-контексты и формы редакторов сохраняются.
2. Панель пагинации имеет внутренние отступы со всех сторон: минимум16px по горизонтали и12px по вертикали. Навигация и выбор строк доступны при1440px и390px, длинная навигация прокручивается внутри панели, документ не переполняется.
3. Смена страницы/размера, обе группировки, точная пара объект/получатель, открытие/закрытие редактора, preview/save и восстановление ошибок сохраняются. Открытие интерфейса не создаёт POST. Read-only расчёты не получают новых действий.

Bounded correction of established presentation. Root authors regression and implementation under AGENTS bounded-fix rule. Independent final review required; requested sol/low unavailable, owner model substitution question pending. No money/auth/domain/schema/adapter change; no migrations or writes to saved facts. Existing HTTP/browser journey covers persisted decisions and deductions; screenshot evidence and logs outside Git. No merge/deploy authorization inferred. Full local suite prohibited.

## Reproduction and prepared correction

`php tests/Yii2/yii2_otiz_settlement_v2_browser_001_test.php` reproduces both exact symptoms:33 out-of-table actions on11 objects, left/right insets0px and bottom2px, for objects/employees at1440/390px. Full host log `/tmp/otiz-table-layout-red.log`; screenshots `/var/folders/yc/548th18156s39y3kx0xc05tc0000gn/T/fm2-otiz-v2-browser-46d252745e7c`.

Proposed two-file implementation patch `/tmp/otiz-table-layout-proposed.patch` passes `git apply --check`; not applied pending planner-required preliminary review. Plan selects CRITICAL/full CI and gate3/final because delivery documentation paths classify as delivery-policy. Required reviewer model unavailable; owner substitution answer pending. Reviewer preparation attempts with raw log and absent structured evidence rejected; no approval claimed. Planner-profile RED capture initiated separately for valid structured evidence.

Owner explicitly authorized Luna for independent review in this session (20.12.2026). Reviewer `/root/layout_reviewer`, gpt-5.6-luna/low. Root remains bounded-fix author. First profile run reached exact intended assertions but ended UNKNOWN because root appended documentation while it ran; retained record1797777954847367000-2dcd3ff1d7be41e296d240a25dad625a. Recapture on frozen source is required; no false GREEN/RED claim.

## Implementation

Independent Luna Gate3 APPROVED: `reviews/tests/otiz-table-layout-20261220.md`, candidate58ce22a70e878280a4391582ba2d5fd1d0c19368acb7ec0d6db02c3634ee3552. Because planner retained preliminary route, separately tasked Luna executor `/root/layout_executor` applied only the two application files from the reviewed patch. Root authored the contract and regression; executor authored production change; reviewer authored neither. Previous root-implementation intention above is superseded by these actual authors. PHP lint and diff whitespace check passed. Impeccable detector returned[] findings. Editor JSON/operation identities/forms unchanged; contextual row buttons retained.

## Focused validation before final review

Host browser journey GREEN: `/tmp/otiz-table-layout-green.log`; desktop/mobile screenshots `/var/folders/yc/548th18156s39y3kx0xc05tc0000gn/T/fm2-otiz-v2-browser-148d3070afc6`. Both widths/axes satisfy insets and no detached actions. Existing preview/save, row targeting, page size and navigation journey passed. Error-recovery browser GREEN: `/tmp/otiz-table-layout-recovery.log`, fixture verified no financial fact changes. Visual inspection of desktop/mobile footer screenshots passed; no further UI correction.

Cutover initially failed exactly two asset byte expectations after CSS change (`/tmp/otiz-table-layout-assets.log`); root refreshed only pilot.css and dependent generated checklist-sw.js digest literals. Actual HTTP cutover check now GREEN (`/tmp/otiz-table-layout-assets-green.log`); no security/status/cache expectations changed. Planner category checks: pilot jobs Compose and verification planner18tests passed; architecture guard completing. Full local suite not run.

Profile candidate browser exceeded existing75second fixture deadline (record1797778613457957000-2f6a39c43906473cb2721246c00bb55d); no behavioral assertion failure was reported before timeout, host journey passed. Root reduced added regression overhead: one navigation instead of two, removed four extra full-page capture calls after retained host visual evidence. All four viewport/axis combinations and assertions remain. This is a new test source, not a same-source GREEN retry; limit unchanged. Architecture guard59tests also passed.

Second profile run reached final existing `verifyUnsavedApproval` then page.goto exceeded7000ms (record1797778757339970000-4894a9f3ea0340528c65c7d7bf80b3b2); new layout assertions had passed. Host journey is GREEN. Docker arm64/8CPU/8GiB shares memory with existing5.38GiB test DB; no unrelated containers/settings changed. Root gives fixture bounded container headroom: total75→120s, per-step7→15s; no functional assertions or application timeouts altered. This addresses observed test-environment timeouts, not a claimed performance improvement. Reviewer to validate this test-only delta explicitly.

## Final candidate

Independent Luna Gate5 APPROVED, no findings: `reviews/code/otiz-table-layout-20261220.md`. Exact reviewed source5304ae5cbd6da48ad2ebdbecd77582b72b829d5c10aaa98bd1ed75708e40654d; package20261220T150400Z-1de883e6b0; snapshot SHA256b023538c8d1977d38684b61407d3e02b5517aded913eed9270154a8182ea1c3d. Selected container browser GREEN record1797778939485495000-ef8491acc96e4384a2bdb7ac33b00907. All local focused checks now passed; historical source-drift/timeouts retained above. Post-review additions limited to this status paragraph and final review record. Draft GitHub PR/one exact-head full CI next; CI not yet GREEN, no merge/deploy. Two formal independent reviews (Gate3/final), no requested code corrections; extra review discussions covered screenshot-overhead and timeout test deltas.
