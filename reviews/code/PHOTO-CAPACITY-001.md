# PHOTO-CAPACITY-001 — final independent code review

- Reviewer: `/root/reviewer`
- Prepared package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261221T120455Z-494f5ad7e2/package.json`
- Reviewed candidate source: package-bound exact source `ddf8ae28dfb978cd2ec439e70433c7a4b3b0dcb5bfa11c917407f153d0ee7af2`
- Scope: production PHP/JS, Docker runtime dependencies, contract, corrected acceptance tests, Gate 3 correction, and current GREEN focused records.
- Authors: tests `/root`; server decoder assessment `/root/decode_assessment`; client executor `/root/client_executor`; reviewer authored neither implementation nor tests.

## Findings

No blocking or major findings. The implementation enforces 64,000,000 pixels and 150 active photos per section at both HTTP and browser queue seams, preserves duplicate/replay and revoke semantics, serializes the server race, and retains bounded unsaved recovery separately from the durable quota. The large-thumbnail path uses an isolated `libvips` subprocess with address-space, CPU, output-size, timeout, and single-cache-lock limits, then validates output geometry and re-encodes through the existing small GD path. Temporary inputs, outputs, locks, and processes are cleaned up. Docker runtime images install both `libvips-tools` and `util-linux` for `vips`/`prlimit`.

The focused GREEN evidence covers the expanded HTTP/browser matrix, recovery and worker consumers, all supported thumbnail formats and EXIF, malformed metadata, wide PNG no-upscale, concurrent cache misses, and architecture checks. The corrected test review covers all prior Gate 3 findings and is independently renewed below.

## Verdict: APPROVED

The candidate is ready for the repository’s remaining exact-source CI and draft-PR gates. Mobile hardware performance remains **UNKNOWN**: the browser evidence uses Chromium at 393px and cannot establish physical iOS/Android decoder behavior. Keep manual device validation pending; this does not invalidate the bounded server resource evidence or the contract tests.

Full local `make test`/`make verify` was not run, as required by the delivery policy. No merge or deploy is approved by this review.

## Source/dependency correction — 2026-12-21

The prepared package identity is corrected to `ddf8ae28dfb978cd2ec439e70433c7a4b3b0dcb5bfa11c917407f153d0ee7af2`; the reviewed production and test conclusions are unchanged. I independently checked the CI host correction in `.github/actions/setup-runtime/action.yml`: the locked apt install now includes both `libvips-tools` and `util-linux`, supplying `/usr/bin/vips` and `/usr/bin/prlimit` for the direct thumbnail test. This closes the host dependency gap. **Correction verdict: APPROVED.**

## Focused CI registration correction — 2026-12-21

Reviewed the exact two-file delta from `294e503055ac341aed3904db64dc6b2f175ecd98`: the thumbnail acceptance is added to the strict expected profile dictionary as `integration`, and the same file is added to the planned paths. No production or policy relaxation is included. The focused governance run `1797855669579665000-5fd4e7b1e366466faa1c8a2fe2984457` passed all eight tests, including real focused-profile bootstrap/identity qualification; the thumbnail profile was separately qualified by the retained thumbnail acceptance evidence. Candidate source was `2b8460811a288b04237e7559c132a970b478d7a46cea816dc1ee09fbd9f8a535`, with exit code 0. **Bounded correction verdict: APPROVED.**

## Consumer-matrix correction renewal — 2026-12-21

Reviewed package `20261221T123911Z-a9d64a1c8b`, candidate source `db92d85c797ae780ea7b488cec80433248d9d50b94151ba4fb67fc29512c7df1`, and the seven-file delta from `294e503055ac341aed3904db64dc6b2f175ecd98`. The browser consumer now exercises 149/150 durable capacity while preserving the separate unsaved-recovery cap of 10. The rapid-pilot and characterization consumers use 149 seeded rows, independent literal fixtures, two-process barriers, loser-zero-mutation checks, replay/idempotence, exact audit protocol keys, and refreshed spec hash; the historical `tenth_*` names are documented compatibility keys. Planned paths and strict profile registration are explicit.

The exact GREEN records are `1797856461824720000-08cd25a6148447f1aa2d1ab1b6d12a1e` (browser consumer, candidate `23a6c77538b0b45aedeb5dfaf2ffd907dde16a907be7dc3d70794d5a89dc59a0`) and `1797856753000342000-7cec3f35e0aa4df89ac8f99497154755` (characterization consumer, candidate above). No vips qualification is attributed to these records; that remains covered by the retained thumbnail evidence. **Bounded correction verdict: APPROVED.**

## Final consumer correction renewal — 2026-12-21

Reviewed package `20261221T124744Z-8ab698e3de`, candidate source `d149ee84b6f88833ce0e1e7160dbbf7c8bee6dc0c4819b73e58bef8b53ebcb55`, and the final two stale-consumer corrections. The inspection-journey fixture now reaches 150, rejects distinct overflow operation 251 without mutation, revokes to 149, and accepts replacement 150 while retaining permission/history assertions. The production cutover contract pins the actual `checklist.js` digest `303f9b09cd49adfda8ca4753c07d79730c810c58567e9f138914d920253ef1e5`; its generated served service-worker contract is pinned to the observed `47ee49f059235d294e2ecd673bbc43b3e016c214f45d4ab7aff0a695ecd9dd6b`. Both focused records are GREEN: journey `1797857266157012000-aa4d06cfa0cf478f95a219aa5898811b`, assets `1797857266164758000-c1b301dd009a431ca2a11a63dbbcd8bf`.

The complete correction bundle remains limited to CI consumers, fixtures, registration, and review/verification records; no application production bytes changed in this delta. **Final Gate 3/test-delta correction verdict: APPROVED.**
