# Test review: OTIZ-CALCULATION-PERFORMANCE-001

- Reviewer: independent agent `/root/db_design_audit`; inherited model fallback because the repository-requested `gpt-5.6-sol` is unavailable. Reviewer authored neither specification, tests nor application code.
- Test author: root.
- Reviewed source: `41f8ca6bfebade7acb0661903b42d56c6ef07f3c89e6d55e2b817ba5753d1f6a`; base `82d85023475faf1a31b02b65d340f9f5b09dba80` plus retained `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261220T112607Z-ef913e3679/snapshot/source.patch`, SHA-256 `98927775da986a25046d4cbd5d1f5660e2a8d20f14ceecc335925d67d4dfa640`. Specification and both test bytes match the prepared plan bindings; retained patch digest verified.
- Package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261220T112607Z-ef913e3679/package.json`; planner lane `CRITICAL`, required reviews `gate3`, `final`.
- Agreed scope: P1–P5 specification, two new performance regressions, inherited financial/evidence regressions and retained RED evidence. No implementation approval.
- Specification: `specs/OTIZ-CALCULATION-PERFORMANCE-001.md`.
- Public seams: `MariaDbNativePremiumInputs.forDate`, `OtizSettlementV2DraftBuilder.build/assertCurrent`, `OtizSettlementV2.createDraft/read/accept/deleteDraft`; existing replacement, refresh, export and payment consumers remain inherited regression obligations.
- Verdict: `APPROVED`.

## Findings and disposition

No blocking findings remain for implementation dispatch.

The initial bounded audit identified missing complete-builder query coverage, missing supplemental snapshot/freshness coverage, and missing partial-capture cleanup coverage. Root added these before this exact review package: all three findings are **fixed**. The first audit was preparatory feedback, not a prior approved Gate 3 verdict.

P1/P5: the fixture establishes a real canonical checklist entitlement through the existing HTTP inspection seam, then checks the complete native base-object value within the expanded cohort. Fixed clock and independently specified reserve arithmetic avoid timing-derived expectations. The saved-read fixture distinguishes exact employee case, object, source recipient and release status, retains all recipients, and verifies original response replay after deletion plus conflicting-payload rejection. These tests complement, rather than replace, existing financial expectations and the required private full-output comparison.

P2: native capture is bounded at 80 queries for 24 objects, builder capture at 120, and a 30-recipient reserve read at nine. Unchanged per-object supplementary reads fail the builder bound. Schema damage/repair is checked across calls to the same reader. Performance instrumentation must observe all builder capture reads, including native data: the configured Yii command class currently provides that observation route. A future adapter that bypasses it needs equivalent complete instrumentation, not an apparently lower count.

P3: concurrent committed updates during native selection test a stable capture and next-call visibility. The builder test does the same for workforce supplements. The old caller RR-view scenario explicitly requires fresh committed workforce to invalidate a saved canonical draft, while preserving the caller transaction and unrelated uncommitted sentinel. A partial read throws deliberately; transaction cleanup and reuse of the reader are checked afterward. Actual settlement lock order and lock-wait placement remain implementation/final-review obligations; these tests do not claim to execute a new two-process lock-wait race.

P4: creation must avoid immediately rereading its newly written full calculation row, while its response remains exactly equal to public read and old operation replay. Reserve aggregation has independently calculated expected remaining cents and excludes unrelated/case-mismatched/cancelled/draft releases. No mutable-reference receipt or historical format change is authorized.

Setup is isolated in disposable existing fixtures; only bounded focused tests were run by root. The reviewer read retained logs without rerunning the same RED. Earlier dependency/setup failures remain separate evidence and are not represented as the intended RED.

## RED evidence

Both records bind the reviewed executable source `8707821ee2fe215a1b0945067333403d3a942793bd51fd8b4a440f38332e306b` and exit 1 for intended missing behavior:

- `php tests/Otiz/calculation_performance_001_test.php`: record `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797765908199272000-afd7ae1aeab145489d7fee99d146a9a5.json`. Native 555 queries exceeds 80; observed builder supplementary reads 174 exceed 120; coherent native capture, configured native/supplement capture, and fresh supplemental workforce fail as intended. Caller preservation, failed-capture cleanup and schema revalidation already pass. Duration 33.40 seconds.
- `php tests/Otiz/calculation_read_performance_001_test.php`: record `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797765920033566000-9f6ea034cd0a41d186bfd1dd4e96d44a.json`. One immediate full-row reread instead of zero; reserve read 37 queries exceeds nine. Exact create/read/replay and reserve arithmetic already pass. Duration 20.93 seconds.

The baseline builder count above excludes native reads performed through its old separate mysqli connection; it is sufficient to demonstrate the supplemental N+1 failure and is not reported as the whole baseline query total.

## Required implementation and final evidence

No specification/test changes are required before implementation. This verdict does not waive:

- Candidate 501-object boundary evidence and code inspection proving at most 500 scalar IDs per parameterized IN group; not yet measured.
- Complete ordered baseline/candidate native and builder output comparison on the private 255-object clone, with fixed clock, plus measured build/create/read time, query counts and memory; candidate results remain pending.
- Focused inherited regressions selected by the prepared plan, especially `excel_inputs_001_test.php`, `reclamation_inputs_001_test.php`, `reclamation_deadline_001_test.php`, `contract_norm_consumers_001_test.php`, `deadline_transfer_certificate_001_test.php`, `native_admission_001_test.php`, `settlement_v2_db_001_test.php`, and the Yii settlement route tests.
- Existing `settlement_v2_rights_flow_001_test.php`, `settlement_v2_concurrency_001_test.php`, `reserved_shares_20261029_test.php` and `reserved_shares_concurrency_20261029_test.php` remain relevant to the selected full exact-source CI matrix: historical workforce, reattribution/retraction, paired documentary rights, immutable adjacent calculations, paid-frontier decisions, replay, reserve conservation and concurrent acceptance are not newly redefined here.
- Independent final review of the completed exact candidate, including source ordering/scalar types, prefix separation, error cleanup, actual DSN/options, transaction ownership and freshness after existing locks. Full local `make test`/`make verify` remains prohibited; required exact-source CI is pending.

Merge and deployment are outside the authorized task.



## Delta Gate 3 — direct Yii read ownership and P6 loading feedback

- Reviewer: `/root/db_design_audit`, independent of root specification/test authors and application executors; inherited model fallback as recorded above.
- Test/specification author: `/root`.
- Verdict: `APPROVED` for implementation of the bounded P3 correction and owner-requested P6 addition. Existing final-review finding remains open until its implementation is reviewed.
- Exact source: `1cbe116bfb1efbbfbe0580c7b7d57a818c40ef03bafc1dbc8f427671c58b0159`.
- Package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261220T120312Z-94037dd2a6/package.json`.
- Reconstructible source: base `82d85023475faf1a31b02b65d340f9f5b09dba80` plus that package's `snapshot/source.patch`, SHA-256 `6072a46bd46fc4f84a124fe1d18cb1f5d6eaa618ead977f3f2db8360634d064a`. Actual source bindings and retained patch digest verified.
- Harness gate3 `APPROVED` was recorded on this unchanged source at `2026-12-20T12:03:57Z`, reviewer `/root/db_design_audit`, author `/root`, plan SHA-256 `9c1c48eb3d010ea4bf4a612a70563ba3dfb63f748891e86679f4b4cb6c10c602`.

### Delta findings and traceability

No blocking test/specification findings remain. The initial P6 witness covered only creation; root added real rendered draft-refresh and accepted-calculation replacement forms before this package, fixing that preparatory coverage finding. Existing P1–P5 tests and initial Gate 3 history remain intact.

`calculation_connection_001_test.php` reaches the public native reader with configured Yii replicas and an active query-cache scope. It detects actual replica opening, rejects reuse of a stale cached row on the next capture, checks source preferences remain unchanged, and verifies owned transaction cleanup plus visibility/rollback of borrowed caller writes. The P3 refinement correctly distinguishes owned RR capture from an already-active caller transaction's existing isolation. The proposed `noCache()` followed by `prepare(false)` and then `queryAll()` is consistent with the installed Yii Command behavior: the already-prepared statement retains its master PDO and the command bypasses query caching without changing shared configuration. This is design review, not approval of unreviewed code.

The P6 PHP/browser witness uses actual rendered forms and browser validation. A final window bubbling listener observes whether application code already prevented the submit before the test holds navigation; the first valid submit must remain native, while a duplicate must already be prevented. This keeps the page inspectable without relying on Chromium's paused execution context during a pending cross-document POST. Separate real native POST/303 requests verify transport and exact date/CSRF/operation/revision/replacement-reason fields for create, refresh and replacement. No browser-injected state substitutes for application loading state.

The same bounded browser pass covers accessible visible status and aria-busy, invalid-date non-entry, disabled repeat submission, no fabricated percentages, desktop/mobile layout, reduced motion, pageshow recovery preserving pre-disabled controls, and JS-disabled native fallback. Screenshot inspection remains a final verification obligation; this RED review does not claim that a loader has been rendered successfully yet. Impeccable and motion-design guidance were read for this review; existing corporate Operate UI and the explicitly bounded inspection round remain the authority.

### Exact evidence reviewed

- Direct Yii connection regression: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797768130227820000-73009125d1fe44b58a1844d482706c6d.json`, `INTENDED_RED`, exit 1. Both actual replica escape and stale query-cache reuse are reported; fixture reaches its assertions.
- P6 browser regression: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797768130208698000-738a001f9d654ba397e7ca6cd0def5b4.json`, `INTENDED_RED`, PHP exit 255 with browser assertion `visible progress after valid native submit`, actual false versus expected true. Earlier DatePicker/fixture/navigation-driver setup failures are preserved separately and are not this RED.
- Existing capture regression: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797768130212546000-6054119de3474f00836f867b1d62fda8.json`, `GREEN`, native 24-object capture 21 queries; snapshot, caller preservation, freshness and cleanup assertions pass.
- Existing saved-read regression: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797768130239125000-ff8fb29471374f0b9720fed342960ffb.json`, `GREEN`, 30-recipient read eight queries; response/replay/reserve arithmetic pass.

The review inspected retained logs instead of rerunning identical checks. Application implementation, final independent review, selected exact-source CI and the bounded desktop/mobile screenshot inspection remain required; no merge or deployment approval is implied.
