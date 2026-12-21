# Gate 3 test review — CONTROL-EFFECTIVE-NUMBER-001

## Verdict

**REQUEST_CHANGES**

Reviewed the prepared test at `tests/Yii2/yii2_flexible_control_search_001_test.php` against `docs/operations/construction-control-effective-number-20261221.md`, the bound candidate source `6bd660ea1bba2f90cfb1a5f93317be6e1abe27bdd1d401c858f796a040fe316b`, and the supplied RED record (`1797857010519597000-421eb7cb611d410ebd23500cb5eda55e.json`). The test is a real authenticated HTTP fixture and the RED record is bound to the exact candidate source, so the seam and RED evidence are credible. It is not complete enough for the contract yet.

## Findings

### 1. Checklist number is never asserted (blocking)

The contract requires the checklist read to show the same effective factory number as the queue. The test calls `/pilot/construction-control/objects/4512/checklist` for every edit state, but only checks its status and whether the expected document URL is present. It never checks the checklist body for `54598.26`, `CONTROL-4512`, or the missing-number presentation. A production implementation could leave the checklist number on the legacy value (or omit it entirely) while satisfying every current assertion. Add a direct assertion against the checklist's rendered number for all four states, including the explicit-null state and fallback state. The assertion should target the checklist's number element/text (`fm2-check-order-link` / `fm2-check-order-number` or an equally stable semantic marker), separate from the document URL assertion.

### 2. Effective document coverage is otherwise well scoped

The test exercises the actual authorized Yii HTTP GET routes, both `ownership=all` and `ownership=mine`, replacement, explicit null, absent key fallback, old-number exclusion from search, document URL selection, shipment-date preservation, guest denial, repeated reads, and source/event/equipment immutability. The fixture uses an empty legacy number with an effective revision and inserts the matching equipment/document facts, so it tests the intended integration seam rather than a pure helper.

## RED evidence

The supplied record reports `REGRESSION_FAILURE` for the exact focused command and candidate source. Its source state is dirty only in the harness sense recorded by the evidence, with the candidate digest matching `6bd660ea1bba2f90cfb1a5f93317be6e1abe27bdd1d401c858f796a040fe316b`; no implementation is present in this review snapshot. This is appropriate intended RED evidence, but it does not cure the missing checklist-number assertion.

## Required follow-up

Add the direct checklist effective-number assertions, rerun the focused test to refresh the exact-source RED evidence, and submit the expanded test for review. No application implementation was reviewed or modified here.

## Follow-up review of the test delta

The proposed two-line delta resolves finding 1: it extracts the rendered
`fm2-check-order-link`/`fm2-check-order-number` value and compares it with the
expected effective value for every replacement, null, and fallback case. The
assertion is independent of the document URL check and is therefore sufficient
for the checklist-number requirement.

The supplied retry record is still not approvable as bound evidence in this
review: it reports candidate source
`dcaccc13bb434f151646a9aa5e895f1d4ff425ff8cfae8744d1e55c971f638bf`, while the
prepared review snapshot was `6bd660ea1bba2f90cfb1a5f93317be6e1abe27bdd1d401c858f796a040fe316b`.
Once the reviewer package is regenerated for the new snapshot and the record's
candidate source matches that package, the test delta itself is acceptable.

## Final Gate 3 verdict

**APPROVED**. The aligned package source and intended RED record both bind to
`a5f34ca04db61bc7f43f24c0d492b409db11e9d7cf0c1fbc125e5b47e11de283`. The
checklist number assertion is present, the focused command remains an intended
`REGRESSION_FAILURE`, and the harness recorded the Gate 3 approval for this
reviewer package.
