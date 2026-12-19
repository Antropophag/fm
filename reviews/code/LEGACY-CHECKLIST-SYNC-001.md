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

## Production activation and lift identity final review

- Reviewed commit `8147b17d`, candidate `3dd8ab63504c63039f5a116a8a4c8a8ef510d05a50462c56d031e2eb4ed7bd14`, package `20261219T071111Z-c116332584`.
- Captured GREEN for the jobs CLI and checklist sync tests in records `1797664225790253000-fde210a4da4e4b2e965dba8c10839aaf.json` and `1797664225795665000-61ccb369dba94b37b5f6b3e6bf990017.json`. Delivery reported a read-only preflight of 136 working cases, 118 confirmed matches, 18 omissions, 103 eligible additions across 10 cases, and 24 protected conflicting local retractions.
- R5 passes review. Both production jobs services inherit the mounted secrets store. Explicit environment configuration remains authoritative, optional malformed files fail closed, and only the handler opens the password file.
- Verdict: `CHANGES_REQUESTED` for R6.

`MariaDbLegacyChecklistSync::sync` obtains the registration mapping in `mappedCases()` and fetches journal rows with separate autocommit source statements. If the source updates an identity and appends a journal event for the new identity between those statements, the event can be applied to the old FM2 match. Capture source identities and journal events within one consistent read-only source snapshot or establish an equivalent correctness guarantee. The native apply transaction checks the mapped target row but does not check whether another row newly claims that registration after the target index was built. Preserve the unique target requirement through application. The stable-fixture GREEN and production preflight exercise correct matches at a point in time and do not cover these races.

## Production lift identity final rereview

- Reviewed commit `85cc747e`, candidate `f818e67d550f94e608729e5c5ac48fbcb0f0938a8c6e5b209c4a5abd7939836d`, package `20261219T071721Z-bcafffc139`.
- Both source tables were verified as InnoDB. The revised command reads source identities and all journal batches in one read-only repeatable-read snapshot and closes it before writing native state. This prevents a remap and its new journal events from crossing the identity snapshot.
- The native command locks the case, selected mirror row and checklist revision. A fresh read at the first append decision checks whether any other row now claims the normalized registration. A duplicate committed before that decision blocks the write. Overlapping changes to other mirror rows can take effect after that decision.
- Focused checklist and jobs CLI tests are GREEN in records `1797664612493800000-8783c38a9ee34098830cb24a12796a44.json` and `1797664612493843000-aa6bfefad4a441309ff8503e8e9ed2b3.json`. Delivery reported 29 passing focused checks.
- Verdict: `APPROVED` for Gate 5 on R5/R6. No blocking findings remain.

## Registration-only R6 final review

- Reviewed commit `8e1f4760`, candidate `d4b899cb2d7216df5e20601c4385089aa30accb0cbf08a2ece2916fbf3a396bd`, package `20261219T090523Z-ad0ba76fd0`. Focused acceptance is GREEN in external record `1797671095356320000-be0956d862d948e580ca8a1b0d14249c.json`.
- Verdict: `CHANGES_REQUESTED`.

The new queries reuse `MariaDbEffectiveObjectDetails::sqlValue()`, whose `NULLIF(JSON_UNQUOTE(...),'null')` collapses JSON string `"null"` and JSON null. The card reader and field registry preserve the literal string as a valid nonempty registration. If one lift carries the literal through a manual edit and another carries it in the mirror, the importer can drop the manual value from its registry index and incorrectly treat the second lift as uniquely matched. Preserve the distinction with a type-aware null check and exercise the resulting duplicate/no-write case. The captured acceptance covers actual JSON null but does not exercise this distinction.

## Literal registration value final rereview

- Reviewed commit `566893bb`, candidate `ad8d383757fd90490a87fa2dc97b3e8cbc80db30008a4452085837be494881c1`, package `20261219T090917Z-ba8f1b7fe8`.
- One type-aware expression now supplies effective registration for the working-case selection, whole-registry duplicate checks, and locked target revalidation. A JSON null clears the value, a JSON string containing `null` participates in duplicate checks, and an absent edit falls back to the mirror. The change is local to checklist import.
- The focused MariaDB acceptance is GREEN for the reviewed candidate in record `1797671341127472000-6d7432b377a848309ae21ca6c367537a.json`. It includes the duplicate literal case that previously produced an incorrect retraction and the separate JSON null case.
- Verdict: `APPROVED` for Gate 5 on the registration-only R6 change. No blocking findings remain.
