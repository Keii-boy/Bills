# Bills development workflow

Claude Code is the primary developer. Codex plans the work, coordinates independent code and security reviews, and performs final verification. The human owner approves scope and publication and makes the merge decision. Use the Git-ignored `docs/ai-handoff.local.md` record across sessions. Claude Code or the human updates it and Codex returns its findings in the review session. [Codex instructions](../AGENTS.md) · [Claude Code instructions](../CLAUDE.md) · [Handoff template](ai-handoff.md)

## Development and review

1. **Codex plans.** Record Git status and the full baseline commit SHA. Use the relevant design docs to define scope, data flow, ownership, failure handling, and acceptance checks.
2. **Claude Code implements and tests.** Work within the approved scope and preserve unrelated changes. Record the actual test commands and results, then hand off the exact candidate. Prefer a commit SHA when the human has authorized a commit. For local work, record HEAD and identify a fixed copy or content fingerprint covering staged, unstaged, and untracked files in scope. Pause edits while that snapshot is under review.
3. **Codex reviews.** Invoke `code_reviewer` and `security_reviewer` independently for a nontrivial implementation candidate from Claude Code. Give both the same base, candidate, and acceptance criteria. Ask each to inspect the diff, relevant new files, and related code and tests. Collect both reports with file/line evidence and confirm actionable findings against the actual candidate.
4. **Claude Code remediates.** Codex sends confirmed Critical, High, and Medium findings and failing checks back to Claude Code. Claude Code applies fixes, adds focused regression tests, and reruns affected checks. Codex provides review evidence and proposed corrections without applying them. Send the revised snapshot back to both reviewers. Allow at most **two remediation rounds per task** after the initial review. If blockers remain after round two, preserve the work and report the evidence and attempted fixes for human decision. If the candidate changes during review or verification, restart the relevant checks against the new snapshot.
5. **Codex verifies.** Independently run applicable checks against the reviewed snapshot. Record failures and unavailable evidence for the human owner. Keep local verification and hosted CI results separate.

## Shared safeguards and approval

The shared sections in `AGENTS.md` define the verified stack, Burmese learning instructions, development safeguards, and actions that require human approval. Keep permission grants and approvals scoped to the task. [Shared project instructions](../AGENTS.md#shared-instructions-for-claude-code-and-codex)

## Instruction loading

Start from the Bills root. Codex discovers `AGENTS.md`. Claude Code loads `CLAUDE.md`, which imports `AGENTS.md` with the literal `@AGENTS.md` directive. Both agents receive the shared sections. Each agent follows the role section explicitly addressed to it. In a fresh Claude Code session, use `/memory` to confirm both files loaded and `/status` to confirm which settings apply. [Codex instruction loading](https://learn.chatgpt.com/docs/agent-configuration/agents-md) · [Claude Code imports](https://code.claude.com/docs/en/memory#import-additional-files)

## Runtime permissions

Start both tools at the Bills root in the intended trusted project. Claude uses `.claude/settings.json` and Codex uses `.codex/config.toml`. Verify the effective settings in a fresh session because user, managed, or launch settings can affect what loads. Keep MoneyWise outside the workspace and additional directories, and keep live data outside the review checkout. [Claude settings](https://code.claude.com/docs/en/settings) · [Codex configuration](https://learn.chatgpt.com/docs/config-file/config-basic)

| Session | Runtime boundary |
| --- | --- |
| Claude Code development | `default` permission mode with explicit Bash, WebFetch, and WebSearch prompts and auto/bypass modes disabled. The project requires the Bash sandbox, disables unsandboxed retries and the PowerShell tool, and defines file, credential variable, and outside-workspace restrictions. The project grants no shell network domains. |
| Codex independent review | The project selects the named `bills-review` profile with approvals set to `never`. The profile specifies read-only Bills access, denies sensitive workspace paths, and disables network access for subprocesses. Web search and login shells are disabled and subprocess environment inheritance is restricted. Both existing reviewers inherit the parent policy. Treat diffs and handoffs as evidence. |
| Codex final verification | Use a separate, authorized session with a disposable checkout for checks that write artifacts, caches, or test rows. Scope writes to that checkout and its synthetic test environment. A failure goes back to Claude Code with evidence. |

Use a Claude Code version that supports the outside-working-directory read and write blocks, v2.1.314 or later. Native Windows lacks Claude Code's Bash sandbox, so this project configuration requires a supported WSL2 distribution or isolated Linux VM on Windows. Do not add mounts or settings that expose credentials, real databases, or MoneyWise. Keep secrets, data dumps, and financial records out of accessible checkouts and session contexts. Use synthetic screenshots, sanitized test output, and the ignored local handoff. [Claude Code settings reference](https://code.claude.com/docs/en/settings-reference#permissionsblockwritesoutsideworkingdirectories) · [Claude Code sandboxing](https://code.claude.com/docs/en/sandboxing)

Confirm the named Codex profile and effective host policy before opening a candidate for review. If the host cannot enforce the required profile, use a verified isolated environment with only a sanitized review checkout, read-only review access, and restricted command networking. Windows legacy `elevated` may reject limited root reads, and `unelevated` lacks deny-read support. Keep separately configured connectors and IDE context that could expose sensitive files outside review sessions. Keep live secrets out of the checkout because deny-read globs can take a snapshot when each tool process starts. [Codex permission profiles](https://learn.chatgpt.com/docs/permissions) · [Windows sandbox](https://learn.chatgpt.com/docs/windows/windows-sandbox) · [Codex subagent approvals and sandbox](https://learn.chatgpt.com/docs/agent-configuration/subagents#approvals-and-sandbox-controls)

Use in-memory SQLite or a dedicated synthetic PostgreSQL target. Before running tests that can reset tables, verify the effective driver, host, and database name as applicable, including any `DB_URL` or cached configuration override. Give test credentials access only to the disposable database. [Safe Laravel test configuration](#safe-laravel-test-configuration)

To test permissions, use a separate synthetic checkout and harmless fixtures. Check that normal source reads succeed and that protected reads and review writes fail. Verify Claude's configuration and confirmation behavior in a supported runtime. An independent reviewer smoke test and a feature handoff pilot are separate activities.

### Portable Codex configuration

The shared `.codex/config.toml` must work on any host. It defines the policy and the `bills-review` profile using only built-in tokens such as `:root`, `:minimal`, and `:workspace_roots`, plus workspace-relative paths. Host-specific reads belong in a human-managed local configuration outside the repository. These include a Codex install path or IDE extension binary path that contains a user name or version number.

- Codex documents layer precedence but not how same-named permission tables merge across layers. The local configuration therefore defines a complete, separately named profile rather than additions to `bills-review`, and it restates every shared security setting. It is selected explicitly at launch with a command-line override, because project configuration outranks user and profile files.
- Codex loads the project `.codex/config.toml` only when it treats the project as trusted. In a trusted project, a launch without overrides is intended to select `bills-review` through `default_permissions`. In an untrusted project, or one Codex does not recognize as trusted, the shared profile and every shared policy key are absent. That launch uses user, profile-file, system, or built-in defaults instead. A launch without overrides is therefore not guaranteed to select `bills-review`.
- Treat fail-closed behavior as a verification requirement, not an established property. After removing the host-specific reads, a default launch might fail to start commands, or it might run under a different policy. Only runtime evidence shows which.
- Verify the effective policy behaviorally in a fresh session after any change to either file. Collect separate evidence for each of these launch paths:
  - the CLI with the local profile
  - the VS Code extension
  - a launch without overrides, in both a trusted and an untrusted project
  - reviewer child sessions

  Codex documents no command that prints the merged policy.
- Keep the host-specific reads in the shared profile until the replacement configuration has passed the required CLI and IDE verification matrix. Re-sync the local profile whenever the shared configuration changes, and compare every security-relevant parsed setting, not only the permissions table.
- While the working review profile is uncommitted, roll back from a saved copy of `.codex/config.toml`. `git restore` would return the `HEAD` version, which has no review profile.

**Current state.** The uncommitted shared profile still contains two host-specific read entries and remains the tested policy. Moving those entries into a local profile needs human approval and runtime evidence, and is deferred to WF-002. The current proposal, migration steps, rollback, and verification matrix are in the Git-ignored local handoff. Update this section once the migration is approved and verified.

## Workspace isolation

Keep three environments separate. Agent deny rules are defense in depth. The primary control is that sensitive files never exist in an agent-accessible checkout.

| Environment | Contents | Rules |
| --- | --- | --- |
| Human development checkout | Day-to-day human development with a local `.env`, local development credentials, and a local development database. | Human use only. No agent session, additional-directory grant, mount, connector, or IDE AI context points at it. Never copy it into another checkout. |
| AI implementation and review checkout | A separate clone used by Claude Code for implementation and Codex for read-only review. Tracked source, synthetic fixtures, and the ignored local handoff only. | Create it with a fresh `git clone` from the remote, not a directory copy, so ignored files such as `.env`, logs, sessions, keys, and SQLite files never carry over. Before each session, check that `git status --short --ignored` lists no env, key, log, dump, or database files. Move work between checkouts only through Git commits, branches, or reviewed patches. |
| Disposable verification environment | A fresh clone or worktree at the exact reviewed snapshot, for checks that install dependencies, build assets, or write database rows. | Synthetic data, a generated `APP_KEY`, and a human-approved, least-privilege test database that holds no real data. No live credentials, real financial data, MoneyWise, or production services. |

### Safe Laravel test configuration

Laravel tests can reach the wrong database or a real service in several ways:

- Real environment variables override `.env` files and the unforced `phpunit.xml` defaults.
- A cached configuration file, including one moved by `APP_CONFIG_CACHE`, overrides all of them.
- `DB_URL` overrides the individual `DB_*` values.
- Unset variables are read from `.env` or `.env.testing`.

Tests that use `RefreshDatabase` drop and recreate every table. Before running Laravel tests outside CI, require all of the following:

- **Human-approved, least-privilege database access.** Use in-memory SQLite, or a PostgreSQL test database and role that the human owner has approved for the run. The role must not be a superuser. It must not be able to create databases or roles, and it must not be able to reach development data or real financial data. Never use the development database or its credentials.
- **Verified target.** Before any test that can reset tables, confirm Laravel's resolved driver, host, port, and database name, and the database and role it actually connects to. Rule out `DB_URL`, `DATABASE_URL`, and cached configuration overrides.
- **Isolated test settings.** Use a synthetic, ephemeral `APP_KEY` that is never printed or stored. Keep `.env` and `.env.testing` out of the checkout. Set the cache, session, mail, queue, filesystem, and log settings explicitly to test-only values, so that no ambient variable can redirect tests to a real service.
- **Refusal on uncertainty.** If a target, privilege, or setting cannot be confirmed, do not run the tests. Record the check as NOT EXECUTED with the reason.

Automated database provisioning, target-verification scripts, and access-scope verification are deferred to WF-002. They are not verified. CI uses its own isolated PostgreSQL 18 service and is unchanged.

## Quality gates

| Area | Checks when applicable |
| --- | --- |
| Frontend | TypeScript, ESLint, Prettier, Vite production build, mandatory frontend tests with `npm test`, and browser checks for changed user flows or responsive behavior. |
| Backend | PHP syntax and Laravel tests, including auth, ownership, money boundaries, and relevant PostgreSQL constraints or transactions. Use a dedicated test database. Confirm the target before running any test that can reset tables. |
| Security | Composer and npm advisory checks, secret scanning, compatible static analysis, and authorization regressions. Record any tool or check that could not run. |

Plan the checks before implementation. Claude Code reruns related checks after fixing an issue. Codex uses check-only commands in final verification, including `npm exec --no -- eslint .` and `npm run format:check`. The current `npm run lint` script applies fixes. Keep test assertions intact.

`npm test` runs [the frontend test check](../scripts/check-frontend-tests.mjs). It finds every `*.test.js`, `.mjs`, `.cjs`, `.ts`, `.mts`, or `.cts` file under `tests/Frontend` and runs them through the Node.js 24 `node:test` `run()` API, with process isolation and a 10-second per-test timeout. It consumes the runner's event stream once, directly, and decides the result from those structured events, not from reporter text.

- A file-level entry or a `describe` suite never counts as a test case.
- A passing case is attributed to the runner-reported `entryFile` when present, which covers tests registered by helper modules. It falls back to the case's own file only when no entry file is reported.

The check fails closed in any of these cases:

- One of the three baseline test files is missing.
- Any test file, baseline or new, executes no passing test case.
- Fewer than seven test cases execute in total.
- A test fails, is skipped, is cancelled, times out, or is marked todo, including a failing todo.
- A test file fails to load, or its worker exits or is killed before it reports its own summary.
- A passing result cannot be attributed to a known test file.
- A test file does not have exactly one clean summary that matches its observed cases.
- The run does not have exactly one clean overall summary that matches the total.
- A summary is malformed, reports an unsafe integer count, or reports anything other than success.
- Any result event arrives after the overall summary.
- The runner stops with an error.

Seven is a minimum, not an exact count. Adding test files or cases never requires changing it, and new files in that directory run without configuration changes. Never lower the minimum or delete a test to get a passing result. Maintain an ADR when significant design decisions need a record, and keep documentation aligned with implemented behavior.

## GitHub Actions

[Bills CI](../.github/workflows/ci.yml) runs on pull requests targeting `main` and pushes to `main`. It uses a read-only repository token, full commit SHAs for actions, and checkouts that remove credentials before project commands run. The workflow has no deployment step or production credentials.

- **Frontend quality** uses Node.js 24 and `npm ci`, then runs TypeScript, ESLint without fixes, Prettier, the mandatory `npm test` step, and the Vite build. The test step has no skip path. The job fails on a missing script, a missing or empty test file, fewer than seven test cases, untrustworthy runner evidence, or any failing, skipped, cancelled, or todo test. The test totals are written to the job summary.
- **Backend quality** uses PHP 8.5 and installs from `composer.lock`. It builds the Vite manifest required by Inertia feature tests and runs the Laravel suite first on in-memory SQLite, then against a PostgreSQL 18 service created for the job. The suite covers authentication, account ownership and balance validation. PostgreSQL also runs the numeric constraint cases that SQLite skips. Laravel tests use synthetic records, a generated app key, and test database credentials.
- **Security checks** audits both lockfiles without running dependency install scripts in that job. Composer advisories and other audit errors fail the gate. For npm, moderate, high, and critical advisories fail the gate, with low findings still reported. Gitleaks scans the checked-out Git history with redacted output. Semgrep uses the public OWASP ruleset on application and frontend source with metrics off. Findings and scanner errors fail their steps. Review findings upstream and document an approved, narrow exception before changing a gate.

After an authorized first PR run, use the repository's branch protection rule or ruleset for `main` to require a pull request and the **Frontend quality**, **Backend quality**, and **Security checks** status checks. Require the branch to be up to date before merging and keep merge approval with a human. Verify that the checks appear in GitHub after a real run. A local workflow check establishes configuration validity. Hosted execution and branch protection are confirmed in GitHub.

### Clean checkouts

`npm ci` supplies Ziggy's TypeScript declarations through the `ziggy-js` dev dependency. Keep its version aligned with `tightenco/ziggy` in `composer.lock`. The Blade `@routes` directive supplies the runtime `route()` helper before the frontend bundle loads.

The `.gitignore` placeholders in `bootstrap/cache` and `storage/framework/views` keep those directories in a fresh checkout. Composer's package discovery writes to `bootstrap/cache`, and Laravel compiles Blade templates into `storage/framework/views`. Generated files in both directories are ignored.

## Setup verification on 2026-11-23

- The installed Codex runtime (`0.171.0-alpha.13`) loaded both project roles in a fresh read-only CLI session. Both independently reviewed the Accounts diff in `99bf0a7` and reported their findings to the parent. The source and two-user tests establish owner-scoped reads and writes for the current routes. The security reviewer also flagged that previously viewed balance data may persist in browser history after logout. That browser behavior needs a separate verification task.
- TypeScript, ESLint, Prettier, the Vite production build, and actionlint passed locally. Laravel passed 52 tests on in-memory SQLite with three PostgreSQL-only cases skipped, and passed all 55 tests against a disposable PostgreSQL 18 cluster.
- Both reviewers inspected the setup and verified that the final status requires positive check evidence and the Semgrep gate fails on findings and parsing errors.
- Composer reported no advisories. Gitleaks found no leaks in Git history or the setup files. The npm gate found two critical, 13 high, and six moderate findings in the existing lockfile. Those dependencies need a separate scoped update before a green CI run can be expected. No frontend test script is configured. Hosted CI and the end-to-end feature remediation loop have yet to run.
- Semgrep 1.186.0 scanned 100 tracked source files with zero findings. On Windows the direct registry fetch failed, so the local check fetched the same public OWASP rules separately and scanned using that file. GitHub CI uses the registry directly.

## npm dependency remediation on 2026-11-23

- The npm audit started with 24 affected package entries (2 critical, 13 high, 6 moderate, 3 low). The updated lockfile reports zero across all severities with and without dev dependencies.
- Inertia's Axios path now resolves `axios@1.20.0`, `form-data@4.0.6`, and `follow-redirects@1.16.2`. Concurrently resolves `shell-quote@1.11.0` and `lodash@4.18.1`. [form-data advisory](https://github.com/advisories/GHSA-fjxv-7rqg-78g4) · [shell-quote advisory](https://github.com/advisories/GHSA-pqg4-j6r4-53mv) · [Lodash release notes](https://github.com/lodash/lodash/releases/tag/4.18.1)
- Vite stays on major 6 at `6.4.5`. Its updated Rollup dependency supplies the matching Linux native package, so the separate `4.9.5` pin was removed. ESLint stays on major 9 to satisfy the installed React lint plugins' peer ranges. That release line has reached end of life. `typescript-eslint@8.73.0` brings in patched Minimatch through its own dependency range. [Vite advisory](https://github.com/advisories/GHSA-8g5g-mxqh-grgj) · [ESLint version support](https://eslint.org/version-support/) · [Minimatch advisory](https://github.com/advisories/GHSA-g3hv-75wg-m249)
- A clean Windows install, the Vite client and SSR builds, TypeScript, ESLint, Prettier, and all seven Node frontend tests passed locally. Linux x64 glibc package resolution was checked from Windows. The Laravel suite passed 52 tests on SQLite in memory, with three PostgreSQL-only cases skipped. Hosted CI has yet to run for these changes.

## Workflow finalization on 2026-11-30 (WF-001)

- The candidate is uncommitted work on `chore/dual-ai-workflow` at baseline `bef39a4`, review round 0. `npm test` now runs the frontend test check, and CI runs it with no skip path. The Codex portable profile migration is proposed and has not been applied.
- These checks ran in the Claude Code sandbox and passed:
  - `package.json` parsed as JSON, and `scripts.test` resolves to the check script.
  - The workflow parsed as YAML with PyYAML. The Frontend tests step runs `npm test` with no condition and no `continue-on-error`.
  - The disposable negative-fixture harness passed `bash -n`.
- These checks were NOT EXECUTED:
  - `npm test`, the negative fixtures, TypeScript, ESLint, Prettier, and the Vite build. Node.js is not on the sandbox `PATH`, and the host's Node.js installation is in the home directory, which the sandbox denies.
  - actionlint, which is not installed.
  - The Laravel suites. `vendor/` is absent, and backend code is unchanged.
- Codex independent review, Codex final verification, and hosted CI have yet to run.

### Remediation round 1

The round 0 independent review was BLOCKED with three Medium and two Low findings.

- **Changes**
  - The frontend check now uses structured `node:test` events with per-file attribution and summary validation, replacing TAP text parsing.
  - The Laravel preflight is now a single fail-closed script with a resolved-configuration and live-connection probe.
  - The Codex portability guidance no longer claims fail-closed behavior without evidence.
  - The proposal compares all parsed security settings and adds presence-only credential canaries.
- **Checks in the Claude Code sandbox that passed**
  - `bash -n` on the fixture harness and the preflight script, and `php -l` on the extracted probe.
  - The preflight refused each of these, before any test ran and without leaving temporary files:
    - missing, wrong, or extra arguments
    - an unprepared checkout or a cached configuration file
    - a probe failure
    - a non-numeric, out-of-range, over-long, or default `5432` port
    - missing PostgreSQL binaries
    - a PostgreSQL server that could not start
  - The parsed-TOML drift comparer matched the shared configuration and the proposed local file, before and after migration. It detected ten drifted variants, a malformed file, and a missing host entry.
- **Checks that were NOT EXECUTED**
  - `npm test`, both fixture groups, TypeScript, ESLint, Prettier, the build, and actionlint, for the same reasons as round 0.
  - The full PostgreSQL preflight. The sandbox forbids creating the cluster's Unix socket, and `vendor/` is absent, so no Laravel probe or test reached a database.

### Remediation round 2

The round 1 independent review was BLOCKED. The human owner then ran checks in a human-controlled Node.js v24.22.3 environment and reported these results:

- The original frontend suite ran 7 passed, 0 failed, 0 skipped, 0 cancelled, and 0 todo.
- The round 1 `npm test` validator exited with code 13, an unsettled top-level await.
- A direct `for await` over the `run()` stream completed with exit code 0. It produced seven `test:pass` events, three per-file summaries, and one overall summary.

These are the human's results. They were not reproduced in the agent sandbox.

- **Changes**
  - The validator now consumes the `run()` stream once, directly, without the spec reporter, a pipeline, or event listeners.
  - It attributes cases by `entryFile`, requires exactly one clean and consistent summary per file and overall, and rejects evidence that arrives after the overall summary.
  - The Laravel preflight runs its probe and the suite in one allowlisted `env -i` environment with test-only services. It uses `pg_virtualenv` for the temporary PostgreSQL cluster.
  - The Codex drift comparer now allows only the exact approved host read paths and the exact baseline filesystem policy, including `glob_scan_max_depth = 4`.
- **Checks in the Claude Code sandbox that passed**
  - `bash -n` on the fixture harness and the preflight, and `php -l` on the extracted probe.
  - The preflight refused each of these before any test ran, and in every case left no scratch directory or server process:
    - bad arguments
    - an unprepared checkout or cached configuration
    - a relative `TMPDIR`
    - a probe failure while ambient `DB_URL`, `APP_CONFIG_CACHE`, and an AWS secret variable were set
    - an unsafe or over-long socket path
    - a direct call to the inner step with hostile `PG*` variables or a fake cluster root
    - a temporary cluster that `pg_virtualenv` could not start
  - The drift comparer matched the baseline before and after migration and rejected 20 drifted, unapproved, or malformed variants.
- **Checks that were NOT EXECUTED in the sandbox**
  - The round 2 `npm test`, the fixture harness, TypeScript, ESLint, Prettier, the build, and actionlint. Node.js is still unavailable.
  - A full Laravel run through the preflight. `vendor/` is absent and Unix sockets are blocked.

### Scope reduction after round 2

The human owner approved a documentation-only scope reduction. It is not a third remediation round.

- **Removed.** The `pg_virtualenv` recipe, which ran tests as a superuser of a temporary cluster, and its cluster lifecycle steps.
- **Replaced with.** A human-prepared, least-privilege `bills_test` role and database on a PostgreSQL 18 server at `127.0.0.1`, created for the run and dropped afterwards. The preflight verifies the role's privileges before any test runs.
- **Kept.** The allowlisted synthetic environment, the test-only service settings, the configuration-cache and environment-file refusals, the resolved-target checks, and the live connection check.
- **Deferred to WF-002.** Automated database lifecycle management and the portable Codex profile migration.
- **Unchanged.** The validator, CI, application code, dependencies, and sandbox configuration.
- **Checks in the Claude Code sandbox that passed**
  - `bash -n` on the revised preflight and `php -l` on its probe.
  - The preflight refused each of these before any test ran, without printing the synthetic password and without leaving a scratch directory:
    - an invalid argument
    - a non-numeric or out-of-range port
    - a missing, absent, or symlinked password file
    - a password file with mode `644`, or an empty one
    - probe failures in both modes while ambient `DB_URL`, `APP_CONFIG_CACHE`, and an AWS secret variable were set
- **Not executed in the sandbox.** A real least-privilege PostgreSQL run. That is part of the human verification procedure in the local handoff.

### Final scope reduction

The human owner then reduced the scope further.

- **Removed from the workflow.** The Laravel preflight script, its PHP probe, the PostgreSQL provisioning commands, the `sudo` commands, the database create and drop commands, the cleanup traps, and the consolidated verification wrapper. They were not replaced with another script.
- **Historical records.** The round 1, round 2, and scope-reduction records above are historical evidence, not instructions. The scripts they describe are no longer part of this workflow.
- **What remains.** "Safe Laravel test configuration" now states requirements only: human-approved least-privilege database access, verified targets, isolated test settings, and refusal on uncertainty.
- **Deferred to WF-002.** Database automation and verification of the access scope. Neither is verified.
- **Unchanged.** The frontend validator, the CI gate, the sandbox configurations, and the application.

## Security review checklist

Use [OWASP ASVS 5.0 Level 2](https://owasp.org/projects/asvs/) as a verification target. Include affected controls and what the available evidence verifies. Deployment controls require evidence from the deployed environment.

- **Authentication and sessions** — Check password hashing and policy, login and reset rate limits, reset tokens, session rotation, expiration and invalidation, secure cookie settings, and MFA readiness.
- **Authorization and ownership** — Trace checks through routes, middleware, model binding, policies, and data access. Scope lists, reads, writes, deletes, exports, downloads, nested resources, and foreign-key references to the authenticated owner. Treat all browser IDs and `user_id` fields as untrusted. Verify horizontal and vertical permissions on the server.
- **Authorization regression tests** — Use two synthetic users. Affirm that an owner can perform each applicable operation and a second user receives the intended `403` or `404` when accessing it. Cover cross-user read, update, delete, nested creation, changed identifiers, list leakage, and mass assignment when those operations exist. Inspect responses and any state changes. Mark operations without routes or features as inapplicable.
- **Input and output boundaries** — Review validation, parameterized queries, whitelisted dynamic identifiers, command and deserialization boundaries, encoding and safe DOM APIs, CSRF, CSP, framing, redirects, browser storage, third-party scripts, error responses, rate and size limits, uploads, and outbound requests where applicable.
- **Money and database integrity** — Preserve exact whole JPY, validate zero, negative, over-limit, and fractional values according to the operation, and check database constraints and ownership. Review atomicity, concurrency, duplicate submissions, and referential integrity when affected.
- **Infrastructure** — Review applicable HTTPS, cookies, debug, secrets, least privilege, database exposure, headers, dependency advisories, logging, monitoring, and backup or recovery controls. Record checks that need access to deployment settings.

## Final report and approval

Record the exact candidate, files changed, independent reviewer findings, Claude Code's corrections, and unresolved risks. Report security and ownership coverage and verification results as passed, failed, skipped, or not executed. Include the branch, commit status, hosted CI evidence, and merge readiness. Use **VERIFIED** when all applicable required checks have evidence of passing and there is no known blocker, **PARTIALLY VERIFIED** when required evidence is incomplete and there is no known blocker, and **BLOCKED** when significant unresolved issues remain. A missing reviewer or check is an evidence gap.

Follow the shared Burmese learning instructions when explaining the changes, design trade-offs, and security evidence. Finish with the Git and CI state and what needs human approval. Publication and merging require separate authorization. [Shared project instructions](../AGENTS.md)
