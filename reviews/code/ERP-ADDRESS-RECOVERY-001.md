# ERP-ADDRESS-RECOVERY-001 — independent final review

Reviewer: separate read-only Codex CLI session
`01a29453-eca9-7d30-9a30-7f9c40e2fcf0`, selected model `gpt-5.6-sol`, low.
It authored neither root's specifications/tests/operator nor the separate backend
and UI executors' implementation.

Reviewed commit: `8063c95332dd7159ef0af92217a96fd08cd1e44d`.
Base: `64ffc4f32964118234512a7dda6e65ed26589628`.
Candidate source: `ace7ebb3fd0f7944d7a09ef6cc5254a969049b4576db78be1e33c4bafeba3c28`.
Executable source: `5a1169342c465352b30b12eceff918a0bfe1d7ce5efba03b1eaf3941914ca6be`.
Package: `20261220T173607Z-0eeea49937`, SHA-256
`d17c75a69467eaf34122cbbfe0d45a35459d9f213c73c7c4f4dd253ce96f508f`.

## Verdict

Code: **APPROVED**. No remaining material findings.

Operator plan: **APPROVED CONDITIONALLY FOR EXECUTION** after exact-source CI,
normal deployment, verified fresh backup, verified paused background consumers,
matching deployed image/code/release, and fresh independent live-shadow review.
The reviewed operator SHA-256 is
`652f84933b2f92877dc81641e31fa95b6f845914f36957c7526cfb9ac6543ee3`.
Consumers must be restored to their recorded prior states after verification.
This approval does not claim that CI or production execution has occurred.

## Findings resolved

1. Local rematch no longer depends on legacy/ERP connections or credentials;
   daily acquisition retains normal source validation. Its Gate 3 delta was
   independently approved before implementation.
2. Partial operator batches resume from exact persisted receipts and audits,
   including lost checkpoints and replay after a changed publication head.
3. Verification requires every reviewed command and rejects missing/unexpected
   assignments rather than checking only the five reported objects.
4. Independent live review is strictly bound to reviewer/author separation, time,
   source/release/code/operator/shadow/before hashes, scope/run/revision/count,
   and the retained original review artifact.

Seven exact-source acceptance checks were GREEN. Architecture and governance
checks passed; the latter ran18 checks. Full-data memory-only parity preserves
all48,030 source rows and2,846 targets:869→417MiB. Interactive public preview is
byte-equivalent at396→32MiB. The isolated199-assignment rehearsal recorded no
nonempty overwrite or other target-field change, with199 successful replays.

Complete verdicts, logs, screenshots, package snapshots and operator/rehearsal
artifacts remain under `~/.local/share/fmonitor-2/osipenko-diagnosis-20261220/`
and the delivery harness evidence home. Only this review record and its delivery
record link are added after approval; reviewed application/test/policy bytes are
unchanged. Exact-source CI remains required on the resulting committed head.
