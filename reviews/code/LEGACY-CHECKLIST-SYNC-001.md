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
