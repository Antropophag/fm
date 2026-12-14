# Test review: ERP-FACTORY-NUMBER-SCHEMA45-001

- Reviewer: `plan_review`
- Test author: `root`
- Reviewed source: candidate `577c31871aecaad51c060ecdaa96e502d63991f1262f364883f4fe6e646f20fb`; package `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261214T122038Z-97f2de0ed5/package.json`
- Specification: `ERP-FACTORY-NUMBER-CANDIDATES-001`, design D15 reconciliation schema 45 storage contract
- Public seam: `FactoryNumberReconciliationSchemaMigration::apply/assertCompatible`
- Intended RED: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797250827219572000-59b77f5d85834efb83c106f46e711e35.json`, missing migration class
- Binding correction: a premature `APPROVED` was recorded at `12:21:23Z` while the wrong active binding was selected. It is invalid and superseded by the exact schema binding `CHANGES_REQUESTED` at `2026-12-14T12:23:03Z`, plan SHA-256 `2ec7b1dc1a470ae94ab3d4e66febc2018c077b5a918e0d97516404542a3a5a67`.
- Verdict: `CHANGES_REQUESTED`

## Findings

1. `fm2_factory_address_current` can reference an address event with a different scope, subject, or revision because it has only an `event_id` foreign key. `fm2_factory_match_heads` can similarly point a scope head at a run belonging to another scope. The schema must structurally preserve the lineage represented by its redundant identity columns, using composite unique keys and restrictive foreign keys or an equivalent design. Add negative SQL probes for cross-scope and mismatched-revision links.

2. The drift loop explicitly skips `fm2_factory_paid_attempts`. A compatibility implementation that never validates that table could pass the current oracle. Exercise column/index/check/foreign-key drift for paid attempts through both `assertCompatible` and `apply`, with another safely removable sibling absent, and prove fail-before-write behavior.

3. Interrupted-prefix recovery does not assert the exact created suffix, exact table delta, or empty replay lineage. Assert `tablesCreated` equals the missing suffix for each prefix, no unrelated table is created, and replay reports no created tables.

## Required changes

Resolve all three findings and reprepare a fresh exact-source schema 45 Gate 3 package. Schema 45 implementation remains unauthorized until approval.

## Corrected Gate 3 decision

- Reviewed source: candidate `558b7e3d6a88ec8847aecdee29a500c498a6a704015c94a3a155d86cac449a13`; package `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261214T122524Z-4a33eacb30/package.json`; retained snapshot patch SHA-256 `121b77eb18f9b42b0b7afda8f8d1afdd484033229d2bff12838dae55103677d1`.
- Evidence: intended RED `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797251113366495000-83b2d83d4baf4f2bac9385bfea90c235.json`, missing migration class.
- Harness binding: Gate 3 `APPROVED` at `2026-12-14T12:26:17Z`, plan SHA-256 `b8464a13f53926a7083523eb83d0c76c2f525cfe0e66966a728606e79d0573cb`, reviewer `plan_review`, author `root`.
- Verdict: `APPROVED`

### Findings disposition

All three findings are fixed.

1. Heads now use composite `(scope_key,run_id)` lineage to a unique run identity. Current corrections use composite `(scope_key,subject_key,revision,event_id)` lineage to the exact event. Independent SQL probes reject cross-scope, cross-subject, and cross-revision references.

2. Paid attempts now undergo compatibility drift through column, unique single-flight index, foreign key, state check, and inflight check changes while rematch is absent. Both compatibility seams must fail without recreating the missing sibling.

3. Every interrupted creation prefix asserts the exact unprefixed `tablesCreated` suffix, the exact 129-table recovery inventory, preservation of existing populated siblings, and an empty replay creation list.

The literal fixture remains reachable in dependency order with the strengthened composite keys. No remaining finding exists within the bounded schema 45 storage contract. This approval does not cover application writers, readiness/recovery implementation, admin HTTP/UI, assignment, live providers, rollout, or final code review.

## Gate 3 delta — semantic CHECK compatibility

- Reviewed source: candidate `6c90088aa37eea46d2425a454650074a00e6917698284a6b1e123aa1554145b6`; evidence `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797252098268268000-69da1493187b4516948a2f96d1483baa.json`.
- Harness binding: Gate 3 `APPROVED` at `2026-12-14T12:44:54Z`, plan SHA-256 `5b29a91e4a9a0b6152aea7b84d94c0598cf49b5aca1d798c108cb923f3534779`.
- Verdict: `APPROVED`

The logical-regrouping probe preserves flattened tokens while changing truth conditions, proving compatibility cannot erase meaningful parentheses. The binary-literal probe changes only `'reserved'` case under binary collation, proving compatibility cannot lowercase string literals. Both seams must reject without repair. No finding remains within this semantic schema delta.
