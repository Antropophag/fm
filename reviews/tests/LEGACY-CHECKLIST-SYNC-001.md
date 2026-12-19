# Test review: LEGACY-CHECKLIST-SYNC-001

- Reviewer: Independent Gate 3 reviewer `/root/review`
- Test author: Separate test executor under the owner-authorized authorship exception.
- Reviewed source: Base `aa2259124ef8d6abaa16051e35ba099cc7c56e08`, candidate `aa94070b505b5f9b15bad40001301afda99307b80923368b0b7ffd1a2caf11c3`, retained in package `20261218T135619Z-f0b8fc0a24`.
- Agreed review scope: R1–R4 and the OpenSpec scenarios. Planner selected CRITICAL, Gate 3 and final review.
- Specification: `specs/LEGACY-CHECKLIST-SYNC-001.md`
- Public seams: Import application command, checklist HTTP mutations and read projection, native progress reads, and jobs scheduler/worker runtime.
- Red command and intended failure: `php tests/InspectionEvidence/legacy_checklist_sync_001_test.php` exited 255 with `INTENDED_RED LEGACY-CHECKLIST-SYNC-001 R1 hourly import application absent`. External evidence record `1797602168261515000-666e47e7929740a8ad198e216fdb7232.json` reports fixture status UNKNOWN.
- Verdict: `CHANGES_REQUESTED`

## Findings

1. Line 11 checks class existence before booting the fixture or invoking the application. This records the missing class, while leaving the MariaDB schema, HTTP fixture, expected progress, and runtime setup unverified. Retain a focused preimplementation run that proves the fixture reaches the first missing behavior and capture the intended failing assertion.
2. R1 checks completion, revision, replay, progress, and removal at lines 46–64. Checking row identity and item presence leaves imported provenance and attribution unverified. Assert the imported origin and absence of fabricated employee or installer evidence.
3. R2 uses public native mutations and observes a mixed import at lines 66–93. This exercises the core case-specific item policy in sequence. The job-level advisory lock at lines 95–107 does not test serialization against native item operations. Exercise a controlled concurrent native write and import through distinct sessions and verify that the native operation protects the item.
4. R3 checks stale, unknown, invalid and closed-case inputs. No case removes an observed source row after import, or presents competing source values whose ordering or mapping remains ambiguous. Add both and pin down how the contract recognizes ambiguity. Define and assert the behavioral boundaries for section completion and photos alongside the existing closed-case coverage.
5. The R4 CLI checks stop at enqueue, and inject synthetic times for the scheduler unit portion. A missing or misconfigured production handler would pass. The OpenSpec source-failure scenario is untested, as are disable after enable and diagnostic redaction. Add a bounded production worker test using an isolated source that can fail after a successful import. Check persisted history and projection, the handling result, redaction of source credentials, and the behavior of already queued work under disable. Specify the latter policy so the assertions have an independent expectation.

## Required changes

Resolve the five findings, retain fresh RED and fixture evidence for the corrected source, and return the delta for independent Gate 3 rereview.

## Rereview

- Reviewed candidate `312508cc28f45018a69c30206bce1500083008c896de609a78f97cdf3ad2b979`, package `20261218T135918Z-fab3ad2808`.
- The same focused command built the fixture, opened the case through HTTP, and reached the missing application constructor at line 39. External record `1797602343083831000-f7c2ffaf5d5147379e13adb64cf27ba7.json` captures the expected failure.
- The revised candidate addresses the five original findings through the reached fixture, persisted provenance checks, a coordinated native transaction, absent and ambiguous source scenarios, and the production handler protocol with enable, disable and read-failure cases.
- Verdict: `CHANGES_REQUESTED`.

The clarified contract adds a premium invariant, and the planner includes native OTIZ admission and premium inputs in the affected paths. The current test establishes checklist progress and empty installer evidence but never observes the premium seam. A reader that counts every imported completion toward premium could pass this test. Add a focused regression through native premium admission and inputs that compares imported-only progress with a native completion and demonstrates that imported facts do not contribute to payable progress. Retain the executable evidence and return that delta for rereview.

## Premium rereview

- Reviewed candidate `6281250aa788f4128e5d6420a60d12ab8029bce23bb9dd0825b3ce79286b7773`, package `20261218T140108Z-6377805d41`.
- The focused regression confirms object 4512 is present in the native premium inputs before import. It checks that an imported mark adds 200 basis points to visible checklist progress, leaves all native premium inputs unchanged, and yields `NATIVE_WORK_UNPROVEN` through native payout admission. The before/after comparison uses the same fixed clock and date. Existing native-path regressions remain part of the CI plan.
- External evidence record `1797602448551540000-ad1641a5c26a438d84628a438a1c462c.json` captures the expected missing application constructor after the fixture, source schema and premium baseline assertions.
- Verdict: `APPROVED` for Gate 3. Exact-source CI and independent final review remain required.

## Documentary item and fixture cleanup rereview

- Reviewed RED candidate `20a20f0b2a9ffccba354f198b9129aea9e69f3e72bd501b632bbb8b07c04ae28`, package `20261218T140917Z-f63985e013`. The test and specification match the delivery checkout byte for byte.
- The clarified contract limits import to the current mounting catalog, items 1–41. Pilot specifications assign item 42 and its 15% to documentary closure. The amended fixture associates a genuine snapshot containing item 42, then submits source marks for items 28 and 42 together. It requires only item 28 to appear in the persisted journal and verifies 200 basis points through the standard progress read.
- The concurrency cleanup waits for both database clients before taking the trigger metadata lock and preserves the ownership assertions.
- External evidence record `1797602939230559000-916b78d1d1e046e2ad20466e9c60bce2.json` captures the expected missing application constructor after the isolated case, amended snapshot, source journal and premium baseline reached setup.
- Verdict: `APPROVED` for the Gate 3 delta.

## Production handoff CI fixture delta

- Reviewed candidate `428743041fc7f17853631f2466e08347f4d639ff053f106534b51da8be7059c9`, package `20261218T142836Z-d1b982e7a7`.
- The inherited assertion failed in unit job `155194012145`, in PR328 job `155027613683`, and in the retained local reproduction. The existing update contract records a healthy installation before probing external integrations and treats integration probe failures as diagnostic.
- The corrected method injects a fatal migration error in the Docker fixture, checks the update trace reached migration, and retains the failed receipt, backup, blocked start/status and configuration assertions. The integration failure switch and its existing callers remain in place.
- Independently ran `python3 tests/Deployment/production_handoff_001_test.py Handoff.test_update_failure_retains_backup_and_blocks_start`. It passed.
- Verdict: `APPROVED` for the focused test delta.

## Production configuration R5 review

- Reviewed candidate `71b6ad9ce42dd37f89e8cca2a1766838e474c0eb9d1aab915d6985a4f030014c`, package `20261219T070409Z-6c7fce40f6`. Scope is R5.
- `php tests/Jobs/jobs_runtime_cli_001_test.php` reaches the public configuration accessor from a clean subprocess with a private file and fails at the expected enablement result. External RED record `1797663837660692000-5fecdace4635431185b75d33027864b3.json`.
- Verdict: `CHANGES_REQUESTED`.

The subprocess test covers valid configuration, an absent file, explicit disable, malformed JSON, a configuration symlink, secret redaction, and the existing explicit environment configuration. Add a syntactically valid enabled document with an invalid or missing required field. The current probes could pass with an implementation that enables sync as soon as it sees the Boolean flag and defers all schema checks until a job runs. Add a scheduler-only probe with an unavailable password file, checking that the valid configuration still enables scheduling without attempting a password read. The current probe immediately calls the source accessor when enabled and cannot distinguish early password reading from lazy source access. The Compose assertion checks the environment key in both jobs services. Verify both services inherit the existing secrets volume in the final candidate.

## Production configuration R5 rereview

- Reviewed candidate `ca3f28dbf41272840b92c6c5b46240c3ea17f584148bd3af5e458d7674333001`, package `20261219T070508Z-822d715b8f`. Fresh external RED record `1797663898483011000-e62aa7796b5e4ed0b32759573063efe6.json` reaches the expected valid-file enablement assertion.
- The scheduler-only subprocess now enables a valid configuration with an unprovisioned password path. Enabled JSON with a missing database, out-of-range or mistyped port, invalid prefix, or relative password path fails closed and leaves the jobs configuration available. The Compose assertions cover both jobs services and their inheritance of the existing secrets volume.
- Verdict: `APPROVED` for the R5 test delta.

## Production lift identity R6 review

- Reviewed candidate `88a7287cfdc4ec1d3d7c559e7b9970628a58036ea4538b0cbd4777301f16cb16`, package `20261219T070810Z-9ed9dc41d9`.
- `php tests/InspectionEvidence/legacy_checklist_sync_001_test.php` reaches the journal assertion. It expected mounting item 28 from the matched source lift and observed item 36 from the wrong lift with the coincident numeric ID. External RED record `1797664075098177000-bbb0942991fb442cb87c1fb31774f067.json`. The package separately records R5 focused GREEN.
- The cases exercise normalized registration and address, uniqueness on both sides, a pending retraction under missing or disputed identity, the Moscow date boundary, and source ID provenance. The positive replay after restoring identity proves there is a pending retraction for the negative cases to block.
- Verdict: `CHANGES_REQUESTED` for one specification alignment. The test requires an entrance mismatch to block transfer, while R6 and OpenSpec name address only. Explicitly include entrance corroboration in the rule and specify the treatment of empty entrance values so the test expectation and implementation use the same contract.

## Production lift identity R6 rereview

R6 and the OpenSpec scenario now require a verified address and matching entrance. R6 explicitly permits simultaneous absence of entrance, requires a nonempty address, and specifies normalization. The existing entrance mismatch test now follows the written contract. The executable delta and its captured wrong-lift RED are unchanged.

- Verdict: `APPROVED` for the R6 test delta.

## Registration-only R6 test review

- Reviewed candidate `8338e4cdc440d6f305651f7a7785543921d63240dc30240003cb99cc2c00cfea`, package `20261219T090324Z-ce9b0586c7`.
- The focused MariaDB test introduces a unique registration match with different addresses and entrances, an unrelated lift sharing the native numeric ID, and a pending retraction under an effective manual registration edit. The negative cases check leading zeroes, manual clearing, and a duplicate effective registration on an inactive lift. The production-handler fixture grants only source `id` and `regnumber` on the lift registry. Existing provenance, date-floor, documentary-item and native-priority assertions still apply.
- External RED record `1797670979548639000-c0f245a8a5054402b148d83d2071c2d6.json` captures the expected failure at the journal boundary: the previous implementation appends zero operations when the revised contract calls for item 28.
- Verdict: `APPROVED` for the registration-only R6 test delta.

## Literal registration value R6 test review

- Reviewed candidate `86dc8971f8ad9cbff2cd8cec9226f5fd86b658369c2565eb10ffe51bcf54592c`, package `20261219T090802Z-9b8e6e2238`.
- The new case assigns literal registration `"null"` to the matched lifts and sets the same effective registration through a manual edit on an inactive FM2 lift. A pending source removal must leave journal and revision intact. The preceding JSON null case independently verifies clearing. The retained RED produces a real `completion_retracted` operation, proving the new case detects the uniqueness failure.
- External RED record `1797671266652006000-aca600a186e44cf8b1f9be47f8346d8a.json`.
- Verdict: `APPROVED` for the focused Gate 3 delta.
