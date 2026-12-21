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
