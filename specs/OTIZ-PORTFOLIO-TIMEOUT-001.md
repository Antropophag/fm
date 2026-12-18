# OTIZ-PORTFOLIO-TIMEOUT-001

## Incident and contract

After historical data restoration, GET /pilot/otiz timed out at 60 seconds. The public OtizPortfolioEconomy.read call on the matching clone took 65.1 seconds. With pageSize=1 it still took 64.0 seconds: 17 SQL calls, with 63.4 seconds in one reserve summary query containing 2,846 JSON_CONTAINS predicates. Health and login probes do not cover the authenticated OTIZ page.

This is a bounded correction of existing read behavior. Evaluate reserve and release evidence once per accepted snapshot, rather than once per catalogue object. Select only the required fields instead of complete historical input and projection blobs. Preserve per-object and global reserves, releases, approved/paid/payable totals, filters, pagination, output shape and actor permissions. Unknown or missing values retain their behavior. The query must not multiply JSON evaluations by the filtered object count. The public read on the production-sized clone must finish below 10 seconds, within the 60-second runtime limit.

GET /pilot/otiz and /pilot/otiz/objects capture identity and CSRF before releasing the read-only session, then perform the expensive read. Rendering must not reopen the session. A held OTIZ query must not block another GET with the same cookie. Payment mutations, authentication and CSRF checks remain unchanged. No schema migration, data repair, increased timeout, memory setting or persistent cache is introduced.

## Verification and delivery

Root owns regression tests and this contract; a separate executor changes the application files; final review is independent. The portfolio semantic test checks the bounded query, funds, filters and reserve release behavior. The real HTTP concurrency test covers overview, objects and payments. A private clone benchmark compares the complete model before and after the fix and renders the real routes.

Use a GitHub draft PR and exact-source CI, then the corporate GitLab deploy workflow. Continue the owner-requested accelerated route for this follow-up incident in the same restoration, retaining focused tests, independent review and backup while reporting CI status honestly. Do not run full local make test/verify. After deployment, verify the authenticated production OTIZ route and financial totals, not only health endpoints.
