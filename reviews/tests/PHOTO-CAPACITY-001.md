# PHOTO-CAPACITY-001 — Gate 3 test review

- Reviewer: `/root/reviewer` (independent of the root test author)
- Reviewed source: prepared working-tree snapshot, base `94b244a1` plus the uncommitted candidate files listed below
- Prepared package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261221T113456Z-3b1738f434/package.json`
- Package SHA-256: `10dde81724fb295793e27ce1b078a795814801613bcedc7c9a26474fcbf52b20`
- Normative contract SHA-256: `50a9efd40ea742cc3c84fe7d6a9f2e3962efc383a0f4edc5597e504b494adc5b`

## Verdict: CHANGES_REQUESTED

The tests cover useful HTTP contention, replay/revoke, browser queue, and thumbnail paths, but they do not yet cover the complete A1–A5 contract. These are blocking before implementation and resource conclusions.

## Findings

1. **BLOCKER — A1/A2 bucket matrix is incomplete.** `tests/Yii2/photo_capacity_001_test.php:20-76` loops only over sections `[0,1]`; section 2 is used only for the oversized-header/64MP check. The contract requires each bucket `0..7` to independently admit 150, reject 151 without facts, replay/revoke correctly, and exercise the 149 concurrency race. Add the complete loop (or an explicit independently justified matrix) for all eight buckets, including zero and an ordinary section, and assert each bucket’s active count and object total.

2. **BLOCKER — A3 terminal-status reservation matrix is absent.** `tests/Yii2/photo_capacity_browser_001_test.php:58-93` checks one accepted receipt and a pending revoke, but never creates or verifies `discarded`, `superseded`, `rejected`, or `conflict` operations. An implementation could count any of these as reservations and still pass. Construct each status through the public queue/receipt path and assert it does not reserve a slot; separately assert a pending revoke never releases one. Keep the durable150 quota distinct from any bounded unsaved-recovery cap.

3. **BLOCKER — the browser acceptance does not prove all gallery sections or all 150 originals.** `tests/Yii2/photo_capacity_browser_001_test.php:13-20` seeds 120 rows only in section 0, and `photo_capacity_browser.cjs:38-43,78-92` checks section-0 links and then uploads general photos. A regression that renders or links sections 1–7 incorrectly passes. Seed/produce representative 150-photo galleries in every section (at minimum one full ordinary section plus section 0, with explicit per-section href/original identity assertions), and assert the 120-history/30-new path’s exact section and original mapping.

4. **BLOCKER — large-raster fixtures are not resource-safe evidence.** `tests/Support/PhotoCapacityImages.php:5-10` creates an 8000×8000 true-color GD image before the renderer under test runs; the thumbnail test does this for JPEG, PNG, and WebP. This can consume hundreds of MiB and fail due to fixture setup or the 96 MiB GD guard, rather than proving bounded production-like rendering. Replace with externally prepared/streamed fixture bytes or a bounded fixture generator, and retain separate measured evidence for decoder peak memory, process concurrency, timeout, and cleanup. The browser test’s `createImageBitmap` monkey-patch measures only JS call overlap (`photo_capacity_browser.cjs:12-20`), not the required hardware/resource measurement.

5. **MAJOR — A4 header rejection is not independently checked for all accepted formats and corruption.** `photo_capacity_thumbnail_001_test.php:10-22` tests an oversize PNG header and valid JPEG/PNG/WebP, but the browser path mutates only a JPEG SOF and there is no damaged-header/invalid JPEG/PNG/WebP public preparation assertion. Add format-by-format malformed and >64MP header cases, prove the decoder is not invoked, and assert the documented clear/retryable errors.

6. **MAJOR — concurrency and queue tests do not assert the full no-loss/retry behavior.** The browser script asserts one 31-file overflow toast, but does not inject a single-file preparation failure and verify the other files remain queued and that retry succeeds (`photo_capacity_browser.cjs:67-76`). Add a deterministic failure in the public preparation seam, then assert retained identities/bytes and successful retry.

## Bounded verification

No full suite was run, per repository policy. This is a test-design review; implementation and renderer measurement have not started. No Gate 3 approval is given.

## Correction review — 2026-12-21

Reviewed corrected package `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261221T114053Z-147c99239d` and its fresh RED records. The six prior findings are fixed: the HTTP matrix now covers sections 0–7; browser tests cover terminal queue states, retry/no-loss, 270 seeded historical photos plus 30 uploads, and 300 gallery links; large fixtures are generated in bounded child processes; progressive JPEG, concurrent cache misses, malformed formats, and oversize headers are exercised. The separate unsaved-recovery limit remains bounded and is not conflated with the durable per-section quota. Resource logs and the explicit lack of hardware access are retained outside Git.

**Correction verdict: APPROVED for Gate 3.** This approval covers the corrected tests and contract only; implementation has not started and resource measurement remains an implementation prerequisite.

## Final test-delta renewal — 2026-12-21

Reviewed the final package `20261221T120455Z-494f5ad7e2` and its three current exact-source GREEN records. The additional test refinements are accepted: bounded PNG/JPEG/WebP generation, progressive JPEG and four-worker cache-miss coverage, the real MariaDB lock barrier, distinct overflow fixtures, wide PNG no-upscale, malformed metadata, visible lazy-gallery loading, and the single-file failure/retry path. The earlier six findings remain fixed. **Gate 3 remains APPROVED.**
