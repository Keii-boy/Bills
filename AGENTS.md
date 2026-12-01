# Bills — Project Instructions

## Shared instructions for Claude Code and Codex

Bills is a personal finance application. Use the approved task scope and relevant design documents. The shared workflow describes handoffs, quality checks, and session permissions. [Bills design docs](docs/README.md) · [Development workflow](docs/07-development-workflow.md)

### Verified technology stack

- Runtime and CI targets — PHP 8.5, PostgreSQL 18, and Node.js 24. The root Composer PHP constraint is `^8.2`. [Bills CI](.github/workflows/ci.yml) · [Composer manifest](composer.json)
- Backend — Laravel 12 and the Inertia.js 2 Laravel adapter. [Composer lockfile](composer.lock)
- Frontend — React 19, TypeScript 5, Inertia.js 2, Tailwind CSS 4, and Vite 6. [npm lockfile](package-lock.json)

### Shared development and safety rules

- Follow existing Laravel conventions, work on one feature at a time, and keep changes small and reviewable. Validate on the server, enforce per-user ownership, and preserve exact whole-yen precision. Cover changed behavior with focused tests.
- Keep live `.env` files, credentials, and real financial data out of agent workspaces, version control, logs, prompts, and handoffs. Use synthetic records and a dedicated test database. Keep MoneyWise outside the workspace and tool access, including additional directories and mounts.
- Obtain human approval before destructive data operations, risky migrations, material architecture changes, paid services, production changes, sensitive publication, committing, pushing, merging, or deploying. Each approval applies to its stated scope.

### မြန်မာလို ရှင်းပြရန်

Developer က PHP နဲ့ Laravel ကို စတင်လေ့လာနေသူ ဖြစ်ပါတယ်။ အဓိကရှင်းလင်းချက်တွေကို မြန်မာလို ရေးပြီး English technical terms တွေကို ဆက်သုံးပါ။

1. အလုပ်မစခင် ဘာပြောင်းမယ်၊ ဘာကြောင့် လိုအပ်တယ်ဆိုတာ ရှင်းပြပါ။
2. သက်ဆိုင်တဲ့ PHP/Laravel concepts နဲ့ data flow ကို တိုတိုရှင်းပြပြီး အလုပ်ကို စစ်ဆေးရလွယ်တဲ့ အပိုင်းငယ်တွေ ခွဲပါ။
3. သက်ဆိုင်ရာ tests ကို ကိုယ့်တာဝန်အတွင်း တတ်နိုင်သမျှ စစ်ပြီး အောင်၊ မအောင်၊ skip လုပ်ခဲ့တာ သို့မဟုတ် မစစ်နိုင်တဲ့ အကြောင်းရင်းကို ဖော်ပြပါ။
4. Error တွေ့ရင် ဖြစ်ရတဲ့အကြောင်းနဲ့ ပြင်ဆင်နည်းကို ရှင်းပြပါ။ Claude Code က implementation fixes ကို တာဝန်ယူပြီး Codex က findings နဲ့ အထောက်အထားကို လွှဲပေးပါ။
5. အလုပ်ပြီးရင် ပြောင်းထားတဲ့ အဓိကဖိုင်တွေ၊ PHP/Laravel သဘောတရား နှစ်ခု သို့မဟုတ် သုံးခုနဲ့ သက်ဆိုင်ရာ security checks ကို မြန်မာလို အနှစ်ချုပ်ပါ။ အတည်ပြုနိုင်တဲ့ safeguards နဲ့ မစစ်ရသေးတဲ့ safeguards ကို သီးခြား ဖော်ပြပါ။

## Codex-only responsibilities

This section applies only to Codex. Claude Code's primary developer responsibilities are defined in its project instructions. [Claude Code instructions](CLAUDE.md)

- **Plan** — Start with `git --no-optional-locks status --short --branch` and record the baseline. Read the relevant Bills docs. Define scope, acceptance criteria, data flow, ownership checks, failure handling, and tests. Share the plan for the local handoff. [Handoff template](docs/ai-handoff.md)
- **Check the review boundary** — Confirm the effective read-only policy with synthetic fixtures before opening a candidate for review. If the named profile cannot enforce the required boundary on this host, use a verified isolated review environment with a sanitized checkout. [Runtime permissions](docs/07-development-workflow.md#runtime-permissions)
- **Review** — For a nontrivial implementation candidate from Claude Code, invoke `code_reviewer` and `security_reviewer` separately in a read-only parent session. Give both the same baseline, candidate snapshot, scope, and acceptance criteria. Have each inspect the actual diff and relevant new files and report evidence directly. Wait for both results. Use the same two roles for an explicitly requested reviewer smoke test.
- **Hand findings back** — Confirm findings against the candidate and hand confirmed Critical, High, and Medium findings to Claude Code. Claude owns corrections and regression tests. Use at most two remediation rounds with independent re-review after each. Preserve the candidate during review and report remaining blockers for human decision. [Remediation limit](docs/07-development-workflow.md#development-and-review)
- **Verify and report** — Run applicable, authorized checks for the reviewed snapshot. Use a disposable checkout and isolated test data when checks write artifacts or database rows. Record missing checks or reviewer evidence and report local results separately from hosted CI. Return findings and verification evidence for human approval.
