# Final review: ASSIGNMENT-ORDER-DOCUMENT-TEMPLATES-001

- Reviewer: Codex, independent complete-candidate Gate 5 reviewer
- Authors: root authored specifications, tests and fixture deltas; separate sol/low executors authored implementation; reviewer authored neither
- Base: `614e42fd54ed65be905e2070c2414b5e5b376882`
- Reviewed prepared snapshot: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261216T095909Z-5847b4b121/snapshot`
- Reviewed Git head: `614e42fd54ed65be905e2070c2414b5e5b376882`
- Reviewed candidate source before this report: `450219841b48adcfbe5109a9cb05a4f41c51b875bad967aa5d16c099fe09e188`
- Reviewed executable source: `6eb6d1859c504fe99fbf16122d21e45efe82bfa40c5f9d5b87dfea76bc35075c`
- Scope: A1–A8, ADR0005, all code/tests/documentation/policy delta from base, retained RED-to-current regression delta, focused verification inventory and isolated rechecks
- CI state at review: exact-source GitHub CI pending/UNKNOWN; the bounded local Compose smoke was interrupted before image/services and is not GREEN

## Findings

None.

## Review

The two document forms, common appendix, inclusive `start + N - 1` deadline, predecessor selection, passive PDF constraints, pagination, and historical download behavior match A1–A6. The AP norm is fail-closed and has one registered public write seam, `ContractNormApplication::record`, consistent with ADR0005.

The A7 owner validates transport and provenance, requires an active authorized manager/FKR actor, rechecks authority on replay, serializes revisions, preserves append-only history, rejects ambient transactions, and distinguishes uncertain commit/rollback outcomes. The reader validates the complete revision/provenance chain and does not fall back to older evidence or planned dates. The console adapter validates the whole input before application and reports each row.

The card, PDF generation, native premium inputs, and explicit recalculation consume the same AP evidence. Missing or corrupt evidence blocks new output with explicit diagnostics. Existing PDF bytes, published calculation snapshots, payouts and historical facts remain unchanged. Import provenance and source evidence are retained.

The root-only regression/fixture delta is credible: retained RED demonstrates the invited-identity authorization defect and ambient-transaction durability defect before their fixes; current assertions exercise the corrected public owner and uncertainty/replay behavior. The five mapped acceptances are exact-source GREEN. The isolated browser and recovery rechecks are GREEN. The Compose interruption remains an explicit exact-source CI obligation and is not treated as approval evidence.

## Verdict

`APPROVED` for independent final Gate 5 review, conditional only on the already-required exact-source GitHub CI before publication/readiness. This review does not mark CI GREEN and does not authorize merge or deployment.
