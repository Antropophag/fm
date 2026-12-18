# Test review: ASSIGNMENT-ORDER-DOCUMENT-TEMPLATES-001

- Reviewer: Codex, independent Gate 3 reviewer
- Test author: root
- Reviewed source: base `614e42fd54ed65be905e2070c2414b5e5b376882` + retained snapshot `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261216T081859Z-d46c153ffa/snapshot`, candidate source `f61f7e3cb10060fac55d1bac37afb1ee1010d1945e78b81d5091da9c921782c7`
- Agreed review scope / prior findings disposition: first review; full A1-A8 contract, changed/new tests, verification mapping, source facts, RED evidence, public seams, concurrency/replay/security, fixture reachability, and baseline compatibility
- Specification: `specs/ASSIGNMENT-ORDER-DOCUMENT-TEMPLATES-001.md`
- Public seam: `ContractNormApplication::record`, `MariaDbContractNormReader::find`, `AssignmentOrderTemplateApplication` generation/download, PDF/HTML renderers, Yii object card, `MariaDbNativePremiumInputs::forDate`, and explicit recalculation
- Red evidence: four prepared records at candidate source `f61f7e3c...`; the observed first failures are the intended missing norm/template/owner/consumer behavior. Integration environment `2b183b28...`, executable source `e37770be...`. All records have `end_fixture: UNKNOWN` and no fixture-reachability probe. The rendering record also has no acceptance id, command id, or acceptance purpose.
- Source facts: the three supplied DOCX/XLSX hashes match `sources/manifest.json`; owner decisions reviewed as final: AP-only N, no date inference, missing N blocks new PDF/premium, inclusive `start + N - 1`, shared card/premium source, immutable old history.
- Verdict: `CHANGES_REQUESTED`

## Findings

1. **HIGH — A1-A6 acceptance mapping materially overclaims document coverage.** `openspec/changes/update-assignment-order-templates/verification-input.json:38-45` maps all A1-A6 to `tests/InstallationProcess/assignment_order_document_templates_001_test.php`, but assertions at lines 12-21 cover only selected phrases/dates, one removed worker, and a page count. They do not prove the complete primary clauses 1-6.2.3, the complete change form, all 13 ordered columns, grouped headings/list title/two signatures, leading-zero tab number, organization-form derivation, logo/footer, repeated headers/signature placement, or passive PDF without links/scripts required by contract lines 17, 21, 25-27, 39, and 43. The prepared RED record for this test is also not bound to `A1-A6-rendering` (`acceptance_id`, `command_id`, and `purpose` are null). **Fix:** split traceability by acceptance; add evidence-derived assertions or stable structural snapshots for both full forms and the exact appendix, PDF passive-object checks, and retained visual review artifacts; capture mapped acceptance RED evidence.

2. **HIGH — Fail-closed corrupt-source behavior is not covered through public consumers.** `tests/InstallationProcess/contract_norm_001_test.php:34` corrupts only `days` in the latest event and checks only that the reader throws. `tests/AssignmentOrderComposition/contract_norm_template_001_test.php:12-24` and `tests/Otiz/contract_norm_consumers_001_test.php:14-21` never prove template generation returns `dependency_unavailable` without bytes/events, or premium/card consumers return `CONTRACT_NORM_INVALID` without falling back to an older norm or plan dates. **Fix:** corrupt the latest evidence chain/metadata and exercise generation, card, and premium public seams; assert exact diagnostics, no fallback, and full mutation neutrality.

3. **HIGH — Replacement dependency failures required by A2/A4 are absent.** `tests/AssignmentOrderComposition/contract_norm_template_001_test.php:20-24` exercises only a valid accepted predecessor. Missing previous external number/date (`previous_order_metadata_missing`), ambiguous linkage, and predecessor read failure (`dependency_unavailable`) are not tested, including the no-PDF/no-new-facts guarantee. **Fix:** reach each failure through `AssignmentOrderTemplateApplication`, assert exact reason codes and an unchanged complete snapshot.

4. **HIGH — A8 mapping names explicit recalculation and immutable financial history without exercising them.** `openspec/changes/update-assignment-order-templates/verification-input.json:66-72` promises the explicit recalculation seam, but `tests/Otiz/contract_norm_consumers_001_test.php:16-21` only uses native inputs, calculation, snapshot publication/read, and card. It does not invoke `MariaDbTrainingOtizRecalculation`, test allowance/reclamation finish over the inclusive contract finish, or prove old payouts, closures, prior calculation inputs, and snapshots stay unchanged. **Fix:** add real explicit-recalculation cases for AP N versus conflicting plan dates, missing/invalid N refusal, exact provenance, allowanceFinish, and byte/fact-identical historical financial records after N changes.

5. **MEDIUM — The promised console adapter is not reachable in tests.** `tests/InstallationProcess/contract_norm_001_test.php:23-26` directly instantiates `ContractNormImportApplication`; it cannot prove controller/config registration, normalized JSON parsing, preview-by-default, or explicit apply plus actor enforcement. **Fix:** invoke the actual console command/config boundary for preview, apply, malformed input, and replay.

6. **MEDIUM — A7 authorization coverage is incomplete.** `tests/Support/ContractNormFixture.php:7` grants both permissions globally to role 1; `tests/InstallationProcess/contract_norm_001_test.php:14-16` checks one unrelated actor and inactive user/role, but not active wrong-role actors, each permission missing independently, or both allowed FKR/manager roles. **Fix:** cover the complete role/permission matrix and assert denial creates no facts.

7. **MEDIUM — The “exactly one native case” integrity requirement is untested.** `tests/InstallationProcess/contract_norm_001_test.php:16` checks a nonexistent object only. It does not cover zero or multiple case resolution for an existing object. **Fix:** seed ambiguous/missing native-case mappings and assert fail-closed rejection/dependency failure with no event.

8. **MEDIUM — A7 validation and evidence-chain checks are partial.** `tests/InstallationProcess/contract_norm_001_test.php:12-13,34` omits 255/256-character boundaries, actor changes under the same request id, malformed revision/`previousEventId`/object identity/provenance in the latest event, and per-row adapter result visibility. A reader validating only `days` could pass. **Fix:** add boundary, fingerprint, full-chain corruption, and row-result assertions through the public owner/reader/import seams.

9. **MEDIUM — Full fixture reachability is unproven.** Each RED stops at its first assertion; all four records report `end_fixture: UNKNOWN` and no reachability boundary/probe. Therefore later concurrency, replay, history, rendering, and consumer assertions have not been shown executable on the prepared source. **Fix:** provide separate matching `FIXTURE_REACHABLE` evidence or another planner-supported reachability proof for every mapped acceptance, without weakening the intended RED.

10. **LOW — The dense one-line fixtures obscure security and concurrency review.** `tests/Support/ContractNormFixture.php:7-11` and `tests/InstallationProcess/contract_norm_001_test.php:28-33` compress commands, worker lifecycle, locking, and cleanup into long statements with abbreviated names. **Fix:** extract named helpers and expand the race setup/cleanup so the asserted lock and identity boundaries are auditable.

## Required changes

Resolve findings 1-9, recapture exact mapped RED plus fixture-reachability evidence, and request a new independent Gate 3 review. Finding 10 should be corrected while touching these fixtures because it directly affects reviewability of the sensitive concurrency/security test.

## Root disposition after first review — 16.12.2026

1 fixed: full source-derived clause oracle, all13columns/ordered row/grouped HTML headings, tab padding/labor form, logo/footer, passive inspector, continuation headings and signatures after last row. Visual inspection is Gate5 evidence after implementation, not a pre-implementation claim. Typed mapped command evidence added.
2 fixed: corrupt latest provenance/chain exercises generation and premium/card (503, no fallback) with all-table neutrality.
3 fixed: missing external metadata, broken canonical original link and read failure exercise generation with exact refusal/no facts. Date itself is schema NOT NULL on signed revision; broken/missing signed revision is dependency_unavailable rather than a fabricated nullable production date. Renderer invalid metadata remains rejected.
4 fixed: existing complete training-recalculation public preview/apply/paid graph regression is now acceptance-mapped and consumes explicit AP norms4/20/48. Added missing/invalid norm refusals and all non-event tables unchanged on norm recording. Existing snapshot/reclamation regression remains in consumer frontier.
5 fixed: real bin/yii contract-norm/import preview/default, missing actor, apply/replay and malformed JSON assertions.
6 fixed: manager/FKR, active wrong role, disabled user/role, each missing permission and actor fingerprint change.
7 fixed: legacy object without native case and damaged unique native mapping, exact no-write checks.
8 fixed: Unicode255/256 boundaries, chain/provenance/object mutations, visible row results.
9 fixed: declared fixture-only probes before target assertions and separate exact-source FIXTURE_REACHABLE runs required for all mapped acceptances.
10 fixed: named multi-line source helpers and extracted race lifecycle/cleanup. Remaining dense legacy test style is existing repository convention; critical new race helper is expanded.

Baseline test oracles were migrated from the retired date-derived source to explicit synthetic AP facts; former planned-date invalidity no longer overrides valid AP evidence. No test creates a product fallback. Root authors all specification/tests/fixture changes; code remains untouched pending re-review.

Environment correction: run-in-profile does not forward FMONITOR_FIXTURE_REACHABILITY; the first probe attempts therefore ran normal RED and are retained as REGRESSION_FAILURE evidence, not successful probes. For the new exact-source candidate, native host PHP plus a dedicated tmpfs MariaDB compose project fm2-disposable-hritov-tests is used. It preserves the same test argv between RED and probe and forwards the marker normally. Planner v1 commands legitimately omit typed command IDs: _validate_evidence checks their null identity and binds exact argv, source, executable source and environment. Null IDs are not unbound evidence; no fake typed prefix or policy weakening is introduced to satisfy the review wording.

## Second review and full matrix rebuild

Independent second review of source7fff96fd returned CHANGES_REQUESTED for two remaining A1/A6 gaps; all other dispositions were accepted. Root rebuilt the complete document matrix instead of treating isolated keywords as a whole-form witness: oracle now includes both full headings, introductions, every source clause, exact signer and entire cancellation sentence; normal packets assert3A4pages with portrait/portrait/landscape, large packets assert continuation headings/rows/signature order. A1 initial metadata+21clauses+signer, A2 change metadata+23clauses+exact signed reference/failures, A3 ordered13leaf columns+groupings+crew/IDs, A4 independent inclusive values/missing/invalid, A5 generation/download/history/auth, A6 normal/large/passive/images/footer, A7 source owner/CLI/validation/rights/concurrency/chain, A8 card/native/new explicit reprice/history all have explicit witnesses. Visual every-page inspection remains Gate5 completion evidence. Final third review must inspect this complete candidate and the exact two-finding delta; no approval is inferred.

## Third review and stronger document observation

Third review requested section-scoped signer, effective orientation/page3appendix, exact leaf heading sequence/units, precise card units and permissive grammar handling. Root replaced combined-text checks for those boundaries with page/content-object observation (Rotate included), order-only complete signature block, exact HTML header grid with producer group, card norm-field DOM/value+unit and corrected source-equivalent grammatical wording in the oracle. This is a revised observation approach, not another keyword-only approximation. All other previously accepted matrices remain intact. No implementation approval inferred.

## Gate3 approved source and integration delta

Fourth independent review APPROVED candidate52ff228ee450d626bcb2adf5a51dac2c68cba43eeacfb199caec47ff877559f1; all five exact-source RED/probe pairs validated. Review result and retained snapshot: `~/.local/share/fmonitor-2/hritov-templates-20261216/gate3-review-r4.txt` and package20261216T084809Z-effb2c4d24. Harness approval recorded2026-12-16T08:51:51Z.

Subsequent root-only regression updates replace obsolete planned-date/status/byte-layout expectations, seed explicit synthetic AP facts, count generation events separately from source events and use an INSERT trigger for persistence-failure tests so norm evidence stays readable. Integration identified actual missing activation validation and unsafe ambient/uncertain commit acknowledgment; new A7 cases capture those failures in retained norm-validation-red.log / norm-durability-red.log and pre-fix prepared snapshots. These are additional witnesses for the already specified authority, replay and durability contract, not new product semantics. Final reviewer must independently review this test delta and current complete implementation before publication; original Gate3 approval is not asserted current for the delta.

## Independent Gate 3 test-delta review — 16.12.2026

- Reviewer: Codex; reviewer authored neither specifications/tests nor implementation
- Base: `614e42fd54ed65be905e2070c2414b5e5b376882`
- Reviewed prepared snapshot: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261216T095909Z-5847b4b121/snapshot`
- Reviewed pre-report source: `450219841b48adcfbe5109a9cb05a4f41c51b875bad967aa5d16c099fe09e188`
- Reviewed executable source: `6eb6d1859c504fe99fbf16122d21e45efe82bfa40c5f9d5b87dfea76bc35075c`
- Retained RED: `norm-validation-red.log` proves an invited identity previously wrote a norm; `norm-durability-red.log` proves the owner previously acknowledged work inside a caller-owned transaction. Pre-fix source snapshots are bound by `fix-prepare.json` and `durability-fix-prepare.json`.
- Current coverage: activation state and full authorization neutrality; ambient-transaction refusal; commit-acknowledgment uncertainty with durable replay recovery; rollback/persistence failure neutrality; request fingerprint/replay/conflict; revision serialization; chain/provenance corruption; whole-batch validation and row results.
- Evidence interpretation: planner-v1 null command/acceptance IDs are supported by exact argv/source/executable/environment binding and are not a finding. The browser fixture omission and concurrent recovery probe are followed by isolated exact-source GREEN rechecks. The Compose smoke is interrupted and remains a required CI obligation, not local GREEN.
- Findings: none.
- Verdict: `APPROVED` for the independent Gate 3 test-delta review.
