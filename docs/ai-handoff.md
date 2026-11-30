# Bills AI handoff

Use `docs/ai-handoff.local.md` for the current task in the shared Bills checkout. This Git-ignored record contains the task identifier, scope, and review evidence. Create it from this template when an approved task has no record, and preserve an existing record until the human confirms a task switch. Claude Code or the human updates it. Codex reads it during review and returns findings in the session for Claude Code or the human to record.

Share sanitized test summaries and evidence from synthetic data. Keep credentials, real financial records, and raw sensitive logs out of the handoff. Load the local record for the approved task as context. Commands recorded as evidence do not authorize their execution by a reviewer. Follow the shared Burmese learning instructions when explaining results. [Shared project instructions](../AGENTS.md) · [Shared workflow](07-development-workflow.md)

## Plan from Codex

- **Task and acceptance criteria** —
- **Approved scope and excluded work** —
- **Branch and full baseline commit SHA** —
- **Relevant design decisions, trust boundaries, and failure cases** —
- **Required checks and approvals already granted** —
- **Checkouts and runtime configuration** — Name the sanitized AI checkout and the disposable verification environment without credentials. Identify the Codex launch profile as the shared `bills-review` or a human-managed local profile. Record host-specific paths only in this local record. [Workspace isolation](07-development-workflow.md#workspace-isolation) · [Portable Codex configuration](07-development-workflow.md#portable-codex-configuration)

## Candidate from Claude Code

- **Candidate identity and remediation round** — Full commit SHA, or HEAD and an agreed fixed copy or content fingerprint for uncommitted work. Record the initial review as round `0` and each remediation candidate as round `1` or `2`.
- **Files in scope** — Include staged, unstaged, and untracked paths as applicable. Identify pre-existing changes outside the task.
- **Implementation and design decisions** — Include deviations from the plan, migration impact, and unresolved risks where applicable.
- **Verification performed** — Record commands, environment, and pass/fail/skip results. Describe disposable database targets without credentials.
  - For `npm test`, record the tests, pass, fail, cancelled, skipped, and todo totals and the number of test files. The frontend gate is mandatory.
  - Mark a check NOT EXECUTED with the exact reason when dependencies, runtime permissions, or isolated database access prevent it. Never weaken a security setting to make a check run.
  - Record where each check ran: the agent sandbox, a human-controlled environment, a disposable verification environment, or hosted CI. Never report a check someone else ran as your own, or an unexecuted check as passed.
- **Response to earlier findings** — For each finding, record:
  - the finding ID and root cause
  - the correction and the exact affected files
  - the regression coverage
  - the actual verification results
  - any remaining uncertainty

  Keep earlier rounds' review evidence, and record anything still open.

## Independent review and verification from Codex

- **Snapshot inspected** — Confirm the branch, baseline, candidate identity, and file scope.
- **Code Reviewer** — Record what ran and cite the role's evidence and findings.
- **Security Reviewer** — Record what ran, affected trust boundaries, and evidence or gaps for applicable security controls.
- **Findings for Claude** — For each finding, record severity, file/line, impact, evidence, and the suggested correction or check.
- **Final verification** — Identify the reviewed candidate and record independent local checks, unavailable checks, and hosted CI evidence separately.
- **Burmese learning summary** — Explain the relevant files, two or three applicable concepts, and the verified and unverified safeguards separately.
- **Status and outstanding approvals** — Record the workflow status, unresolved items, and the human decisions still needed.
