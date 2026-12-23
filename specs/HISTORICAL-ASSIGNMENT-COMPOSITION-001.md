# HISTORICAL-ASSIGNMENT-COMPOSITION-001

## Простыми словами

Подписанное историческое распоряжение может содержать уже уволенного монтажника.
ФМ сохраняет такого участника и показывает исходный состав без изменения его
кадрового статуса. Это не разрешает новое назначение или открытие работ через
обычные команды и не разрешает выплату уволенному.

## Owner scope — 2026-12-17

Owner authorizes the 255-object documented composition package, including dismissed
members, direct reviewed data insertion after a fresh production backup. Code must
first pass a draft GitHub PR and exact-head CI, then corporate GitLab MR/deployment.
Project gate ceremony waived; independent source-data and final code/operation
reviews remain mandatory. Root authors contract/tests; separate executor authors
production implementation. Historical dates and identities are never invented.

## Stored historical proof

Existing selection members may use `employment_proof_kind=historical_order` with
`full_snapshot_json` containing exactly these keys in this order:
`installationCaseId`, `assignmentOrderId`, `installerTabId`, `originalRevisionId`,
`originalSha256`, `orderDate`. Numeric IDs are positive integers. The revision is
an actual immutable original revision in the same case/order/composition. Its
PDF SHA256 and document date must match. A retained non-current revision remains
valid evidence after a later correction of the original. No recursive call into
original/application readers is allowed when proving this relationship.

The member snapshot retains truthful `employed` or `dismissed` status at capture.
Unknown employment-from/to dates remain NULL. Documentary assignment is not an
assertion of employment today. Malformed proof, missing original, any wrong
case/order/member/revision/hash/date, or mismatching composition identity/hash
must be rejected by canonical composition and global readiness reads.

## Boundaries

- Native selection commands still require current eligibility and cannot create
  historical proof through user-provided arbitrary fields.
- Native opening/application eligibility remains unchanged.
- Current workforce records and previous financial snapshots are unchanged.
  Existing reserved-shares payment policy excludes dismissed recipients from new
  payable amounts without reallocating their historical contributions.
- Pending/confirmed/applied card read models must not turn a stored dismissed
  historical participant into an employed participant.
- Database successor47 preserves prior schema/data and makes only the necessary
  selection-member check changes. Fresh setup, upgrade, readiness, runtime
  backup/restore and verification catalogue must agree on the new frontier.
- Direct operation inserts original evidence and its historical composition in
  one transaction, preserves all old rows, and uses actual operator/import time.
  The 255-object operation does not open work, assert actual starts, create
  checklist/PTО facts, or calculate/pay money.

## Owner-authorized historical reconstruction — 2026-12-23

This bounded correction follows the current lean `docs/development-process.md`,
not the retired author/gate ceremony recorded above. Legacy FM proves progress,
not installer assignments. Signed orders prove assignment; confirmed ОТиЗ payments
independently prove the paid recipient's participation. A later order must not
replace payment-confirmed historical attribution.

For object32618, the owner provisionally authorizes the executor identified in
the private reconstruction plan for all historical work, with the assignment
documented retrospectively. This is an
explicit provisional owner assumption, **not** an already received FKR confirmation.
Other unsupported historical assignments must remain unresolved rather than be
inferred from today's roster. Ordinary assignment/opening eligibility is unchanged.

Any authorized data repair needs a fresh backup, isolated rehearsal, exact before/
after audit, stale-source guards and postcommit public reads. Preserve accepted
snapshots, paid claims, actual payments and financial amounts; do not replay the
already committed current-state repair as a new operation. Historical effective
work/assignment dates are distinct from the actual technical recording time.

## Required verification

A historical dismissed row with genuine matching original must pass registered
composition reads and schema proof; no-proof dismissed and every wrong binding
must fail. Test old employed selection compatibility, read-only behavior, truthful
card status, immutable-old-revision proof, migration replay/upgrade, recovery
inventory, ordinary command rejection, and reserved-share payment behavior.
After exact-source CI/deploy, independently review exact operation/data hashes,
create and verify a fresh backup, apply transaction, then reread all255 cards and
original download/read seams including four objects with dismissed participants.
