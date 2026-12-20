# Final review: OTIZ-CALCULATION-PERFORMANCE-001

- Reviewer: independent agent `/root/db_design_audit`; inherited model fallback because the requested `gpt-5.6-sol` is unavailable. Reviewer authored no application code, specification or executable tests.
- Application authors: `/root/capture_executor` and `/root/settlement_read_executor`. Specification, tests and benchmark author: `/root`.
- Verdict: `APPROVED` for the reviewed candidate. No blocking findings remain. Required exact-source CI is still pending; this is not PR readiness, merge or deployment approval.
- Reviewed candidate: `d939a06bc1431e3dff3a37f9fd8ca05c0f3c743145d13a52fcdf129515c80100`.
- Base: `82d85023475faf1a31b02b65d340f9f5b09dba80`.
- Reviewer package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261220T121025Z-6fc1d3f92c/package.json`.
- Retained reconstructible patch: the package's `snapshot/source.patch`, SHA-256 `4dbcc7c4fce5bead028180bad02b0f1f0ca7126a4673cc4621508c695b9449fe`. Source bindings and patch digest were verified before approval.
- Harness final approval recorded at `2026-12-20T12:11:22Z`, reviewer `/root/db_design_audit`, author `/root/capture_executor+/root/settlement_read_executor`, plan SHA-256 `0640899beb57ef1293719d9d1f267d61ab6014c9b0920bd190ea98ae033da013`. Approval was recorded before adding this review document; this document is the only reviewer-authored checkout addition afterward.

## Review history and prior findings

Initial Gate 3 and the P3/P6 delta Gate 3 are retained in `reviews/tests/OTIZ-CALCULATION-PERFORMANCE-001.md`. The latter approved source `1cbe116b` with two genuine new REDs and two unchanged GREEN regressions. Earlier fixture/dependency/date-picker and browser-driver setup failures remain historical evidence, not intended RED.

The first final review of source `73e7d0d5f3be374c9e36f69c057f31801f2bd5643132a958f7e3005d0ab25b72` returned **CHANGES_REQUESTED** with one P2 finding: standalone native Yii reads started a raw master-PDO snapshot but could still open a configured replica and use query-cache results, because Yii did not register that raw transaction as its own managed transaction. The main builder capture already disabled replicas/cache and was unaffected.

Disposition: **fixed** in `MariaDbPremiumInputRows::query()`. The entire Yii command creation/preparation/query is scoped by installed `Connection::useMaster()`, uses `noCache()`, and prepares explicitly against master with `prepare(false)`. This includes parameter quoting for diagnostic SQL, which could otherwise open a replica before execution. Installed Yii restores the previous slave-enable behavior on normal return, Exception and Throwable; source connection preferences remain unchanged. The new configured-replica/cache public regression demonstrates fresh data and preserved caller ownership. No prior findings remain open.

The owner added P6 loading feedback to this same PR after that review. It received a separate bounded delta Gate 3 before application implementation. Review covered that additional UI/test/spec scope without reopening unrelated financial behavior.

## Reviewed behavior and boundaries

P1–P3: domain rows are loaded in parameterized groups of at most 500 scalar IDs, with per-case/object ordering retained for evidence reductions. Shared contract-norm, certificate and reclamation reducers retain chain, stored-byte and metadata validation rather than inventing alternative financial rules. Attribution indexing removes repeated scans without changing canonical order or scalar normalization. Schema readiness is scoped to the capture, with damage/repair visible on subsequent calls. PDF chunks are checked one revision at a time; blob memory is bounded by the existing per-document limit, while work naturally still depends on document count and byte volume.

Builder/buildReplacement/assertCurrent use one fresh committed RR capture for native facts and supplements, freeze the clock, clear per-call state, and restore the original builder connection on all exits. Yii cloning preserves actual DSN/options and configured commands while avoiding replica/persistent-session reuse. Capture begins after the existing caller locks when invoked for financial freshness; it does not reuse an older caller RR view. Relevant object scoping reduces replacement/freshness work without changing saved rights. Existing admission, frontier, operation replay and financial write/lock methods remain authoritative.

Standalone native reads own RR only when no transaction exists. With an already-active mysqli/Yii transaction they borrow its existing read-view/isolation semantics, including READ COMMITTED, and neither commit nor change it. This is now explicit in P3; blanket coherence is not claimed for caller-controlled RC transactions. Builder freshness has the separate fresh-capture guarantee above.

P4: creation and mutation reuse computed projection data for the response instead of rereading full blobs; persisted projection bytes still define the content hash. Saved read selects only the reserve descriptor from input JSON. Reserve consumption is aggregated once for the exact saved recipients while preserving binary employee identity, source/object/status scope and integer amounts. The locking reserve-consumption path used by financial commands is unchanged. Operation receipts remain stored original responses; replay does not follow mutable calculation references. No schema/index migration, historical rewrite, persistent cache or background-job system was added.

P6: the register loads the existing versioned module. The loader is limited to native create/refresh/replacement forms, adds local live status and aria-busy, leaves payload inputs enabled, suppresses duplicate submits and restores only controls it disabled on pageshow. Native validation and POST/redirect remain in charge; there is no fetch/poll/retry conversion or fabricated progress percentage. CSS uses existing corporate tokens, a small transform spinner and a reduced-motion static alternative. Retained desktop/mobile screenshots were inspected together: status is readable, fits the incumbent layout and has no new clipping. Detector output is `[]`. No further visual correction was required.

## Verification evidence inspected

All four mapped records bind the final reviewed source and are GREEN:

- Connection ownership/cache: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797768570230047000-8da003b157ea42a7829cea7534e0554f.json`, exit 0, 30.27 seconds.
- Native/builder capture: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797768570239845000-01439a78ea3f4c578da0c243f32c4075.json`, exit 0, 33.01 seconds. All eight snapshot/performance/cleanup/schema/caller assertions pass; native 24-object capture uses 21 queries versus 555 baseline.
- Saved read/create/replay: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797768570250308000-76016f4090f74f8fbe77564420bd2292.json`, exit 0, 30.38 seconds. Exact response/replay/reserve arithmetic pass; 30-recipient read uses eight queries versus 37 baseline.
- Loading browser: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797768570218730000-6b1c6b76794349f492aea752d46d3240.json`, exit 0, 33.18 seconds. Actual rendered create/refresh/replacement forms, valid/invalid submit, duplicate prevention, exact native payload/303, pageshow recovery, reduced motion and JS-disabled fallback pass. Latest artifacts: `/var/folders/yc/548th18156s39y3kx0xc05tc0000gn/T/otiz-loading-c43ca513a5`; the retained first successful desktop/mobile round inspected by root and reviewer is `/var/folders/yc/548th18156s39y3kx0xc05tc0000gn/T/otiz-loading-14b10d9e3a`.

The delivery record also retains author/root results for the eleven focused legacy/performance files, architecture and HTTP qualification, and 18 verification-planner tests. Inherited rights/workforce/document pair/retraction/corruption/admission/payment/reserve/concurrency obligations remain selected for exact-source CI. Reviewer inspected retained evidence rather than rerunning identical local checks; no full local `make test`/`make verify` was run.

Private-clone evidence under `/tmp/fm-otiz-analysis-20261220` was checked directly. Complete baseline and final normalized scenario files are byte-identical (20,734,120 bytes), SHA-256 `6c623b523af18b359538eeacc97dbae00d7762d6ab85be6db1f12edfb6ad7196`. Only generated calculation/event identifiers are normalized. For 255 input/219 included objects, final build/create/read is 0.9575/2.6590/0.2445 seconds, total 3.8610 versus 36.9205 baseline; peak memory is 154,206,208 versus 221,216,768 bytes. Both logs contain `ROLLBACK_VERIFIED`. Synthetic 1/24/501-object capture uses 20/20/30 queries with maximum IN length 500. These are local clone API measurements, not guaranteed production/browser latency. Production was unchanged; the delivery record records restoration of the temporary local test-server packet setting.

## Remaining delivery conditions

Create/keep the PR as draft until required exact-source CI and feedback gates pass. Before committing, root must compare application/spec/test bytes with the reviewed snapshot and account for this added review document. New code/test changes require delta review. This approval does not authorize merge, deployment, or bypass of unknown live admission/enforcement state.
