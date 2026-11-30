# Search suggestions — delivery record

Owner request 30.11.2026: investigate latest feedback and fix. Primary correspondence stays outside Git. Contract: [SEARCH-SUGGESTIONS-001](../../specs/SEARCH-SUGGESTIONS-001.md). Worktree `fmonitor-2-mikryukova-search-kss`, base `b8eee46c4648d6c5d6669a631d4727b316bfa4a2`. Scope: read-only autocomplete on seven existing list surfaces, no financial formula/history changes. PR preparation is within repair scope; merge/deploy/outgoing email are not requested.

Root `/root` authored scope/spec/tests and boundary inventory. Separate `/root/search_seams` (gpt-5.6-sol/low) implements. `/root/search_gate_review` (gpt-5.6-sol/low) independently reviews. Two Gate3 completeness returns led to a full root acceptance-matrix rebuild; all five findings are fixed and Gate3 APPROVED. Exact snapshots, RED evidence and dispositions: [test review](../../reviews/tests/SEARCH-SUGGESTIONS-001.md).

Kss was already correct: canonical V2 nonnegative daysLate and max(0,10000-100*daysLate) produce 1 for early/on-time and 0 after at least100 late days. Focused existing `excel_calculation_001`, `reclamation_deadline_001`, `mikryukova_workbook_001` and `settlement_v2_corrections_integration_001` all passed; last includes canonical1/0.5/0 and numeric XLSX coefficient. No recalculation or money patch is needed.

Setup corrections retained separately: locked Composer dependencies installed; task-owned disposable MariaDB tmpfs created; working-case test fixtures given their required assignment orders. Two exact mapped REDs then failed at the intended absent JSON responses. Repeated RED executions after source/test-matrix changes bind new snapshots; raw diagnostics were not treated as RED. Logs/evidence live in the external delivery harness store.

Planner selects full CI and Gate3/final because new asset boundary mappings and control-queue integration touch registered sensitive paths. The new browser consumer is explicitly assigned the existing pinned browser profile; this is dependency mapping, with no test weakening. Local full make test/verify is prohibited and has not run. Implementation, focused GREEN, independent final review and exact-source CI are pending. No live stand changed.


Implementation-stage fixture corrections (root, acceptance unchanged): registered queue-fixture orders now have nonempty registration numbers, required by the existing installer-utilization projection; literal Cyrillic query values in guest/denial HTTP requests are percent-encoded so the PHP test server accepts valid HTTP. These fix setup defects reached after the original intended RED; the final reviewer must explicitly validate the delta against the approved Gate3 snapshot. Earlier category runs exited0 (18 planner tests,59 architecture tests, jobs Compose), but harness classified them UNKNOWN because the executor changed source concurrently. They are retained as diagnostics and will be repeated on frozen source; runtime-storage was GREEN.


Implementation complete by `/root/search_seams`; direct main HTTP/browser and saved-calculation tests GREEN. Root visual inspection found an input-level focus outline clipped inside the existing rounded SHLZ field; executor moved the ring to the field wrapper. Test focus observation now checks the focused input or its actual control wrapper. Another root browser-fixture correction targets the effective hidden status input rather than the disabled native select supplied by SHLZ. These preserve all behavior expectations and are part of final independent test-delta review. Final frozen-source planner checks, adjacent offline regression and Gate5/CI follow.


## Final local result — 30.11.2026

Independent [final review](../../reviews/code/SEARCH-SUGGESTIONS-001.md) APPROVED candidate `3a0e513acdc1ea46ac30818fb67c1ea95eca75fc3e6ccbe74670ed2f22dbea94`, package `20261130T075712Z-819e3d5660`; no open findings. All seven planner checks GREEN, architecture-check GREEN, isolated pinned offline browser25/25 GREEN. Initial final-run snapshot attempts overlapped architecture guard's temporary source fixtures and were UNKNOWN; only affected main/inspection wrappers were repeated after the guard finished and both passed. Prior concurrent native offline readiness timeout remains retained without a claimed definitive cause; isolated frozen pinned run is GREEN. Final desktop/mobile captures live outside Git at `/tmp/fm-search-desktop.png` and `/tmp/fm-search-mobile.png`.

Post-Gate3 fixture/URL/SHLZ/focus-observation corrections and explicit browser-profile mapping were independently accepted without weakening expectations. Authorship and original RED lineage are preserved. Two Gate3 returns, third Gate3 approved; first final review approved. Exact committed-source full CI is next; no overall admission/merge authorization is implied. No stand deployment or outgoing email occurred.


## Full CI correction

Run46378599405 at58aa2ea8 failed four regression consumers: explicit focused-profile roster, production asset fingerprints, construction-control document overflow at1032px, and a picker browser assertion racing JSON/DOM rendering. The complete primary/aggregate failure inventory was collected and every failure inspected before correction push. Original logs remain external. [Correction contract](search-suggestions-ci-repair.md), [Gate3](../../reviews/tests/SEARCH-SUGGESTIONS-CI-001.md) and [final review](../../reviews/code/SEARCH-SUGGESTIONS-CI-001.md) preserve the evidence.

The only additional production change is the901–1180px toolbar stack/wrap rule. Exact expected roster and asset bytes stay strict; the new public JS is covered; picker assertions wait for their existing rendered predicate. All8 correction checks are GREEN. Gate3 and final review approved without returns. Corrected source requires a new full CI run; prior failure is not erased or relabeled. Kss and all other domain behavior remain unchanged.
