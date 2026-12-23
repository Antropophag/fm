# Lean delivery process

## Authority and scope

Owner decision in the current task: «оптимизировать луп, отказаться от гейтов
и избыточной передачи контекста между сабагентами»; implementation authorized
by «Делай». This is the default project workflow, not a one-task exception.
It supersedes mandatory Gates 1–5, author separation, independent final review
and state/prepare/package prerequisites in older project records.
Historical approvals remain historical; retired gates are not newly APPROVED.

## Working loop

1. Establish checkout, branch, revision and WIP. Read the short current goal;
   follow only the current assignment. Search for relevant files before reading
   implementation; reuse unchanged material already in context.
2. State the observable result and material constraints. For a bounded fix,
   use the existing task/contract; for a new migration slice, use OpenSpec.
   Ask only about unresolved choices that materially affect the result.
3. One primary agent writes the necessary specs, tests and implementation.
   Add a focused regression for changed behavior; use RED when practical.
   There is no mandatory review dispatch, verdict cycle or per-stage commit.
4. Run bounded checks covering the changed behavior and affected boundaries.
   Inspect the diff; report failures and unverified risks honestly. Stop when
   the requested stage is complete, rather than automatically opening the next.

## Context and delegation

- Load product/pilot documents only for affected product semantics; tooling
  changes do not require the product corpus. Read archive/history only to answer
  a concrete question. Keep the current goal short; move old entries to history.
- Delegate only an independent bounded task with a clear benefit, or an explicit
  owner request. A second agent is optional, not a lifecycle stage. No model or
  author split is imposed by this workflow.
- Pass outcome, exact checkout/source, relevant file paths/constraints and return
  format. Use `tools/delivery/handoff-template.md` if needed. Do not copy the full
  conversation, historical goals, repository corpus or previous agents' reports.
- Ask for findings/changes/checks/blockers, not a new plan for the whole project.
  Send follow-up deltas and unresolved findings rather than repeating the package.
- Read-only advice needs evidence for the recommendation, not a delivery plan.
  Do not run `harness.py state/prepare` or fetch remote CI on every prompt/resume.

## Verification and publication

- Keep full local logs outside Git and show concise status/relevant failures.
  `harness.py run` is optional log capture; direct focused commands are sufficient.
- Full local `make test`/`make verify` remains prohibited without explicit owner
  override. Use existing exact-source CI selection for the full matrix. FAST and
  docs modes keep their existing conditions; this decision does not weaken checks.
- Generate a verification plan only when needed by the selected CI consumer or
  explicitly requested diagnostics. Planner `required_reviews` does not mandate
  agent gates. Legacy admission/review tooling is not the normal work loop and
  must not be used to manufacture approval. If publication tooling still blocks,
  report the actual blocker; do not bypass protections or fabricate evidence.
- Reuse applicable exact-source CI; repeat only after source changes, failures or
  new evidence. For failure triage, inspect the complete failure inventory first.
- When publication is requested, follow hosting identity, draft PR/MR and remote
  readiness rules. Verify current head/checks/threads at that stage, not on every
  local action. Distinguish implementation, publication, CI and merge/deploy.
- Preserve domain history, secrets, access controls, WIP and stand data. Production
  writes/deploy still require authorization and applicable backup/restore safety.
- Final report: delivered result, checks, remaining risks. Token/cost savings may
  be reported only from measurements; reduced text size is not measured billing.

## Historical reference

The [previous process](development-process-before-lean-loop.md) is retained for
historical investigations only. It does not impose gates on current work.
Optional legacy delivery tools: [delivery harness](delivery-harness.md).
