# Planned PostgreSQL database ERD

**Status: `accounts` (Accounts MVP), `transactions` (Phase 5.2), `transaction_submissions` (Phase 5.3), and `categories` (Phase 6.1) are implemented as migrations, and since Phase 6.2 a transaction may have one category. Budgets and bills remain proposals; their fields and constraints may still change.**

An entity is a kind of record, such as an account. A table stores those records. A primary key (`PK`) identifies one row, and a foreign key (`FK`) points to a related row. A unique key (`UK`) prevents duplicate values.

```mermaid
erDiagram
    USERS ||--o{ ACCOUNTS : owns
    USERS ||--o{ CATEGORIES : owns
    USERS ||--o{ TRANSACTIONS : owns
    USERS ||--o{ BUDGETS : owns
    USERS ||--o{ BILLS : owns
    ACCOUNTS ||--o{ TRANSACTIONS : records
    CATEGORIES o|--o{ TRANSACTIONS : classifies
    CATEGORIES ||--o{ BUDGETS : limits
    ACCOUNTS ||--o{ BILLS : planned_payment_account
    CATEGORIES ||--o{ BILLS : planned_expense_category
    TRANSACTIONS o|--o| BILLS : settles
    USERS ||--o{ TRANSACTION_SUBMISSIONS : submits
    TRANSACTIONS |o--o| TRANSACTION_SUBMISSIONS : created_by

    USERS {
        bigint id PK
        varchar name
        varchar email UK
        varchar password
        timestamptz created_at
        timestamptz updated_at
    }
    ACCOUNTS {
        bigint id PK
        bigint user_id FK
        varchar name "max 100"
        numeric opening_balance "numeric(12,0), -999999999999..999999999999"
        boolean is_archived "planned; not yet a column"
        timestamp created_at
        timestamp updated_at
    }
    CATEGORIES {
        bigint id PK
        bigint user_id FK
        varchar name "max 50; unique per user and type, ignoring case"
        varchar type "income or expense; never changes"
        timestamp archived_at "nullable; set when archived"
        timestamp created_at
        timestamp updated_at
    }
    TRANSACTIONS {
        bigint id PK
        bigint user_id FK
        bigint account_id FK
        bigint category_id FK "nullable; same owner and type (Phase 6.2)"
        varchar type "income or expense"
        numeric amount "numeric(12,0), 1..999999999999"
        date transaction_date
        varchar note "nullable, max 255"
        integer lock_version "optimistic concurrency, default 0"
        timestamp created_at
        timestamp updated_at
    }
    TRANSACTION_SUBMISSIONS {
        bigint id PK
        bigint user_id FK "UK with idempotency_key"
        uuid idempotency_key "one per opened form"
        char request_hash "HMAC-SHA-256 of account and details"
        bigint transaction_id FK "nullable; SET NULL on delete"
        timestamp created_at
    }
    BUDGETS {
        bigint id PK
        bigint user_id FK
        bigint category_id FK
        date month_start
        numeric amount "proposed whole yen; type to confirm"
        timestamptz created_at
        timestamptz updated_at
    }
    BILLS {
        bigint id PK
        bigint user_id FK
        bigint account_id FK
        bigint category_id FK
        bigint paid_transaction_id FK,UK "nullable"
        varchar title
        numeric amount "proposed whole yen; type to confirm"
        date due_date
        timestamptz created_at
        timestamptz updated_at
    }
```

## Reading the relationships

- `||` means exactly one; `o{` means zero or many; `o|` means zero or one.
- One user may own many accounts, categories, transactions, budgets, and bills. Each of those records has exactly one owner.
- Each transaction belongs to one account and optionally one category. A category can classify many transactions.
- Each budget belongs to one expense category. Each bill names one account and one expense category for its planned payment.
- A bill may have zero or one payment transaction; a transaction may settle zero or one bill. `paid_transaction_id` is nullable and unique. PostgreSQL's normal unique constraint allows multiple nulls, so many unpaid bills can exist.

## Why these tables and fields?

| Proposed decision | Explanation |
| --- | --- |
| Separate users and financial records | Makes data ownership explicit and supports multiple private user accounts. |
| Store `user_id` on every financial table | Makes owner-scoped queries direct, but requires consistency checks with every referenced record. |
| Separate accounts and categories | An account tells where money moved; a category tells why. |
| One transaction table with a type | Income and expenses share most fields, so separate tables would duplicate logic. |
| Separate bill reminders from transactions | Money is only counted when it actually moves. A future due date alone is not spending. |
| Store only the payment link on the bill | The transaction supplies the actual payment date and amount; a duplicated paid flag could disagree. |
| A date for `month_start` | A value such as `2026-11-01` identifies a calendar month without a separate month/year pair. |
| Timestamps for record changes | Records when a row was created or edited, independently of its financial date. |
| JPY-only MVP with no per-user currency field | Every account uses the same currency. Currency selectors, exchange rates, and multi-currency support are outside this plan. |
| Exact `numeric(12,0)` monetary fields | Whole yen is stored exactly. Accounts and transactions use `numeric(12,0)`, as recorded in the implemented schema notes. Budgets and bills should follow the same rule when they are added. |

## Implemented schema notes (Phase 5.2)

- **Money:** `accounts.opening_balance` and `transactions.amount` are `numeric(12,0)`, exact whole yen. Opening balances may be negative (−999,999,999,999 to 999,999,999,999). Transaction amounts are positive (1 to 999,999,999,999), and `type` says whether money came in or went out. PHP and Inertia.js carry these values as strings, and React uses `BigInt`; never a float.
- **Owner-matching account:** `accounts` has a unique key on `(id, user_id)`, and the composite foreign key `transactions (account_id, user_id)` references it. The database therefore rejects a transaction that points at another user's account, in addition to Laravel's ownership checks.
- **Deleting:**
  - An account that still has transactions cannot be deleted. The composite account-owner key is `ON DELETE NO ACTION` and is checked immediately, so the delete statement itself fails.
  - Deleting a user removes that user's accounts and transactions. Both cascades belong to the one `DELETE` statement, and the NO ACTION check runs at the end of that statement, after both cascades. A test proves this on PostgreSQL in CI.
- **Checks:**
  - On PostgreSQL, CHECK constraints enforce `type IN ('income', 'expense')`, the amount range, and `lock_version >= 0`. SQLite, used only for local tests, has no such checks.
  - `numeric(12,0)` **rounds** fractional input (`1.4` is stored as `1`), so the database alone is not enough.
  - Since Phase 5.3, server validation accepts only canonical whole-yen strings (`1` to `999999999999`, no sign, decimals, or leading zeros), `income` or `expense`, a real `Y-m-d` date from 1900-01-01 (PHP accepts year 0000, which PostgreSQL rejects) to today in Japan (`Asia/Tokyo`), and a note of at most 255 characters, before anything reaches the database.
- **`lock_version`:** used by edit and delete since Phase 5.5. Both must name the version the form read. The check and the write are one statement (`UPDATE ... SET lock_version = lock_version + 1 ... WHERE id = ? AND account_id = ? AND user_id = ? AND lock_version = ?`, or the matching `DELETE`), so a stale edit or delete changes no row and is refused instead of silently overwriting. Deleting a transaction keeps its `transaction_submissions` row and sets its `transaction_id` to NULL, so an old form cannot record it again.
- **`category_id`:** added in Phase 6.2; see the Phase 6.2 notes.
- **Dates:** `transaction_date` is written and read as a `Y-m-d` string, deliberately without a Laravel date cast. Such a cast would write a time that SQLite keeps and PostgreSQL drops. Like `accounts`, `transactions` uses Laravel's `timestamps()` for record changes.
- **Indexes:** `(user_id, transaction_date, id)` for history across accounts, and `(account_id, user_id)` for balances and the per-account history (Phase 5.4), which sorts that account's rows by `transaction_date desc, id desc`. A dedicated `(account_id, transaction_date, id)` index can be added if an account grows large.

## Implemented schema notes (Phase 6.1)

- **`categories`:** `id`, `user_id` (deleted with the user), `name` (`varchar(50)`), `type`, `archived_at` (NULL while in use), and timestamps.
- **Owner and type key:** a unique key on `(id, user_id, type)`. Since Phase 6.2, a composite foreign key from `transactions (category_id, user_id, type)` references it, so the database refuses another user's category, and a category whose type differs from the transaction's, without any cross-table CHECK. This is why a category's type never changes after creation.
- **Names:** a unique expression index on `(user_id, type, lower(name))`. One user cannot have two expense categories called `Food` and `food`; an archived category still holds its name, so restoring it never clashes. The request checks the same rule first with the database's own `lower()`. A duplicate that slips past the check between two simultaneous requests is refused by the index and reported as the same validation error. `lower()` folds only ASCII letters on SQLite, which is used only for local tests. On PostgreSQL, folding of other scripts depends on the database locale (CI uses `en_US.utf8`, which folds them).
- **Checks:** on PostgreSQL, `type IN ('income', 'expense')` and a name that is not blank after trimming spaces. Validation is stricter: a name is one line of at most 50 characters with at least one letter, number, punctuation mark or symbol, and without control characters, line or paragraph separators, private-use characters, or format characters (bidi marks and controls, zero-width spaces, soft hyphens and the like). Since Phase 6.2 it also refuses Hangul fillers, other invisible characters, unassigned code points that Unicode reserves as invisible, and noncharacters. Only the joiners U+200C and U+200D, and tag characters in the flags of England, Scotland and Wales, are allowed among format characters; variation selectors stay allowed for emoji. Known limit: joiners and variation selectors are accepted anywhere, so two names can still differ only by an invisible character; categories are visible only to their owner. The blank Braille pattern does not count as visible. Names saved before Phase 6.2 are not changed, but renaming one must meet the current rule.
- **Archive, not delete:** there is no delete route. Archive and restore set or clear `archived_at` and are safe to repeat. Each user may have at most 100 categories of each type, archived ones included (an application limit, checked before the insert: simultaneous requests can push the count above it; the extra categories remain, and no more of that type can then be added).

## Implemented schema notes (release prep R1)

- **`invitations`:** `id`, `email` (stored in lowercase, indexed), `token_hash` (`char(64)`, unique), `expires_at`, `used_at` and `revoked_at` (NULL until set), `user_id` (the user who registered with it; set to NULL if that user is deleted), and timestamps. It is not linked to any financial table.
- **Tokens:** a link holds a random 48-character token of ASCII letters and digits. Only its SHA-256 hash is stored, so a copy of the database contains no working link. Malformed tokens are refused before any lookup.
- **Single use:** registration looks up a usable invite (not used, not revoked, `expires_at` in the future) with a row lock on PostgreSQL, creates the user, then marks the invite used with a conditional `UPDATE … WHERE used_at IS NULL`, all in one transaction. A second request with the same link finds it used. The unique email on `users` is a second guard.

## Implemented schema notes (Phase 6.2)

- **`transactions.category_id`:** nullable. A composite foreign key `(category_id, user_id, type)` references `categories (id, user_id, type)`. A NULL category is not checked (`MATCH SIMPLE`), so a transaction may have no category. The key is `NO ACTION` and checked immediately: a category that classifies a transaction cannot be deleted, and changing a transaction's type while it keeps a category of the old type fails. Deleting a user still removes their categories and transactions together, because the check runs at the end of that one statement.
- **Index:** `(category_id, user_id, type)`, for the foreign key check and for later per-category queries.
- **Validation:** the request accepts a category only if it is one of the user's own, has the transaction's type, and is not archived. An edit may keep the transaction's current category after it was archived, but cannot switch to another archived one. Another user's category and a missing one get the same message, so the answer never tells whether a category exists. Known limits: a category archived after the check but before the write is still saved, and owner and type remain guaranteed by the key. A repeated submission of an already recorded form whose category was archived in between is refused with the archived message instead of being quietly accepted; nothing is recorded twice. The id must be a string or an integer; a float such as `12.0` is refused.
- **Submissions:** the keyed fingerprint of a recorded form includes the category, so the same form sent again with a different category is a conflict, not a silent replay. Fingerprints stored before Phase 6.2 do not include it, so a form recorded before the update and sent again after it is reported as a conflict instead of a replay; nothing is recorded twice.

## Implemented schema notes (Phase 5.3)

- **Current balance:** opening balance + SUM(income) − SUM(expense). The database sums each account's transactions in the same query that loads the accounts (`withActivityTotals()`), and PHP adds them with exact `BigInteger` arithmetic. The result is a whole-yen string and may exceed 12 digits.
- **`transaction_submissions`:** one row per submitted "record transaction" form.
  - Columns: `user_id` (cascade on user delete), `idempotency_key` (UUID, made once per opened form by the browser), `request_hash` (HMAC-SHA-256, keyed with the application key, of the account and submitted details, so the row does not keep a guessable fingerprint of a deleted transaction), `transaction_id` (`SET NULL` when the transaction is deleted), and `created_at`.
  - The unique key `(user_id, idempotency_key)` lets only one request claim a key. The claim and the transaction are written in one database transaction, so a double click, a retry, or two simultaneous requests create at most one transaction.
  - The same key with the same details records nothing new. The same key with different details is refused with a validation error.
  - A row outlives its transaction, so a late replay cannot recreate a deleted transaction. Rows are not yet pruned; retention can be decided later. `transaction_id` is indexed, so deleting a transaction does not scan the table.
  - Rotating `APP_KEY` changes the hash, so replaying a form submitted before the rotation is refused as different details rather than recorded twice.

## JPY representation rules

The MVP will accept and display **whole Japanese yen (JPY)**. For example, an expense of ¥1,000 means one thousand yen; it is not converted to 100,000 smaller units. Foreign-exchange conversion and multi-currency support are out of scope.

These rules cover **all** opening balances, transactions, budgets, and bills. The decision for the first two is recorded in the implemented schema notes above:

| Decision to finalize | Proposed starting rule | Why it matters |
| --- | --- | --- |
| Exact PostgreSQL representation | **Decided:** `numeric(12,0)`, where `12` is the maximum number of digits and `0` means no fractional digits. Use the same type for budgets and bills. | One exact type everywhere, with no fractional-yen storage. |
| Supported range | Choose a maximum amount and maximum possible balance/aggregate that both PostgreSQL and the PHP calculation strategy can handle exactly. | Valid individual entries can still produce a total outside the supported range. |
| Input conversion | Accept an unformatted whole-yen string such as `1000`; only opening balances may be negative. Reject fractions such as `1000.5`, scientific notation, invalid text, and out-of-range values. | Do not silently round or truncate user input. Validate before storage: casting to `numeric(p,0)` can round fractional input. |
| PHP calculations | Choose safe, range-checked integer arithmetic or an exact decimal strategy before implementation; keep PostgreSQL sums exact. | Exact database columns do not make PHP floating-point arithmetic exact. |
| Inertia.js/React transport | Send monetary values as canonical whole-yen strings, including calculated totals; keep form values as strings. | Avoid accidental conversion to JavaScript numbers and loss of large integer precision. TypeScript should reflect this contract. |
| Display conversion | Format `1000` as `¥1,000` without decimals, using a precision-safe formatter. Submit the canonical value rather than parsing the formatted label. | Formatting changes presentation, not stored units or value. Never multiply/divide by 100 for this JPY-only design. |

Add round-trip and boundary tests whenever amount handling is implemented. The schema tests cover storage; Phase 5.3 adds input validation tests.

For the exact storage and scale-rounding behavior behind this choice, see the [official PostgreSQL numeric-type documentation](https://www.postgresql.org/docs/current/datatype-numeric.html).

## Planned constraints and validation

The diagram shows shape, not every SQL constraint. The following rules are part of the proposed design:

1. Use primary keys, non-null required fields, and foreign keys. Require unique email addresses with a deliberate case-normalization policy.
2. Finalize the whole-yen representation and conversion contract above before migrations. Add database amount-range CHECK constraints and server validation; reject fractional input before database coercion. Preserve exact values through PHP, Inertia.js, React, and PostgreSQL.
3. Require transaction and bill amounts greater than zero; permit budget amounts of zero or greater. Opening balances may be negative to represent an account's initial state, though full debt management is outside the planned scope.
4. Limit category and transaction types to `income` or `expense`, using database CHECK constraints as well as request validation. A selected transaction category must match its type. Budgets and bills require expense categories.
5. Require `month_start` to be the first day of its month, and make `(user_id, category_id, month_start)` unique. This prevents two limits for the same category and month. Monthly actual spending is the sum of that user's expense transactions in that category from month start inclusive to next month start exclusive.
6. Require every selected account, category, and payment transaction to have the same owner as the parent row. Ordinary foreign keys to IDs alone do not enforce this. Plan composite foreign keys such as `(account_id, user_id)` referencing a unique `(id, user_id)` on accounts, and equivalent keys for categories and payment transactions. Still use Laravel ownership checks for helpful errors and access control.
7. Cross-table rules such as matching category type and matching a payment's expense type, amount, account, and category need application validation inside the payment workflow; a simple CHECK constraint cannot inspect another table. Record the actual payment date on the transaction and require full payment equal to the bill amount in the first release.
8. Lock and re-read the owned bill inside a database transaction before recording payment, and recheck its payment facts. If already linked, return the existing payment state without creating or changing an expense. Otherwise create the expense and set the link together. A unique payment link prevents reuse of one expense across bills but does not by itself prevent two simultaneous requests creating expenses for one bill. Disable the UI button during submission as feedback; the server rule is what prevents duplicates, including after retries or timeouts.
9. Restrict deletion of referenced accounts and categories; archive them instead. Reject new entries using archived choices while preserving historical display. Restrict deletion or financial edits of a linked payment transaction, and financial edits of a paid bill, until an explicit, confirmed undo-payment action clears the link and removes its expense together. Undo must also authorize, lock and re-read the bill, and roll back both changes on failure. Repeating it must not remove any unrelated transaction. Deleting an unpaid reminder after confirmation may remove just the reminder; deleting a paid reminder requires undoing its payment first. Ordinary transaction deletion requires separate confirmation and must reject linked payments.
10. Index foreign-key columns and common query paths, starting with `(user_id, transaction_date)` on transactions and `(user_id, due_date)` on bills. PostgreSQL does not automatically index referencing foreign-key columns. Revisit additional indexes using actual query needs later.

## Planned calculations, not stored duplicates

- Account balance = opening balance + all recorded income − all recorded expenses for that account. Treat opening balance as the baseline before the recorded history begins, rather than also entering it as income.
- Dashboard monthly income and expenses use transaction dates and the selected month's date range. Account balances include all recorded dates, not only the selected month. Avoid future-dated transactions in the first release; use bill reminders for future commitments.
- Budget remaining = monthly budget − matching recorded expense total. A negative result means the budget was exceeded.
- A bill is paid if its payment link exists. Otherwise its due date determines whether it is upcoming or overdue. Plan to use `Asia/Tokyo` for the MVP's definition of today; financial dates remain date-only values.

## Planned integrity tests alongside features

When each feature is implemented, add automated tests for its ownership checks and relevant constraints. Include rejected cross-user foreign keys, optional categories, matching category types, archived choices, money boundaries and exact totals, month-start and budget uniqueness rules, and protected linked payments. The bill-payment milestone also needs rollback, repeated-submit, and genuine concurrent-request tests showing exactly one linked expense. Use a dedicated PostgreSQL test database for these constraints and row-lock tests; an in-memory substitute cannot verify PostgreSQL concurrency behavior.

Recomputing these values from source records prevents stale stored totals. Framework-managed session or password-reset tables may be needed later; they are intentionally omitted from this domain diagram.
