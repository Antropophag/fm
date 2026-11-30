# SEARCH-SUGGESTIONS-001 — independent final review

- Date: 2026-11-30
- Reviewer: independent agent `/root/search_gate_review`; authored neither production implementation nor test/spec candidate
- Production author: `/root/search_seams`
- Specification/tests/policy author: `/root`
- Base: `b8eee46c4648d6c5d6669a631d4727b316bfa4a2`
- Prepared package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261130T075712Z-819e3d5660/package.json`
- Candidate source: `3a0e513acdc1ea46ac30818fb67c1ea95eca75fc3e6ccbe74670ed2f22dbea94`
- Executable source: `4fc457132635454fbc83d8bd33db4f6b079e2afd7c240dc1ace61197ecd21804`
- Verification plan SHA-256: `aaa5998aa032f8a86bccd89f965d7fd82728de95fbbaa2059a59988bf33fc113`
- Snapshot: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261130T075712Z-819e3d5660/snapshot`
- Snapshot patch SHA-256: `3e3d74748958cf9e226a6c2ab7e7028651d92a3f25ed228378a61a1c639838a6`
- Verdict: `APPROVED`

## Assessment

The implementation conforms to A1–A6. Each controller obtains candidates through its existing authenticated and filtered read owner; it does not expose a new catalogue or authorization route. The shared response adapter emits only deduplicated `{value,label}` records, caps them at ten, uses current registration/address/entrance or employee name/tab fields, and returns private no-store JSON varying on `X-FMonitor-Search`. Existing controller validation and denial behavior remains ahead of the suggestion response. Calculation detail derives candidates after current grouping and report exclusions and does not invoke financial commands.

The browser adapter binds only the declared search forms, copies current successful form controls, resets `page` to `1`, rejects a cross-origin action, requests with no-store, and renders labels via `textContent`. Abort plus generation checks cover changed text, filters, dismissal and navigation without persistent caching. Keyboard, pointer, no-selection, status feedback and free-text fallback behavior match the contract. The popup is placed outside clipping containers and the final focus ring is on the existing SHLZ control wrapper. Construction control disables only its enhanced 350 ms input submit; explicit submit, ownership/completed switches and no-JavaScript behavior remain available. Asset routing, versioning, offline shell inventory and the new script's sensitive-boundary mapping are complete.

No domain, workforce, payment, calculation, schema or permission write was introduced. Kss and all financial formulas remain unchanged. The direct test compares full fixture facts before and after HTTP/browser interaction; the saved-calculation test compares the complete immutable calculation. The isolated pinned offline browser regression also passed all 25 cases at this exact source, so adding the asset to the shell does not regress retained offline behavior.

## Test-delta and RED-lineage review

The implementation-stage test changes preserve the approved acceptance expectations:

- giving working queue fixtures nonempty order registration values satisfies the already-required installer-utilization projection and does not change an expected search result;
- percent-encoding literal Cyrillic in raw HTTP request paths makes the PHP server receive valid equivalent query values;
- targeting the effective hidden SHLZ status input exercises the actual changed filter rather than a disabled presentation select;
- accepting visible focus on either the focused input or its actual SHLZ control wrapper matches the same visual-focus requirement after the ring was moved to avoid clipping;
- assigning `yii2_search_suggestions_001_test.php` to the existing pinned browser profile closes PHP, Playwright and isolated-database dependencies without removing a category or allowing failure.

The original Gate 3 RED lineage remains valid: exact candidate `85116a35e1dc68c357b1f808bc2c263d80dacc084a7b3079963630457c9d12be` failed at the absent main-list and calculation-detail JSON seams after fixture setup. The later corrections address setup/observation defects reached only after implementation; they neither weaken those failures nor derive expectations from production.

## Verification reviewed

All seven planner local obligations are GREEN at exact candidate source `3a0e513a…`, including the pinned main HTTP/browser acceptance, saved-calculation acceptance, construction-control inspection regression, governance, runtime storage, deployment composition and architecture guard. `make architecture-check` was also reported GREEN. The adjacent `reliable_field_offline_browser_001_test.php` exact-source pinned rerun is GREEN, exit 0, with all 25 cases; its record is `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1796025346304738000-193d6e6d1e984522a1a86aa0540aed1b.json`. The earlier native concurrent readiness timeout remains retained as non-GREEN diagnostic history and is not treated as a product failure or erased by the isolated rerun.

Final desktop and 390 px mobile visual evidence at `/tmp/fm-search-desktop.png` and `/tmp/fm-search-mobile.png` confirms the rounded wrapper focus ring, readable wrapping, viewport-contained popup and preserved existing shell.

Exact-source full CI remains a delivery prerequisite and is not claimed by this review.

## Reviewed hashes

```text
2377fc9ccfc1a4b79edae8af94c2a20f5a9dee78002ae857fdc5216b250a2ec2  specs/SEARCH-SUGGESTIONS-001.md
68732107fdcf60d899a06793c8bf9f66706c8172a04078359b2b5768bf34f398  app/YiiRuntime/SearchSuggestions.php
3cd86fec16b332ec6e1a4130477d746839cc120669cb0da0878fc8282240dedb  app/YiiRuntime/Assets/search-suggestions.js
eea93e1999d588aa89320cf0d1f7f5d3bc6ac768b91aa0927e73f928de42c31d  app/YiiRuntime/Assets/control-queue.js
981d82898811ae779c174ffae9133637494360234c2c809af99d111f7f6ba461  app/YiiRuntime/Assets/pilot.css
c0fdc44449dce4467b7a2c661b4aa66b92de0100edd0a828972f3ce36a695956  tests/Yii2/yii2_search_suggestions_001_test.php
7df4b752130d3fafa9d526a5f1c7b70f691b48e5b445a9ec3c688679c8d1e314  tests/Yii2/search_suggestions_browser.cjs
38121b07f16d8b77e1ae9d0f0393d3505662417c8411709aa45140347ad1e2ed  tests/Yii2/yii2_otiz_settlement_v2_001_test.php
34bafb94a04789e4378ee68afc72b554336bd05ef8bcda709d4ba3e302b958d3  .quality-graph/verification-policy.json
f8f9b1bb2116130e0df6b4aa1616790d42544a623fe48b2d25347585b6a496a9  tools/verification/suites.tsv
```

No findings. Independent final review is `APPROVED` for exact candidate `3a0e513acdc1ea46ac30818fb67c1ea95eca75fc3e6ccbe74670ed2f22dbea94`.
