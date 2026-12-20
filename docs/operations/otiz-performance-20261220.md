# ОТиЗ: производительность полного расчёта — 20.12.2026

Owner requested one PR containing all justified optimizations, technically correct DB interaction without overengineering. Dedicated worktree fmonitor-2-otiz-batch-performance; base82d85023475faf1a31b02b65d340f9f5b09dba80. Contract OTIZ-CALCULATION-PERFORMANCE-001.

Root owns scope/spec/regression tests/benchmarks. Separate executors own application changes; independent reviews per planner. Requested gpt-5.6-sol unavailable in available tools; inherited model used for agents, without claiming requested model. No local full make test/verify. Draft PR and exact-source CI authorized; merge/deploy not requested. Navigation and production remain unchanged.

Baseline/reproduction completed in preceding analysis: native35s,6533queries; metadata-only experiment3.84s with identical complete result digest. Full baseline and candidate capture/persistence/reading measured on private clone. Evidence remains outside checkout. Current status: contract/planning, tests and implementation pending.

## Implementation and measured result

Root authored both public regressions, private benchmarks and contract. `/root/capture_executor` authored native/builder/read-capture and shared validation changes; `/root/settlement_read_executor` authored settlement create/read reuse and reserve aggregation. `/root/db_design_audit` independently approved Gate3; exact package/source and RED evidence are in the test review. Implementers did not change tests.

Private-clone server path (build → createDraft → read, fixed20.12.2026 clock): 255 input objects,219included,2reserved recipients. Baseline33.554/3.061/0.305seconds, total36.920; candidate0.929/2.563/0.257seconds, total3.748 (~9.85x). Peak221216768→154206208bytes. Complete input plus result (only generated calculation/event IDs normalized) are byte-identical: SHA2566c623b523af18b359538eeacc97dbae00d7762d6ab85be6db1f12edfb6ad7196. input9979785/projection10014097bytes unchanged. Outer rollback verified calculation/operation/event counts unchanged. These are local clone API timings, not a production/browser latency guarantee.

Synthetic scale1/24/501objects:20/20/30native queries; maximum IN length500. The executable24-object work fixture has21queries (baseline555); reserved read30recipients has8queries (baseline37). Frozen clock/snapshot, concurrent source commits, fresh workforce after caller RR snapshot, caller-owned writes/rollback, schema revalidation and failure cleanup pass.

Focused evidence: both new regressions; deadline_transfer_certificate_001, reclamation_inputs_001, contract_norm_001, excel_inputs_001, settlement_v2_builder_001, settlement_v2_rights_flow_001; settlement_v2_db_001, reserved_shares_20261029, settlement_v2_corrections_integration_001. Architecture8rules and HTTP qualification PASS; verification-planner18tests PASS. Full local suite not run. Final independent review and exact-source CI remain pending at this checkpoint.

Evidence directory `/tmp/fm-otiz-analysis-20261220`; executor logs remain outside Git. Preserved setup failures: copied vendor initially linked navigation autoload (fixed by local copied dependencies/autoload); parallel fixture observed intermediate schema-helper parse error (fixed/linted before successful rerun); baseline clone had old16MiB packet and CLI128MiB memory defaults (benchmark uses production-compatible64MiB packet/512MiB diagnostic memory, original test-server packet saved for restoration). No production configuration was changed. Metadata-only prior experiment is diagnostic, not shipped SQL interception. Additional logging experiment showed no latency benefit, so no unrelated global logging change.

Design choices: domain rows batched, one fresh owned committed RR capture for native+supplemental facts, actual Yii connection cloning preserves DSN/options and avoids replica/persistent-session reuse. No-op freshness skips capture. Existing financial locks/current admission unchanged. Shared pure validators retain evidence checks; PDF chunks are processed one revision at a time to bound blob memory. Raw snapshot/receipt formats remain compatible; immutable replay keeps its saved response. No indexes, schema migration, persistent cache, background jobs or historical rewrite required by measurements.

## Final review correction and owner UI extension

Independent final review of73e7d0d5 requested one P2 correction: direct Yii native reads may choose a replica/cache outside raw master snapshot. Main builder benchmark path already pins master and bypasses cache. Root adds a dedicated configured-slave/cache witness; executor corrects explicit command routing without altering caller isolation. Owner additionally requested an in-style loading indicator in this same PR; P6 records native submit, accessibility and recovery requirements. Impeccable/motion-design used; existing corporate design preserved. Updated Gate3/then final review cover the combined correction and UI delta. Previous benchmark/evidence remain historical, not blanket approval of new paths.

## Combined final candidate

Direct Yii correction now scopes configured commands with `Connection::useMaster`, `noCache()` and `prepare(false)`; this also pins Yii diagnostic SQL quoting, which otherwise could open a replica. New connection witness passes configured replica/cache and borrowed transaction cases. No caller isolation/settings are changed.

Owner-requested loader implemented by `/root/settlement_read_executor` in exactly register view, otiz.js and pilot.css. Root browser witness passes actual create/refresh/replacement forms, validity/duplicate/payload/303, originally-disabled controls on pageshow, reduced motion and JS-disabled native POST. Desktop1440/mobile390 inspected together once, no correction required; Impeccable detector returned[] findings. Screenshots remain outside Git in fixture artifacts. Test-driver setup attempts (date picker, policy fixture, Chromium pending-navigation inspection) were preserved and excluded from valid RED; the approved witness holds native submit after application listeners, then independently verifies native transport.

Final source benchmark after the connection correction: build0.9575s/create2.6590s/read0.2445s, total3.8610s versus baseline36.9205s (~9.56x). Peak154206208bytes; complete normalized bytes/digest still exactly match baseline. Rollback verified. Temporary test-server packet setting restored to16777216; production untouched. The full local suite remains unrun. Final review and one exact-source GitHub CI follow this checkpoint.

## Продолжение поставки и CI — 20.12.2026

Владелец явно поручил merge PR332 и production deploy через корпоративный GitLab. Используем normal protected merge и штатный serialized job с backup; сохраняем обе Git-истории и production volumes/configuration.

Первый exact-head CI50623596467: Integration2 выявил два test-only дефекта. `selection_http_flow_001_test.php` искал today во всей странице; today2026-12-20 совпал с fixture plan_finish_date, поэтому проверка сужена до template-helper time и дополнена отдельными metadata assertions для нового/предыдущего нарядов. Cutover asset oracle обновляет ровно три pinned digest (CSS, served OTIZ module и зависимый generated SW). Оба падения воспроизведены локально; application/source semantics не изменены. Это bounded correction установленных тестов: author root, независимый final reviewer db_design_audit. Полные исходные CI/RED logs вне checkout в `/tmp/fm-otiz-analysis-20261220/`. Остальные CI failures проверяются до push.
