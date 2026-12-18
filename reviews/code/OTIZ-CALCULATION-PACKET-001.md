# Code review: OTIZ-CALCULATION-PACKET-001

- Reviewer: independent agent `/root/review_packet_recovery`; author of neither contract/test nor configuration implementation.
- Implementation author: `/root/packet_config_executor`; root authored contract, diagnostic operation and regression.
- Model limitation: reviewer inherited the parent model (GPT-6 per session context); requested `gpt-5.6-sol / low` was unavailable. No claim that the requested model ran.
- Reviewed source: base `862e2d048580e33dc234f669c9100d2ec8830516` plus retained snapshot `/private/tmp/fm-new-calculation-diagnosis/final-source`, patch SHA-256 `f97148a91b486cce5685ef173a37ba7c33545ebd345777e85c885cfe8dcd7123`. Restored with `tools/delivery/review-source.py restore` into `/private/tmp/fm-new-calculation-review`; reviewed all seven changed files.
- Package: `20261218T073133Z-d8c34178e1`; candidate `bcd8a110f1393b5cd178d634515390b8690ee27b94b8d2520cc2a911041c8667`, executable source `56bfe34c8ab5c03708c8dcc7ef4dbb1cc1a6e6d172b812ad6ed7cb93f336d6b5`.
- Additional reviewed documentation-only correction: swapped focused-test totals corrected to change verification 18 / architecture guard 59 in `docs/operations/otiz-calculation-packet-20261218.md`; resulting file SHA-256 `b3797ac2052bbb60cd090642d8afd4dc8d0f3b70cc5e8a7289558578225eeb9b`. Compared all seven candidate files against restored snapshot; this one-line correction is the only delta. This review record is a subsequent documentation addition.
- Specification: `docs/operations/otiz-calculation-packet-20261218.md`.
- Verdict: `APPROVED` for the bounded source change. Exact-source CI and permanent production deployment/recreation remain pending.

## Preliminary and Gate 3 review

Preliminary operational recovery was APPROVED: isolated packet probe, GLOBAL capacity increase without restart, fresh connection, public createDraft under outer rollback, and targeted absence checks for revisions/events/operation. Reviewer inspected createDraft/operation, InnoDB migration declarations, Yii nested transaction implementation and runtime/production Compose without server calls or secrets.

Preliminary source review and Gate 3 were APPROVED before executor implementation. The regression SHA-256 was `3c60370fcccd4d3b0c30a646c337e75ed2ce6e1c321a03c85e8affda5e1f2600`; reviewer independently ran its expected RED for missing runtime db option. It checks the db service command in both Compose files and the generator template, rather than a loose whole-file substring. The implemented test bytes are unchanged.

## Scope and evidence

Production changes add exactly `--max-allowed-packet=64M` to the three db command arrays. Existing image selection, credentials, mounts, durable volumes, health checks and other startup arguments are preserved. No application, schema, rights or financial semantics change. The setting is a bounded transport-capacity correction, with increased possible per-connection packet memory as the material operational tradeoff.

Reviewer reran the contract test and `python3 tools/delivery/render-dependencies.py --check` on the restored source: PASS. `git diff --cached --check` passed. Examined focused harness record `1797579085301902000-bbf705159d0b435faec7bbc4a06d3ac8`: command GREEN, exit 0 and matching candidate/start-end source. Examined retained logs `/tmp/fm-new-calculation-diagnosis/change-verification.log` (18 tests OK) and `/tmp/fm-new-calculation-diagnosis/architecture-guard.log` (59 tests OK). Earlier parallel-fixture source drift remains explicitly UNKNOWN; the subsequent short contract run supplies exact-source evidence. No local full suite was run by this reviewer.

Root-provided runtime evidence: old 16 MiB limit rejected a 20 MiB parameterized packet; fresh connection at 67108864 accepted it. Public builder produced 255 candidate objects and createDraft admitted 219 under existing rules; input/projection total was 20311467 bytes. Public create/rollback succeeded in 17.39 seconds and fresh-connection checks found zero diagnostic revisions/events/operations. The intermediate overlong diagnostic operation ID failure is retained, not attributed to the application. Final root readback reports GLOBAL=SESSION=67108864, saved calculations still 242/max ID 242, healthy containers and unchanged seven-day DB uptime. Reviewer did not independently call production.

## Findings and disposition

- Documentation test totals were transposed: fixed and independently compared as the additional one-line delta above.
- Prior authorship ambiguity: fixed; root test/spec and separate configuration executor are explicit.
- Prior object-count clarity: fixed; 255 builder candidates versus 219 admitted draft objects are explicit.
- No remaining blocking findings in the agreed seven-file scope.

## Required changes and limits

None for source approval. This is not a PR-ready, merged or deployed assertion. Full selected exact-source CI is pending; keep the PR draft until required checks and feedback gates pass. Permanent configuration deployment and actual container recreation are pending. Runtime GLOBAL recovery is separately verified and would not by itself survive restart. No live restart or other production mutation is authorized by this review record.
