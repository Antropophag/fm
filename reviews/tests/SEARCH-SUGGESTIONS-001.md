# SEARCH-SUGGESTIONS-001 — Gate 3 test review

- Date: 2026-11-30
- Reviewer: independent agent `/root/search_gate_review`; authored neither the specification nor tests
- Gate: Gate 3, complete pre-implementation specification/test review
- Verdict: `CHANGES_REQUESTED`
- Base commit: `b8eee46c4648d6c5d6669a631d4727b316bfa4a2`
- Candidate source digest: `7a79adb9695e665c90a6757866d5f6ec1f06a0939833fc4d18ad8bdde352e543`
- Executable source digest: `709c3dd99ba77f0014e649ab656e1a7300f2a32ace5c4af89046d7d83b5a4e5c`
- Prepared package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261130T072337Z-9a02e8919a/package.json`
- Reconstructible snapshot: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261130T072337Z-9a02e8919a/snapshot`
- Snapshot patch SHA-256: `2acf4cdb7eb8d9b82c28f3af20eaac6c365776f79b3c2d6fd209b0d2d9af94d0`

## Findings

1. **High — A1/A4 are not exercised as a browser control in all required sections.** `tests/Yii2/yii2_search_suggestions_001_test.php` checks the opt-in input marker only for six object routes and `search_suggestions_browser.cjs` interacts only with objects and construction control. Installers and saved-calculation detail receive JSON assertions but no assertion that their main inputs opt in; the browser never opens address register, completion register, installers, either Otiz register/economy page, or calculation detail. An implementation can pass while leaving several owner-requested areas without autocomplete, wiring the wrong input/form, or returning a value that cannot be submitted in that section. Add discriminating HTML/browser coverage for every A1 area, including the current filters/group/exclusions and a selected value that successfully submits in the same section. At minimum assert the installer value itself (name/tab) and its usability, not only its label.

2. **High — required empty/error and combobox behavior is not asserted.** A4 requires concise feedback for empty results and transient failures, visible focus, no automatic first selection, and a construction-control `Показать` action. The browser test only verifies that a 503 preserves typed text; it never observes feedback, tests the empty-result presentation, checks the pre-navigation active state, checks visible focus, or asserts that the explicit button exists and submits. A silent failure, inaccessible status, automatic activation of the first option, or an Enter-only construction-control implementation would pass. Add observable assertions for the feedback/status semantics, initial no-selection state, focus presentation, and explicit button submission.

3. **Medium — A5 cancellation and safe rendering matrix is partial.** The race test covers changed text and the clear test covers clearing, but A5 also requires obsolete responses to be ignored after filter changes, dismissal, and navigation. There is no hostile label fixture proving labels are inserted as text, and denial coverage omits installers, Otiz economy, and calculation detail. Add bounded witnesses for the untested invalidation causes, a label containing markup that remains inert/text-only, and ordinary-read-equivalent denial for each distinct controller boundary. These are concrete regressions in the shared asynchronous control and authorization adapters, not implementation-detail checks.

## Evidence assessment

Both package records are valid intended RED results at the public HTTP/browser seams and match the candidate source: the main acceptance exits on missing suggestion JSON, while the saved-calculation acceptance exits on the missing suggestion response. Kss `[0,1]`, calculation history, and financial formulas remain outside this implementation and the added saved-calculation snapshot assertion correctly protects that boundary. The verification-policy and suite registrations cover the planned new shared PHP/JS owners. No full local suite was run for this review.

## Reviewed hashes

```text
7f8f58b6bc0b8ca0391012d3f66e112ef22cc821a2753e26333282a453b1a0f4  specs/SEARCH-SUGGESTIONS-001.md
1ec46a53ae9b4b6b7d3e1878dfc8b1340b0aa8fbd1c046733cd5ae9660227c3d  tests/Yii2/yii2_search_suggestions_001_test.php
183679c5241bc2b11293cf42aaf25c146e1900e47e2b755f71091ac57ba55e4d  tests/Yii2/search_suggestions_browser.cjs
38121b07f16d8b77e1ae9d0f0393d3505662417c8411709aa45140347ad1e2ed  tests/Yii2/yii2_otiz_settlement_v2_001_test.php
f3fe324319c335c191ee089c446b00e30dd6bcbfbdc9afe764bdb6107736f9e0  tests/Yii2/construction_control_mobile_list_browser.mjs
fc1302e720d50f907e7fec866a50fd3fc67a8aa2a9f5380de71b8affc3a9484d  tests/Yii2/inspection_browser.mjs
972a823357eca591d3545334b930e1773311cb919f9024b79040d435e4a99059  .quality-graph/verification-policy.json
f8f9b1bb2116130e0df6b4aa1616790d42544a623fe48b2d25347585b6a496a9  tools/verification/suites.tsv
```

Gate 3 is `CHANGES_REQUESTED`. Rebind and resubmit the complete corrected spec/test snapshot with fresh intended-RED evidence before implementation.

## Correction review — 2026-11-30

- Prepared package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261130T072742Z-6aab027001/package.json`
- Candidate source digest: `d4054b6110bb6183195b77373e74077c7eaae956e93d4534897b1497ece4eaaa`
- Executable source digest: `d79debd86da216480d21441a61fb7a80d6e476be9c24805f8cf1f93bd5a38128`
- Snapshot: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261130T072742Z-6aab027001/snapshot`
- Snapshot patch SHA-256: `f355646f4dbcbe1dd36c230231153025b4f2bdb7378b0a18665ab55f01c9eb76`
- Verdict: `CHANGES_REQUESTED`

### Prior finding dispositions

1. **Fixed.** All listed surfaces now have HTML/browser activation, selected-value submission and filter/group retention witnesses. Installer and saved-calculation values are asserted and submitted. Construction control retains its dedicated explicit-submit witness.
2. **Fixed for the originally identified cases.** The correction observes initial no-selection, focus presentation, empty/error live statuses and the explicit construction-control button.
3. **Fixed.** The correction covers filter change, Escape dismissal, navigation, hostile markup-as-text, all distinct guest boundaries and controller-appropriate ordinary-role outcomes.

### Remaining complete-matrix findings

1. **High — A3 label composition is still not discriminated.** The object assertion only checks that the label contains `Лесная ул. 9`; it does not require the current registration number or an entrance. The employee assertion only checks `Иванов Иван`; it does not require the tab number. An implementation returning address-only object labels and name-only employee labels passes despite A3 explicitly requiring registration + address + supplied entrance and name + tab number. Give the fixture object a distinct entrance and assert all required literal components in both object and employee labels.
2. **Medium — A4 keyboard behavior remains partial.** The browser uses ArrowDown + Enter but never ArrowUp, so a control with no reverse navigation passes. It presses Tab and checks only that the popup closes; a handler that prevents the browser's normal focus movement also passes. Add a multi-option witness that proves ArrowUp changes/wraps the active option as intended, and assert that Tab moves focus away from the combobox without selecting or clearing its value.

Both corrected records remain valid intended RED at the public seam: the main test reaches the first missing JSON response after completing its expanded fixture, and the saved-calculation test reaches the missing calculation suggestion response. No setup failure or financial/Kss semantic change is present.

```text
7f8f58b6bc0b8ca0391012d3f66e112ef22cc821a2753e26333282a453b1a0f4  specs/SEARCH-SUGGESTIONS-001.md
1f0f8970e38d57fe5dcbd4a6d872c84182685a758849889a4a1417e5a7ba7f31  tests/Yii2/yii2_search_suggestions_001_test.php
beadf2758fa63b75ffc56e407f872812d26abacf2b6271bf4abfdc3909391e8e  tests/Yii2/search_suggestions_browser.cjs
38121b07f16d8b77e1ae9d0f0393d3505662417c8411709aa45140347ad1e2ed  tests/Yii2/yii2_otiz_settlement_v2_001_test.php
```

Gate 3 remains `CHANGES_REQUESTED` for candidate `d4054b6110bb6183195b77373e74077c7eaae956e93d4534897b1497ece4eaaa`.

## Complete-matrix Gate 3 review — 2026-11-30

- Prepared package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261130T073101Z-270517c4c2/package.json`
- Candidate source digest: `85116a35e1dc68c357b1f808bc2c263d80dacc084a7b3079963630457c9d12be`
- Executable source digest: `e6b301126b4f1ea66315a949c928462f7b167c4e92c872d1a52dc528db01bcdf`
- Verification plan SHA-256: `a267969753be299f3c275faa5ec3ad067286da4852ba61c51f51074982565dcc`
- Snapshot: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261130T073101Z-270517c4c2/snapshot`
- Snapshot patch SHA-256: `57a8ee9e36bcdc7b5ef1241fe9edda63a6b2fd2c630b82c540ddd14833073068`
- Verdict: `APPROVED`

### Complete disposition and assessment

Prior findings 1–3 remain fixed. Every required surface now opts into and exercises the shared combobox through its real HTML form; chosen values are submitted in the same section while existing status, year, grouping and report-exclusion parameters remain present. Installer and saved-calculation boundaries have distinct value/usability witnesses, and construction control proves both selection and the explicit `Показать` path while the retained control regressions own its adjacent switches.

Prior finding 4 is fixed. Object expectations independently require `REG-510101`, `Лесная ул. 9`, and supplied `подъезд 7` wherever that projection owns entrance data. Employee expectations independently require `Иванов Иван` and tab `7001`. The fixture literals are not derived from a future formatter. The economy projection's lack of entrance is correctly treated as an absent supplied field rather than inventing data.

Prior finding 5 is fixed. Multiple options establish forward movement and reverse movement back to the first active option. Tab is required to close the popup, preserve the typed value, and move focus away from the combobox. Pointer, Enter, Escape, no automatic selection, active/expanded semantics and visible focus retain separate assertions.

The final matrix also discriminates the two-character threshold for object, employee and calculation entities; empty and failure live feedback; usable free-text submission after failure; stale responses after new text, clearing, filter change, dismissal and navigation; inert hostile labels; controller-appropriate guest/capability outcomes; and unchanged full fixture facts after HTTP and browser flows. The saved-calculation acceptance separately preserves grouping, report exclusions and the immutable calculation snapshot. Existing flexible-address tests remain the authoritative Russian matching corpus; no financial, Kss, permission or durable-state semantic change has been introduced.

Both exact-source records are valid intended RED results. The main record completes the expanded fixture and fails at the first absent suggestion JSON response. The saved-calculation record reaches the real calculation detail route and fails at the absent suggestion JSON response. Neither failure is setup-related.

No open findings. This approval covers the specification and tests before implementation; focused GREEN, final independent review and exact-source CI remain later lifecycle obligations.

```text
2377fc9ccfc1a4b79edae8af94c2a20f5a9dee78002ae857fdc5216b250a2ec2  specs/SEARCH-SUGGESTIONS-001.md
78fe56ed03da394d3524cb93a6ee5d5b15b95fe6a492694a091005b13789e89c  tests/Yii2/yii2_search_suggestions_001_test.php
304fad6234e40d3ca9be039f9bb108728a54109564c184d0f293649c36a9e3e4  tests/Yii2/search_suggestions_browser.cjs
38121b07f16d8b77e1ae9d0f0393d3505662417c8411709aa45140347ad1e2ed  tests/Yii2/yii2_otiz_settlement_v2_001_test.php
```

Gate 3 is `APPROVED` for exact candidate `85116a35e1dc68c357b1f808bc2c263d80dacc084a7b3079963630457c9d12be`.
