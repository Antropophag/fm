# ФИО автора расчёта ОТиЗ — 21.12.2026

Owner requested a short fix, then explicitly waived extra gates/agents and authorized draft PR, CI corrections, GitHub merge and GitLab production deployment. Root authors regression and implementation. No independent review claimed.

GET /pilot/otiz/payments must show the calculation author's full name from the local user directory, including inactive authors. Missing or blank names display «Пользователь недоступен», never the numeric user ID. Escape names as text. Preserve calculations with missing users, pagination, filters, amounts, stored actor identity and saved financial history. Read-only correction; no schema or financial command changes.

Focused HTTP regression covers a distinct inactive author, HTML characters, blank and missing directory entries. Full suite runs only in GitHub CI. Logs remain outside Git.

Local evidence: HTTP regression RED (expected full name, actual 9199), then GREEN; object_payment_hold_001 GREEN. Root cause: register SELECT omitted author_name, and the view fell back to actor_user_id. LEFT JOIN preserves orphaned authors; existing Html::encode escapes the label.
