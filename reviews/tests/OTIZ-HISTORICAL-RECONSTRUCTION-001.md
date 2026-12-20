# Gate 3 test review: OTIZ-HISTORICAL-RECONSTRUCTION-001 R6

- Reviewer: independent agent `/root/reconstruction_audit`; authored none of the reviewed specification, OpenSpec artifacts, test, fixture, or implementation
- Test author: root orchestrating agent
- Reviewed source: candidate source `83feab65803119c76987d093dec277e26864e1bc5473d9d7fce80b7990ad0aa2` over base `da72369cc0d5aeb86af4259d4a1f967e6c7f31a0`
- Reviewer package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261220T160935Z-227990a6f0/package.json`; verification plan SHA-256 `397ce931022a92b6646f1497c502aaa3e16e7bc1082bb25252780d5d9508696f`
- Agreed review scope: **R6 only** — authorization to implement the read-only historical PDF/JPEG listing and download interface. R1–R5 private reconstruction manifest, arithmetic, operational adapter, rehearsal and production readiness are excluded and receive no approval here.
- Specification: `specs/OTIZ-HISTORICAL-RECONSTRUCTION-001.md` SHA-256 `7007b788d21c9545ec9e05fa3f6cc224ece97ca086b829f16ee416c299ae085e`
- OpenSpec: proposal `fa2694a2efa0fa1bcd82a40b31adb4c4dd2f5d97a623ae9db37d2d2f695ecfaa`; design `88d07f587e12fa719bfb283b5ddfae99d224d9da6471041a5d28270cf1af1fb5`; tasks `35f2287c32a7c11742d9cb465930453e911c26a31209a4b080fbb5b15a0926e5`
- Test: `tests/Yii2/historical_otiz_documents_001_test.php` SHA-256 `21cbf802a34d63b2398edafb6a0ea37f3e0580ef2da017917d58932b3bcd01dc`
- Public seam: authenticated Yii HTTP calculation page plus `GET|HEAD /pilot/otiz/calculations/<calculation>/objects/<object>/documents/<sha256>`, backed by `HistoricalOtizDocumentEvidence::listing/download`
- Retained RED: `php tests/Yii2/historical_otiz_documents_001_test.php`; record `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797782926536971000-63f80d8aefb2457fa51b20659c87dc8e.json`; exit `255`, `INTENDED_RED`. The fixture starts successfully and the first authenticated historical download returns current-production `404` instead of required `200`.
- Verdict: `CHANGES_REQUESTED`

## Findings

1. **BLOCKING — the current-certificate separation witness uses the same bytes and SHA as the historical document.** The historical evidence event stores `$pdf` and SHA `$sha` (`tests/Yii2/historical_otiz_documents_001_test.php:9-18`), then the current `DeadlineTransferCertificates` fixture submits that same `$pdf` (`:20-21`). An implementation that incorrectly resolves download bytes from the current certificate store by SHA can satisfy the exact body/hash assertions. R6 explicitly requires historical event ownership and preservation of the current certificate pointer. Seed a different current-certificate PDF with a distinct canary/hash and prove the historical route returns only the event-owned historical bytes/metadata while the current certificate remains independently readable and unchanged.

2. **BLOCKING — accepted-only admission and stable event binding are not sensitive.** Both seeded calculations are `accepted` (`:15`); no draft/cancelled calculation carries otherwise valid historical metadata and is rejected. The corruption matrix changes hash/size/base64/MIME/filename (`:34-35`) but never changes `event_type`, payload `kind`, or `stableLocator`, and the happy path does not prove that metadata locator resolves the exact one event rather than a global SHA scan. Add draft/cancelled refusal and tamper cases for wrong event type, wrong kind, wrong/missing locator, malformed JSON, metadata/event locator mismatch, and duplicate object metadata. Every case must fail closed without falling back to current certificate rows or another calculation/object.

3. **BLOCKING — the no-mutation oracle cannot prove the promised read-only boundary.** `$before` is captured at `:23`, but the test itself later updates the evidence event repeatedly and inserts/deletes a duplicate (`:34-38`). The final row fingerprint can return to equality while the table `AUTO_INCREMENT` frontier has changed. It also hashes only selected table rows, not their schema/frontiers. Split route verification from deliberate corruption setup: snapshot rows, `SHOW CREATE TABLE`, and AUTO_INCREMENT immediately before ordinary/denied GET/HEAD/method requests and compare immediately afterward. Run corruption cases in a separate fixture or take a new baseline per case, including frontiers, so a hidden write cannot be masked by test-owned mutations.

4. **BLOCKING — HEAD, MIME/signature, and visible-source expectations are incomplete.** Happy HEAD asserts only status and empty body (`:29`), not the required Content-Type, Content-Length, attachment, private/no-store and nosniff parity. The corruption matrix does not exercise PDF/JPEG signature mismatch (PDF bytes declared JPEG, JPEG bytes declared PDF, truncated JPEG/PDF), although R6 requires whitelist plus signature validation. The page only proves raw `<Микрюковой>` is absent (`:30`); an implementation that omits `sourceLabel` entirely passes despite the requirement to show the email source. Require escaped source text to be present, exact safe filename/disposition behavior, full HEAD header parity, and signature-mismatch cases for both supported media types.

5. **SCOPE ADJUSTMENT REQUIRED — the prepared change/package is broader than this Gate 3 authorization.** The package contract and verification plan name the full `OTIZ-HISTORICAL-RECONSTRUCTION-001` change and include existing R1–R5 evidence, while this review was explicitly requested for R6. Keep the same contract if desired, but regenerate the corrected package with the R6 test command explicitly identified as the Gate 3 subject and record R1–R5 private-manifest evidence as context only. Do not interpret existing settlement GREEN or a corrected R6 approval as operational approval of R1–R5, the external reconstruction manifest, production application, or final review.

## Assessment

The test already covers substantial R6 behavior at the correct public seam: real PDF and JPEG bytes, authenticated success, cross-object/calculation/hash not-found behavior, forbidden parity, mutating-method rejection, current-certificate table row preservation, corrupt/duplicate evidence refusal, listing without base64, page link, and log canary absence. Expected bytes and headers are independently constructed, deterministic, and the retained RED is caused by the absent route rather than setup.

The findings above remain material because a wrong source owner, non-accepted calculation, locator fallback, hidden read mutation, incomplete HEAD implementation, omitted source label, or MIME/signature confusion can still pass. These are sensitive evidence/privacy boundaries and belong in Gate 2 before implementation.

## Required changes

Correct findings 1–4 as one test-matrix update, retain fresh exact-source intended RED, and regenerate the R6-scoped reviewer package as described in finding 5. Request independent Gate 3 rereview before implementing the interface. R1–R5 remain outside this verdict.

---

## R6-only correction rereview — 2026-12-20

- Reviewer independence: unchanged; this reviewer authored none of the corrected test/specification/package.
- Corrected candidate source: `1f160993ea1151e7a793dfce8760d1c2084f874465b8fbea3f41877a79b3d0c6`
- Corrected package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261220T161335Z-83ad9211af/package.json`; verification plan SHA-256 `b28044f520c5c802d11aaf4c4541eec9f884d51a6911893d973c4d88bad9cb7e`
- R6-only verification input: `openspec/changes/full-historical-calculation-reconstruction/verification-documents-input.json` SHA-256 `431a3b95c520982f9b57d7e49fadbc8dc007d943fd6bf727562933666f53fa1f`
- Corrected test: `tests/Yii2/historical_otiz_documents_001_test.php` SHA-256 `ff1ae6b6334ff7a9e1f4cfce56f3788a68a69919028c03ec36f95f79cc587dd9`
- Fresh RED: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797783191692125000-d5c2f0bbe9e64f8a882c2e1c15f67b40.json`; exit `255`, `INTENDED_RED`. Fixture setup succeeds and the first authenticated route request returns the current missing-route `404` instead of required `200`.
- Rereview verdict: `CHANGES_REQUESTED`

### Prior findings disposition

1. **Resolved — historical/current source ownership.** The current certificate now uses distinct PDF bytes and a distinct SHA (`tests/Yii2/historical_otiz_documents_001_test.php:20-21`). Exact historical bytes at the historical SHA cannot be supplied by that current certificate.

2. **Resolved for accepted-only and event identity; integrity sensitivity remains below.** Draft/cancelled/deleted statuses are refused, and event type plus stable locator mismatches are exercised (`:41-43`). Duplicate event evidence remains fail-closed (`:38-39`).

3. **Resolved — read-only observation.** Every HTTP call independently fingerprints complete protected rows plus `SHOW CREATE TABLE`, which includes AUTO_INCREMENT state, before and after the call (`:22-24`). Deliberate fixture mutations occur outside those per-request snapshots. Direct application reads receive their own before/after fingerprint (`:44`).

4. **Partially resolved — happy HEAD/UI/header behavior is complete, but corrupt-resource validation is not independently sensitive.** HEAD requires exact success-header parity, the escaped source must be visibly present, attachment/header controls are checked, and valid PDF/JPEG downloads are covered (`:26-31`). The remaining blocker is below.

5. **Resolved — package scope.** The prepared plan change is now `historical-calculation-document-downloads`, with the one R6 test and required Gate 3/final reviews. R1–R5 remain context only and receive no approval.

### Remaining complete finding

1. **BLOCKING — all corrupt byte/MIME/filename cases can pass without validating bytes, signatures, MIME, or filename.** The loop at `:36` mutates only the event payload. The calculation object's `historicalDocuments` metadata remains the original valid metadata. Therefore every bad resource also creates a projection/event metadata mismatch. An implementation that checks only metadata equality and returns `503` on mismatch—but never strict-decodes base64, verifies size/SHA/signature, validates PDF/JPEG type, or rejects traversal/CRLF filenames when metadata and event agree—passes every corrupt case.

   Add matched-corruption fixtures that update both the saved projection metadata and the event payload consistently, then request the new matching SHA/path where applicable. At minimum cover: internally consistent invalid-PDF bytes declared PDF; internally consistent invalid-JPEG bytes declared JPEG; PDF bytes consistently declared JPEG and JPEG bytes consistently declared PDF; and projection/event filenames both containing traversal and CRLF/control input. Each must return `503` without bytes/header injection/log leakage and preserve the per-request database fingerprint. Keep separate mismatch tests for hash/size/MIME/filename/locator divergence. A malformed JSON event should also fail closed independently.

### Rereview decision

Gate 3 remains `CHANGES_REQUESTED` for R6. The correction substantially strengthens the matrix and closes four prior findings plus package scope. The remaining integrity case is explicit R6 behavior and can otherwise be false while the suite is GREEN. Correct it as one bounded test delta, retain fresh exact-source RED, regenerate the R6-only package, and request rereview before implementation. R1–R5 are still outside this decision.

---

## R6-only full integrity rereview — 2026-12-20

- Reviewer independence: unchanged; this reviewer authored none of the rebuilt test/specification/package.
- Final reviewed candidate source: `0a2e75e87e8201b8ced3289791e8114745071d56e1f138a14ca71a31ce89fe52`
- Final R6-only package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261220T161735Z-8a5fa77778/package.json`; verification plan SHA-256 `bc8b9fa434a1f41d43d7f20890f948ed4559f2d4d17c08eb1f86f05ca5d66581`
- Final test: `tests/Yii2/historical_otiz_documents_001_test.php` SHA-256 `7e166fc83e23355918d533f83003e1fc8dd96e5b534c3b253053723a94c57ea8`
- Fresh exact-source RED: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797783419204150000-390d28879d3149399dc2b3729fe2e9e3.json`; exit `255`, `INTENDED_RED`. The isolated fixture reaches the authenticated route and fails solely because current production returns route `404` instead of required `200`.
- Final bounded verdict: `APPROVED`

### Remaining finding disposition

1. **Resolved — matched corrupt resources now require real integrity validation.** The rebuilt matrix changes both projection metadata and evidence payload to the same invalid identity (`tests/Yii2/historical_otiz_documents_001_test.php:37-59`). It covers internally consistent non-PDF bytes declared PDF, non-JPEG bytes declared JPEG, PDF/JPEG MIME crossings, unsupported HTML, traversal and CRLF filenames, bad declared size/hash, and malformed base64. URLs use the matched declared hash. Metadata equality alone can no longer satisfy these `503` expectations.

   Malformed event JSON and malformed saved projection JSON are separate failures (`:60-61`). The earlier mismatch matrix remains intact (`:35-36`), so both divergence and internally consistent corruption are covered. Every request retains the per-call rows/schema/AUTO fingerprint, no response exposes the historical canary, and the final log scan remains.

### Gate 3 assessment

- Traceability: PASS — all expectations map to R6 accepted-only listing/download, evidence ownership, integrity, RBAC, method and read-only requirements.
- Public seam: PASS — real Yii HTTP calculation and download routes plus the public application listing/download owner.
- Expected-value independence: PASS — PDF/JPEG bytes, hashes, metadata, corrupt variants, headers and authorization outcomes are constructed by the root-authored test rather than copied from implementation.
- RED specificity: PASS — setup, fixture data, current-certificate decoy and authentication succeed; first missing route is the intended production gap.
- Rejected cases: PASS — cross-object/calculation/hash, accepted status, event kind/type/locator, duplicate evidence, malformed JSON, metadata mismatch, matched byte/signature/MIME/filename corruption, denied actor and mutating methods.
- Determinism/isolation: PASS — task-owned fixture, fixed timestamps, exact source record, per-request database/schema/frontier fingerprint and unconditional cleanup.
- Sensitivity: PASS — a status-only route, current-certificate fallback, global SHA lookup, metadata-only validator, unsafe filename/header implementation, bodyful HEAD, unauthorized disclosure, or hidden read mutation cannot satisfy the matrix.

### Final Gate 3 boundary

**APPROVED for R6 only.** Gate 4 may implement the minimal read-only `HistoricalOtizDocumentEvidence` listing/download owner, Yii routes and calculation-page links required by R6. The approved test expectations must not be weakened or changed without a fresh Gate 2/3 cycle. Final independent code review and the R6 exact-source verification plan remain required.

This approval does **not** approve R1–R5, the external paid-attribution snapshot oracle, the private reconstruction manifest/adapter, production application, deployment, or the overall historical reconstruction. Those remain separate work and evidence.
