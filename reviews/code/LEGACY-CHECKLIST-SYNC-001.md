# Code review: LEGACY-CHECKLIST-SYNC-001

- Reviewer: Independent final reviewer `/root/review`
- Implementation author: Separate implementation executor under the owner-authorized workflow.
- Reviewed source: Commit `071d126e`, candidate `26ebcab87fe51e33789ed826d1ad4cc44a8b3a03d935494544653d1b4813e529`, package `20261218T140655Z-e852eacf4d`.
- Agreed review scope: R1–R4, state/history and transaction boundaries, production jobs wiring, premium readers, and the post-Gate-3 fixture teardown change.
- Specification: `specs/LEGACY-CHECKLIST-SYNC-001.md`
- Approved test review: `reviews/tests/LEGACY-CHECKLIST-SYNC-001.md`
- Verification commands: The package records GREEN for `php tests/InspectionEvidence/legacy_checklist_sync_001_test.php` in external record `1797602796499673000-7ca66ace46a0461da161eb99c434b594.json`. Delivery supplied four additional serial focused passes and a passing architecture check. Full exact-source CI status remains separate.
- Verdict: `CHANGES_REQUESTED`

## Findings

1. **R1 silently drops valid snapshot items above ID 41.** `app/InspectionEvidence/MariaDbLegacyChecklistSync.php:83` filters the legacy journal with `checklist_id BETWEEN 1 AND 41` before the per-case snapshot is consulted. The canonical snapshot reader accepts positive item IDs above 41 in both supported representations. A valid source event for item 42 in a matched working case whose snapshot defines that item never reaches the journal writer. The existing test covers a high unknown ID, so a filter that skips both valid and invalid high IDs passes.

The concurrency fixture teardown now releases the barrier and waits for both database clients before dropping the trigger. This preserves the approved concurrency assertions and removes the metadata-lock wait introduced by dropping the trigger while the handler was still in its transaction. The reviewed implementation uses per-case transactions, checks native item ownership under the revision lock, appends the audit operation and advances revision atomically, and filters imported journal events from the native premium evidence readers. The scheduler and worker both honor explicit opt-in, and the source path issues SELECT queries.

## Required changes

Use the matched case snapshot to determine item eligibility without an undocumented numerical ceiling. Cover a positive ID above 41 that appears in the snapshot and retain the high-ID rejection case for an item absent from the snapshot. Return the corrected source and focused evidence for independent rereview.

## Final rereview

- Reviewed commit `da4a93d7`, candidate `277c66542e7aace56eb4de02412b9593390f7788ffae4873d99d09821fa214fa`, package `20261218T141016Z-ab1166a264`.
- The approved scope clarification resolves the previous blocker. The source query's 1–41 boundary matches the current mounting catalog and the importer still requires the matched case snapshot to define the item uniquely. The documented pilot assigns item 42 and its 15% to documentary closure. The focused guard supplies an explicit legacy completion for item 42 present in the case snapshot, and places a valid mounting mark beside it. Only the mounting item appends and it contributes the expected 200 basis points.
- `php tests/InspectionEvidence/legacy_checklist_sync_001_test.php` is GREEN for the reviewed candidate in external record `1797602993356283000-579fda6f66ce4d7e9926d9d8f6283c3e.json`.
- Verdict: `APPROVED` for Gate 5. No blocking findings remain. Exact-source full CI and any merge authorization are tracked separately.

## Production handoff CI fixture correction

- Reviewed candidate `428743041fc7f17853631f2466e08347f4d639ff053f106534b51da8be7059c9`, package `20261218T142836Z-d1b982e7a7`.
- The change is confined to the failing handoff test and its opt-in Docker fixture fault. The fatal migration fault occurs after backup and before successful installation, exercising the intended receipt and startup guards under the existing update contract. The trace assertion requires the migration call and the original outcome assertions remain.
- The corrected method passed independently. Delivery also reported five passing resume cases. The package records focused checklist GREEN in external record `1797604097619937000-cfc91e2093044b6094985bc4c6778f53.json`.
- Verdict: `APPROVED` for the isolated CI correction. Full exact-source CI remains separate.
