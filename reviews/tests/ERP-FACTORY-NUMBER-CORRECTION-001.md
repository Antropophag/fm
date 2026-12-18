# Test review: ERP-FACTORY-NUMBER-CORRECTION-001

- Reviewer: `plan_review`
- Test author: `root`
- Reviewed source: candidate `c10762fbd027a909d66616588ae290137f38b63e08479cda21617230063f2ab5`; package `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261214T123257Z-c3e87f9075/package.json`; snapshot patch SHA-256 `c9ffd16bfadd93af63bbf117461230bf6d14e624fb7fa812a37cbd4a373dd9dd`
- Specification: `ERP-FACTORY-NUMBER-CANDIDATES-001`, design D16 publication and correction increment
- Public seams: candidate publication; correction `read/houses/preview/execute`; persisted manual evidence consumed by pure preview
- RED evidence: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797251557504311000-d5bf08b2558f499a810889f972639fce.json` and `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797251568052243000-51896e6d68a744ad9946dd318ccceab5.json`
- Harness binding: Gate 3 `CHANGES_REQUESTED` at `2026-12-14T12:35:29Z`, plan SHA-256 `98cc6ee7aa19e18822503764e1fa546371252c3c3c3340978de1230e370c9780`.
- Verdict: `CHANGES_REQUESTED`

## Findings

1. Factor scope-wide unknown competitors into one deterministic paged collection plus compact object references. Do not materialize the global unknown set into every object, and do not truncate it.
2. Exercise database authorization for every public read surface, especially `houses` and correction `preview`, including inactive and reconcile-only actors.
3. Prove server-clock authority, caller-now-independent replay, all declared input/page bounds, and zero-write rejection before publication.
4. Complete command type, allowlist, length, action-specific field, request ID, revision, and fingerprint rejection coverage.
5. Expand the no-side-effect snapshot to established object-detail, factory, equipment, and integration tables.
6. Exercise persisted correction staleness after source-address change and revoke of a stale current event.

## Required changes

Resolve all six findings and prepare a fresh exact-source Gate 3 package. UI, Jobs, recovery epoch, assignment, providers, and rollout remain outside this review.

## Rereview — factorized evidence and protected bounds

- Reviewed source: candidate `6c90088aa37eea46d2425a454650074a00e6917698284a6b1e123aa1554145b6`; package `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261214T124221Z-1a243a4d79/package.json`; snapshot patch SHA-256 `c1b737c78b3ff822cd6a0555994785d7aa5b49ffc00ceadc694e8d66624fabb3`.
- Harness binding: Gate 3 `CHANGES_REQUESTED` at `2026-12-14T12:44:20Z`, plan SHA-256 `e9979c21c5a5bc989e2060eb36837b3d345ed2784d7c38fc03b97bd4887f0de5`.
- Verdict: `CHANGES_REQUESTED`

Five original findings are substantially closed. Three remaining oracle corrections are required:

1. Over-limit target and house inputs currently repeat one identity, so duplicate-identity rejection can pass without implementing the declared count limits. Use unique identities for 100001 targets and 20001 houses.
2. Verify authorization precedes unknown-scope discovery for `read`, `houses`, `preview`, and applicable execute paths using unauthorized, inactive, and reconcile-only actors.
3. Capture established-table state before role provisioning and allow only the exact role/single-permission delta; prove every other established table and counter remains unchanged.

The factorized 5000-by-5000 oracle, complete source pagination, command validation, server-clock replay, publication boundaries, stale correction/revoke flow, and post-provisioning established-table snapshot are otherwise coherent.

## Final Gate 3 rereview

- Reviewed source: candidate `4bc70429b3c6cca68298e63e1811c0dc9986dcd59c8824d1dca255050a307e18`; package `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261214T124804Z-d28fa8d22a/package.json`; snapshot patch SHA-256 `d891c76324c4035d9a63caf398888439009dc978761b70efd76b8de9c88bb197`.
- Harness binding: Gate 3 `APPROVED` at `2026-12-14T12:49:16Z`, plan SHA-256 `9949f8a34666f97010e58074df50f87afef812f0d2c0d1e8e34c8270ac0192de`, reviewer `plan_review`, author `root`.
- Verdict: `APPROVED`

All remaining findings are fixed. Over-limit target and house fixtures use unique IDs, FIAS identities and house tokens; unauthorized, inactive and reconcile-only actors are denied on both existing and absent scopes for read, houses, preview and execute before discovery; and provisioning is checked from a pre-provision snapshot with exactly one role ID plus one narrow permission as the only allowed identity delta. Replay preserves rows and counters, and all unrelated established tables remain byte-for-byte unchanged.

No finding remains within D16 publication, protected correction, manual evidence, factorized diagnostics and bounded input scope. UI, Jobs, recovery epoch behavior, source adapters, assignment, live providers, rollout and final code review remain separate.
