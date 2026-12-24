# FMonitor 2.0 constitution

## Current priority

- Read `docs/operations/current-delivery-goal.md` once at task start/resume;
  reread only after it changes. It owns the queue and pause state, not live PR/CI facts.
- Owner-authorized lean loop: one primary agent may write specifications, tests
  and implementation. Mandatory Gates 1–5, separate authors, independent final
  review and automatic role-package preparation are retired. Delegate only a
  bounded independent task when useful or explicitly requested.
- For implementation or delivery, use `docs/development-process.md`.
  Existing gate records and planner `required_reviews` are historical/tooling
  metadata, not instructions to restart the retired ceremony.

## Continuing rules

- For product decisions, read relevant sections of `PRODUCT.md` and `CONTEXT.md`;
  for pilot behavior, the relevant contracts in `docs/fmonitor-2-pilot-spec.md`
  and `docs/fmonitor-2-pilot-data-model.md`. Tooling/docs-only work does not need them.
- For issue labels and backlog filters, use `docs/issue-labels.md`.
- New migration slices use `openspec/`; bounded corrections use the existing
  task record. Keep acceptance criteria observable without duplicating them
  across specs, handoffs and review packages.
- Preserve append-only domain history. State changes belong to one explicit
  public application seam; screens, HTTP, imports and cron do not own domain facts.
- `rapid-pilot/` is an oracle/temporary adapter, not a destination for domain
  logic; follow its local rules. `../fmonitor` is read-only evidence. Consume
  only public exports from `../shlz-ui`. Keep primary evidence and secrets outside Git.
- Preserve WIP, authorization and working stands. Merge, deploy and live writes
  need task authorization; removing agent gates does not grant these permissions.

## Заголовки и описания PR и MR

При создании и редактировании PR и MR пиши по-русски. В заголовке назови
само изменение. В описании объясни коллеге, какую проблему решаем и что
теперь происходит. Если важны ограничения, действия при обновлении или
результаты проверки, приведи конкретный сценарий или замер.

Сверь текст с изменениями в целевой ветке, особенно при переносе нескольких
PR в один MR. Убери отчёт о работе агента, согласованиях и переносе между
репозиториями. Ссылки оставляй только как дополнение. Перед публикацией
прочитай текст без ссылок: понятны ли причина, результат и последствия?

## Focused verification and CI failure triage

- Run bounded checks for changed behavior. Never run full `make test`/`make verify`
  locally without an explicit owner override; use the existing exact-source CI
  consumer for the full matrix. Repeat checks only after relevant changes,
  failures or new evidence. Keep full logs outside Git and summarize failures.
- Changes to `app/PilotHttp/*.php` must pass
  `php tests/InstallationProcess/pilot_http_auth_001_global_calls_test.php`
  before commit/push. `make architecture-check` includes it; the lower-level
  `tools/architecture/check` does not.
- For CI failures, collect the complete failed-job and `REGRESSION_FAILURE`
  inventory and inspect every failure before pushing a correction.
- Existing CI selection, branch protections and hosting readiness requirements
  remain unchanged. Missing enforcement/adapters stay `UNKNOWN`, never GREEN;
  do not repeat same-source GREEN solely for those gaps.
