# Test review: ERP-FACTORY-NUMBER-PREVIEW-SCHEMA44-001

- Reviewer: `plan_review`
- Test author: `root`
- Reviewed source: candidate `6fe18923119de6fa0a4ae027fcfb6720e621e49de3fb3f12cdd2cda28d8644a7`; package `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261214T113225Z-147330d3c6/package.json`; retained snapshot base `fc84c5a047cc2a8a0643dd7b84e46eab1e0f1b82`, patch SHA-256 `a49bb4e73500c25e8fe221af06bd10fb493fc1173335c93f20fa77099c22c8af`
- Agreed review scope / prior findings disposition: bounded observed ERP postal grammar plus owner-authorized compatible schema `43 -> 44` prerequisite. Prior findings are closed: readiness and forward-recovery tests are mapped with exact RED evidence; every valid interrupted creation prefix `0..6` is recovered; an already populated compatible seven-table schema 44 is preserved exactly through readiness, no-op apply, canonical ledger adoption, replay, backup, and restore.
- Specification: `ERP-FACTORY-NUMBER-CANDIDATES-001`, observed postal grammar and “Preserve established address schema before reconciliation storage” requirements
- Public seams: `FactoryNumberMatchApplication::preview`; `CanonicalMigrationApplication::run`; `AddressRegisterImportSchemaMigration::apply/assertCompatible`; runtime readiness and recovery
- Evidence: core graph GREEN record `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797247942290780000-bf7d9208c6354baf886d36ddde51f28d.json`; grammar intended RED `1797247942290792000-ac3f7364e7264cd19aed3828620ce352`; schema intended RED `1797247942290810000-2153f6a552324589a8c4f02d52b660af`; backup/restore intended RED `1797247942290813000-e396550d1c8749989bc60caa6a3a7e73`; readiness intended RED `1797247943505213000-beddf3c24825407e8c7dde75796d1cbc`; forward-recovery intended RED `1797247943505171000-bb28eb996a9c41f399899c5d2a7ae14b`.
- Harness binding: Gate 3 `APPROVED` at `2026-12-14T11:33:05Z`, plan SHA-256 `52e4c0d26f0e2f5cce929c42633d5e439f3c83e04ec601e4be61d515d13f0534`, reviewer `plan_review`, author `root`.
- Verdict: `APPROVED`

## Findings

None within the agreed bounded scope.

The postal grammar test derives privacy-safe synthetic cases from the archived 15,066-row family summary. It checks common prefix and suffix geography/street forms, postal/country markers, typed house/corpus/building and entrance/lift tokens, ordinal streets, foreign geography, missing geography, ranges/lists/leftovers, raw-value preservation, zero paid calls, and rejection of the internal 1C address reference as FIAS authority. Unknown inputs remain reviewable rather than becoming cheap exclusions or qualified matches.

The schema oracle preserves the established migration 44 identity from exact source `0809c920`: production migration and recovery inventory hashes are fixed in the design, and the predecessor fixture is byte-identical to that lineage. Tests independently verify canonical order, exact table inventory and allocation-counter counts, populated schema 43 preservation, all valid interrupted schema 44 prefixes, fail-before-write semantic drift, prefix boundaries, idempotency, exact cache/chunk constraints, populated schema 44 rows/DDL/counters, read-only readiness, and real backup/restore. Historical recovery continues to use its exact old image followed by the existing forward-migration protocol.

The RED failures are specific: postal behavior is absent from the current parser, while schema/readiness/recovery tests fail because the schema 44 production dependency has not been implemented in this source. Core graph behavior remains GREEN.

This approval does not cover schema 45 reconciliation storage, catalog/provider authority, live source qualification, paid provider behavior, import application or UI, administrative reconciliation, address correction mutation, factory-number assignment, downstream lineage, rollout, PR, merge, or deployment. It does not constitute final review of the existing core implementation or either forthcoming executor result. Separate final review and exact-source verification remain required.

## Required changes

None.
