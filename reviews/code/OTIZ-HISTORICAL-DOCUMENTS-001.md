# Final code review: OTIZ-HISTORICAL-DOCUMENTS-001 (R6 only)

- Reviewer: independent agent `/root/reconstruction_audit`; authored none of the implementation, specification, test, or fixture
- Implementation author: `/root/reconstruction_workbook`
- Test author: root orchestrating agent
- Reviewed exact source: `a96810c67fb08c287effe2ce8c7d790667216251697e63f007a2a8293767e09d`
- Reviewer package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261220T170334Z-8bc8f4d783/package.json`; verification plan SHA-256 `67e5ff07c9fc210bcc450c996c0a22e97b4940b369c77aad51cb594c4ec8cf2b`
- Scope: R6 historical PDF/JPEG read-only listing/download interface only. R1–R5 private reconstruction writer/data and production are excluded.
- Verdict: `CHANGES_REQUESTED`

## Exact implementation

```text
49423d6ed7946701623378a8d3b3cf25d8908a14783b3d6ea50d8df878b0bd1b  app/Otiz/HistoricalOtizDocumentEvidence.php
ead35003b5337f1ddcbe7b1617519a7863f1a9e1907a72d4d87b272ce3a103e0  app/YiiRuntime/Controllers/OtizSettlementV2Controller.php
d93dca972f5f7cce04c5c93106e4d02899c58aa7341a3f8338735d374d5d3f46  app/YiiRuntime/Views/otiz-calculation-v2.php
5877ead24ca80f2f7bdc2fdbf3bcbd037365060bdb356efb9d0245c0af15902f  config/yii/web.php
7e166fc83e23355918d533f83003e1fc8dd96e5b534c3b253053723a94c57ea8  tests/Yii2/historical_otiz_documents_001_test.php
```

## Evidence reviewed

- Exact-source R6 acceptance: record `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797786051322148000-563732667bf14a6491b85243f355fde1.json`; `GREEN`, output `PASS OTIZ-HISTORICAL-RECONSTRUCTION-001 R6`.
- Adjacent settlement profile: retained log `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/evidence/20261220-r6-historical-documents/yii2_otiz_settlement_v2_profile.log`; `yii2_otiz_settlement_v2_001_test: OK`.
- Fresh syntax checks: all four changed PHP/config files report no syntax errors.
- Fresh architecture check: **FAILED**, reproduced below.

## Finding

1. **BLOCKING — the new reader violates the repository SQL ownership boundary.** `app/Otiz/HistoricalOtizDocumentEvidence.php` directly prepares/executes SQL for authorization, calculation and event reads (`:30-32`). On the reviewed exact source, `make architecture-check` reports three new non-baselineable violations:

   ```text
   ARCHITECTURE CHECK FAILED
   - sql_ownership: new violation (1x): sql|app/Otiz/HistoricalOtizDocumentEvidence.php|0090e580e9d52a01
   - sql_ownership: new violation (1x): sql|app/Otiz/HistoricalOtizDocumentEvidence.php|5dc5555d525e4dc9
   - sql_ownership: new violation (1x): sql|app/Otiz/HistoricalOtizDocumentEvidence.php|a8d332d3893239c8
   ```

   The retained evidence directory contains only the R6 acceptance and adjacent settlement logs; it does not contain the claimed architecture or change-verification pass. The fresh result is authoritative for this review.

   Move persistence into the repository's permitted MariaDB adapter ownership boundary (for example a narrowly named MariaDB repository/reader injected into the application owner), while retaining the public `HistoricalOtizDocumentEvidence` seam and all approved R6 behavior. Do not baseline or waive the new SQL. Rerun the exact R6 acceptance, adjacent settlement regression, architecture check and mapped change verification on the corrected exact source, then request independent final rereview.

## Conformance assessment

Apart from the architecture blocker, the reviewed implementation conforms to the R6 behavior: accepted-only metadata, exact event locator ownership, strict metadata/base64/size/hash/signature validation, PDF/JPEG whitelist, safe filename and headers, GET/HEAD behavior, RBAC/not-found isolation, escaped UI links, current-certificate separation and read-only database observations. The scoped native connection correction also restores the accepted calculation page under differing legacy/process prefixes; the adjacent settlement profile is green.

## Required changes

Correct the SQL ownership violation without changing the approved R6 expectations, retain fresh exact-source evidence, and request final rereview. This verdict does not affect the already recorded R6 Gate 3 approval and grants no R1–R5 or production authorization.

---

## Final correction rereview — 2026-12-20

- Reviewer independence: unchanged; this reviewer authored none of the correction.
- Corrected exact source: `d19f67f308082abb5c4b5f8e4e70597703cfc66ed46c7150e02cc43c4b1016b6`
- Corrected package: `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/packages/20261220T171545Z-89b82cdff5/package.json`; verification plan SHA-256 `b7fadf1233cc01ce191607d74058ae4550ba2cdab8cf6d04950435ae759a8cd1`
- Final verdict: `APPROVED`

### Prior finding disposition

1. **Resolved — SQL ownership restored without waiver.** The public `HistoricalOtizDocumentEvidence` seam is now a SQL-free facade (`app/Otiz/HistoricalOtizDocumentEvidence.php` SHA-256 `4e81a39ccb31f96338666d1eabdacf2d9b1c7cfff5dd48a455fa8237ecbf254f`). Persistence moved unchanged into the explicitly MariaDB-owned adapter `app/Otiz/MariaDbHistoricalOtizDocumentEvidence.php` SHA-256 `3aef3f3079a31c8adc0f11a462810fa556f6112b1fa585bf4a46990a26f8b850`. The architecture policy maps both R6 paths to the existing OTIZ integration verification boundary; no SQL baseline exception was added.

   Exact architecture evidence `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/evidence/20261220-r6-historical-documents/make-architecture-check.log` SHA-256 `5b1169033ca6828e847cd1eb03aae1e9c9520ce3c22d6b1f1656d7337c6be4ec` reports HTTP qualification PASS and `ARCHITECTURE CHECK PASSED (8 rules)`. Listed file-size messages are advisories outside this R6 delta.

### Final exact-source evidence

- R6 public acceptance: harness record `/Users/antropophag/.local/share/fmonitor-2/delivery-harness/records/1797786821774042000-e352bb0120414fe08f64e1514b2aaf1e.json`, exact source `d19f67f...`, `GREEN`; retained log SHA-256 `dc3f20f5b0777e26e8ada6fb96eac468075fe3a3b4f556fadb4346a87ae0bb4b`.
- Adjacent settlement profile: `yii2_otiz_settlement_v2_001_test: OK`; retained log SHA-256 `371db582d0ea3f229ac6c9367814429b272aa7b678a078d41f6b4b0e6f8febfd` and source digest `9db72d1d5b0af3ca7cae73e3270252390cb46d7d5e106a4b26024e0d4c984a9f`.
- Change-verification unit matrix: 18/18 PASS; retained log SHA-256 `ac8f27dae8f969940ce2b2748075bfb21616e22eb1d668816c4b2c0b194908e6`.
- Final implementation hashes remain:

  ```text
  ead35003b5337f1ddcbe7b1617519a7863f1a9e1907a72d4d87b272ce3a103e0  app/YiiRuntime/Controllers/OtizSettlementV2Controller.php
  d93dca972f5f7cce04c5c93106e4d02899c58aa7341a3f8338735d374d5d3f46  app/YiiRuntime/Views/otiz-calculation-v2.php
  5877ead24ca80f2f7bdc2fdbf3bcbd037365060bdb356efb9d0245c0af15902f  config/yii/web.php
  7e166fc83e23355918d533f83003e1fc8dd96e5b534c3b253053723a94c57ea8  tests/Yii2/historical_otiz_documents_001_test.php
  ```

### Final assessment

No blocking R6 findings remain. The corrected module keeps the approved accepted-only, scoped, read-only contract; exact PDF/JPEG integrity and safe headers; authorization/not-found parity; current-certificate separation; escaped UI links; and zero-mutation behavior. The native connection remains deliberately independent of the legacy/process-prefix Yii connection, and the adjacent real settlement profile confirms that accepted calculation rendering still works.

**APPROVED for R6 code only.** This final review allows the normal exact-source CI/release path for the historical document interface. It does not approve R1–R5 private reconstruction data/writer, any data application, production data mutation, or deployment by itself.
