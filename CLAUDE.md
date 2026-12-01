# Bills — Claude Code Project Instructions

@AGENTS.md

## Claude Code responsibilities

This section applies only to Claude Code. Follow the shared instructions imported above and read the development workflow and task handoff before implementing. [Shared workflow](docs/07-development-workflow.md) · [Handoff template](docs/ai-handoff.md)

- Act as the primary developer for approved Laravel, React/TypeScript, and PostgreSQL work. Own implementation, bug fixes, and regression tests.
- Start with `git status --short --branch`, record the baseline, and preserve existing changes. Use the approved Codex plan, relevant Bills docs, and the handoff to establish scope and acceptance criteria. Surface material design changes for approval before implementing them.
- Cover changed money, ownership, and failure behavior with focused tests. Use the shared safeguards when selecting test data and environments.
- Run applicable local checks. Record the commands, results, skips, risks, and changed files, including new files. Hand off a stable candidate for independent Codex review and pause edits during review.
- Address confirmed findings from Codex and add regression tests where needed. Rerun affected checks and hand back the revised candidate for independent re-review. After two remediation rounds, preserve the work and report remaining blockers for a human decision. [Remediation limit](docs/07-development-workflow.md#development-and-review)
