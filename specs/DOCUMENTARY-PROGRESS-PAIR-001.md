# DOCUMENTARY-PROGRESS-PAIR-001

Owner correction17.12.2026: work checklist contributes up to85%; the final15% is earned only when BOTH PTO and declaration are proven within the report cutoff. No intermediate documentary10% or5% accrual. This supersedes the unsupported split eligibility in OTIZ-EXCEL-INPUTS-001 §7 and the PTO-only premise of settlementV2 U02.

## Bounded correction

- NativePremiumInputs progress: neither document, PTO alone, or declaration alone adds0bp; both add1500bp. Existing document date/recorded-time and correction cutoffs remain authoritative.
- SettlementV2 new draft: no documentary entitlements unless both documents qualify for the same report. With both, their total is15% of the existing fund. Existing entitlement keys and per-key amounts remain compatible so already accepted/paid rights do not become new rights. Recognition dates and identities are not rewritten.
- Preserve existing per-right document and contribution freshness. A missing paired document must remove documentary rights, so existing current-payment freshness checks reject a draft whose required pair no longer qualifies.
- Existing saved calculations, claims, payments, history and exports stay immutable. No SQL rewrite, migration or schema/frontier change.
- PTO independently remains the stopping date for overdue calculation. This correction does not change deadline policy, norms, recipient allocation or UI (which already requires both documents).

## Verification

Real native input reader with full checklist:8500 without docs;8500 with PTO only;10000 with both. SettlementV2 builder:0 documentary gross before the pair,9750000коп with both for65000000коп fund. A missing/future paired document contributes no documentary rights. Root/correction cutoff behavior and contribution freshness must still pass. Already paid paired rights produce no duplicate entitlement; saved history does not change.

Delivery: small established-behavior fix; root authors specification/tests, separate executor changes production readers, independent final review. Prior owner waiver of project gate ceremony persists; full exact-head GitHub CI and GitLab deployment remain mandatory. No local full make test/verify.
