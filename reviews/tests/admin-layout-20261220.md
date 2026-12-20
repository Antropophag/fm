# Independent Gate 3 test review — ADMIN-LAYOUT-001

- Reviewer: independently tasked agent `/root/layout_assessment`
- Test author: root agent; planned implementation author: separate executor
- Reviewed source: base `64ffc4f32964118234512a7dda6e65ed26589628` + retained snapshot `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261220T161235Z-43ecf12cbe/snapshot/source.patch` (SHA-256 `5a19c1794b94fc909c3aca41f0ca2047099853b5ad423c8aaa38dcf97e128fcc`); candidate source `d8d0ed11dee4488ec83fd71afd7c254f3a716067ca93dd31f9f37f8890b86e30`; executable source `c24e30e9e83542c4b5462eef90f37abe7d4ee5bbf14478b79693ce74b233349c`
- Specification: `docs/operations/users-integrations-layout-20261220.md`, `ADMIN-LAYOUT-001`
- Public seams: authenticated Yii/browser GET `/pilot/admin/users` and `/pilot/admin/integrations` at 1440px, 768px and 390px; actual `field-offline-lifecycle.js` behavior for waiting, activated and authentication-required service-worker states
- Verification plan: planner-selected `CRITICAL`; Gate 3 and final review required; full suite remains CI-only
- Verdict: `APPROVED`

## Prior findings

1. `fixed` — integration browser assertions now accumulate failures and exercise all three required widths before reporting RED.
2. `fixed` — 27 document attempts provide the fourth real pager; every integration pager is keyboard-focused and checked with distinct sibling page parameters, and document navigation is exercised.
3. `fixed` — four workforce/ERP `dd` status/detail pairs are checked for separate rendered lines.
4. `fixed` — the four required groups are selected by semantic heading IDs; their order, all insets, inter-group gaps, contained table scrolling and document overflow are checked at every width.
5. `fixed` — the delivery record now states root test authorship and separate-executor implementation authorship without contradiction.

## Findings

None.

The users regression drives the real authenticated page with 27 matching users and observes a full 25-row page plus a two-row second page. It measures adjacent page-link geometry, four-sided pagination insets, nested vertical scrolling and document overflow at all required widths. It also checks keyboard focus, current-page state, preservation of search/status/role parameters, editor opening and read-only user facts.

The integration regression retains the existing HTTP protections for authorization, escaping, read-only durable facts, unavailable/never-run/empty distinctions and excluded side-effect owners. Its browser layer now verifies the four source groups, responsive geometry, status/detail reading order, contained tables and independent pagination across all four queues.

The offline-notice regression loads the actual lifecycle module with controlled waiting, activated and authentication-required worker states. It rejects the global notice in both update paths while proving that `UPDATE_WAITING` remains a rejection, ordinary work remains visible, the identity warning still hides private content, no fixture state is written and a waiting worker is not forcibly activated. The proposed implementation boundary is limited to the global notice function and its two call/listener paths; final review must reject any broader worker, readiness, identity, cache, queue or contextual field-message change.

## RED evidence

- `php tests/Yii2/yii2_admin_layout_001_test.php` — `INTENDED_RED`, record `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797783084056578000-d76beb7622bd46e7850924698fe9e6e8.json`. It reports separated page numbers, nested table scrolling, insufficient pagination insets at 1440/768/390px, and both waiting/activated global notice paths.
- `php tests/Yii2/yii2_integration_status_001_test.php` — `INTENDED_RED`, record `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797783085210531000-baeefec7694f4cb8a0925911a7cde59b.json`. It reports missing grouping, spacing, insets and separate status/detail lines at 1440/768/390px while the independent pager and existing public-seam assertions continue to execute.

Both records match the prepared commands, candidate source and shared environment recorded in the reviewer package. The failures are the intended missing presentation behavior rather than fixture, selector or dependency failures.

## Required changes

None before implementation. The executor must make these regressions GREEN without weakening their public assertions, then complete every focused obligation in the prepared plan and the exact-source CI run. Final review remains required and is not implied by this Gate 3 approval.
