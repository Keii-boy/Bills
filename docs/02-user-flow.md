# Planned user flow

The diagrams describe the planned MVP. The current Accounts and Dashboard screens show data owned by the signed-in user.

## Current registration: invite only (release prep R1)

- Bills is private. Nobody can register without an invite link from the owner. The login page says to ask the owner for one, and there is no sign-up link.
- **The owner** creates an invite on the server with `php artisan bills:invite friend@example.com`. The link is valid for 7 days by default (`--days=1` to `30`), works once, and is printed only once, because only a hash of it is stored.
  - A new invite for the same email replaces that email's older unused one.
  - `--revoke` cancels the email's unused invites, for example if a link was sent to the wrong person.
  - `php artisan bills:invites` lists recent invites as usable, used, revoked or expired, without links.
  - The command refuses an email that already has an account.
- **The invited person** opens the link and sees **Create your account** with the invited email filled in and fixed. They choose a name and a password. The account is always created for the invited email, whatever the form sends, and the person is signed in.
- Opening `/register` without an invite shows "Bills is invite-only". A link that cannot be used (unknown, expired, used, revoked or replaced) shows one message without saying which, and asks for a new link. An invite for an email that already has an account is refused and stays unused.
- Each invite creates at most one account, even if the form is sent twice or from two tabs at once. Once the account exists, any other unused link for that email stops working.
- Registration and password-reset requests are limited to 5 a minute from one address; login keeps its limit of 5 attempts per email and address.

## Current Accounts flow

- The Accounts list shows each account's current balance. With no accounts, the page links directly to the create form. Each account row is a keyboard-accessible link that stacks its name and balance on narrow screens.
- The create form takes an account name and a whole-yen opening balance. It accepts zero and negative values within the 12-digit limit. A validation error keeps the entered values visible and moves focus to the first invalid field. Successful creation opens the account detail page, except for a user's first account when they have no categories yet: that opens the category setup once (Phase 6.3, below).
- The detail page shows the current balance prominently and labels the opening balance as the starting point before recorded income and expenses. The current balance is the opening balance plus income minus expenses. Laravel sends whole-yen strings, and the interface formats them for display.
- The detail page links to **Record transaction**.
- Entering an Accounts screen moves focus to its heading so keyboard users can continue into the page. A validation response keeps focus handling within the form.

## Current transaction recording flow (Phase 5.3)

- **Record transaction** opens a form for that account only. The account comes from the URL and must belong to the signed-in user; any other account answers 404 before input is checked.
- The form takes a type (expense by default, or income), a positive whole-yen amount, a date (today in Japan by default, never later, and not before 1 January 1900), and an optional note of up to 255 characters. A validation error keeps the entered values and moves focus to the first invalid field.
- Each opened form carries one random submission key. Sending that form again, by a double click or a retry, records it only once. Reusing the key with changed details is refused with a message that links back to the account, so the user can check whether the first attempt was saved. Opening the form again starts a new key.
- A successful save opens the account page with the updated balance and the new transaction at the top of its history.

## Current transaction history flow (Phase 5.4)

- The account page lists that account's transactions under **Transactions**, newest date first; transactions on the same date show the most recently recorded first.
- Each row shows the note (or the type when there is no note), the date, the type in words, and the amount with its direction, such as `+¥2,000` or `-¥1,200`. The direction is never shown by colour alone.
- Twenty transactions are shown at a time. **Older** and **Newer** move through the history without losing or repeating a row, even when new transactions are recorded meanwhile. A page link that was altered by hand answers 404; a well-formed link that points past either end of the history returns to the newest page. Known limit: a page link contains the date and internal id of the transaction at the page boundary in readable form (no amount or note), so these appear in browser history and server access logs.
- With no transactions, the section says so and links to **Record transaction**.

## Current transaction editing and deletion flow (Phase 5.5)

- Each history row links to that transaction's edit form. The account and the transaction both come from the URL; the transaction must belong to that account and to the signed-in user. Anything else, including a transaction of the user's other account, answers 404 before input is checked.
- The edit form has the same fields and rules as the record form, filled with the saved values. **Save changes** returns to the account page with the updated balance. **Cancel** returns without saving.
- The form carries the version of the transaction it was opened from. If the transaction changed since then, for example in another tab, the save is refused: nothing is changed, the entered values stay in the form, and a message links to the latest version. Sending exactly the same changes twice is accepted once and not reported as a conflict.
- **Delete transaction** is on the edit form only. It opens a confirmation that states the balance effect, such as "Deleting this ¥1,200 expense raises the balance by ¥1,200", and that it cannot be undone. The delete is refused in the same way if the transaction changed after the form was opened. Saving or deleting a transaction that another tab has already deleted answers 404, and nothing is written. If the other tab's delete finishes during this tab's delete, this tab simply returns to the account page.
- Deletion is permanent. The submission key of the form that first recorded the transaction is kept, so resending that old form does not record the transaction again.
- Bill payments do not exist yet. When they do, a linked payment must be undone before its transaction can be edited or deleted, as planned below.

## Current categories flow (Phase 6.1)

- **Categories** in the sidebar lists the user's expense and income categories, in name order, with archived ones in their own section. The page explains that categories are optional and that a transaction without one still counts toward its account balance.
- **Add** opens a form with the type (expense or income; it cannot be changed later) and a name of up to 50 characters on one line, with at least one visible letter, number or symbol. A name must be new for that user and type, ignoring letter case; archived categories keep their names.
- **Rename** changes only the name. **Archive** hides a category from future choices without deleting it, and **Restore** brings it back; both are safe to repeat. The row then moves to the other list, keyboard focus follows it to its Restore or Archive button, and the change is announced to screen readers. Categories cannot be deleted.
- Another user's category, or a malformed id, answers 404 on every category page and action.
- A transaction can be given a category since Phase 6.2 (below).

## Current transaction category flow (Phase 6.2)

- The record and edit forms have **Category (optional)**. It lists only the user's active categories of the selected type, in name order, plus **No category**. Changing the type clears a category of the other type.
- With no categories of that type, the form says the transaction can be saved without one and links to **Categories > Add** with the type chosen. Following the link leaves the form; what was entered is not kept. Since Phase 6.3, saving the new category returns to the form (below).
- A category archived after it was chosen still shows on that transaction's edit form as "Name (archived)" and is kept if left unchanged. It cannot be chosen for another transaction.
- Another user's category, a missing one, one of the other type, or an archived one is refused with a message on the category field, and nothing is saved. If the chosen category was archived meanwhile, for example in another tab, the form shows **No category** after the refusal, and saving again records the transaction without a category unless another one is chosen.
- Each row of the account history shows its category, including archived ones, after the type.

## Current first-time category setup (Phase 6.3)

- Creating the first account, while the user has no categories at all (archived ones included), opens **Set up categories** once instead of the account page. Later accounts always open their account page.
- The page offers starter categories as unticked checkboxes: expense (Food, Transport, Rent, Utilities, Phone & internet, Shopping, Health, Entertainment) and income (Salary, Part-time job, Scholarship, Allowance, Other income). A name the user already has of that type, in any letter case or archived, is shown unticked with "(already added)" and cannot be ticked. If the user already has every suggestion, the page says so and offers only **Continue**.
- **Add selected categories** creates only the ticked ones and opens the account page (the Dashboard if the account is not the user's). The server accepts only the known suggestion keys, never names, and skips a name the user already has, so sending twice or from two tabs never duplicates or fails. Ticking nothing shows "Choose at least one category, or use Skip for now." The 100-per-type limit still applies.
- **Skip for now** opens the account page without creating anything. **Add your own category** opens **Categories > Add**. The setup page stays reachable at `/categories/setup` but is not linked elsewhere; categories can always be managed under **Categories**.
- **Categories > Add** opened from the record or edit form shows where it will return. After saving, the record form opens with the new category chosen and its type set; the edit form opens with its saved values, and the user chooses the new category there. **Cancel** returns to the form. The return address is built by the server from the user's own account and transaction only; anything else, including another user's records or a malformed value, returns to the category list instead.

## Current Dashboard flow

- The Dashboard shows the sum of the signed-in user's current account balances and links each row to its account details. Laravel uses the same balance value as Accounts and sends both the total and the row balances as exact whole-yen strings.
- An empty Dashboard shows ¥0 and links to account creation. An account with a ¥0 balance is still listed in Accounts overview.
- **Monthly summary (Phase 7).** Once the user has an account, the Dashboard shows one month's **Income**, **Expenses** and **Net** (income minus expenses, with a plus sign when positive and a minus sign when negative). By default this is the current month in Japan.
  - Only transactions dated in that month count, from its first day up to, not including, the next month's first day. Opening balances are never included; the total balance above still covers all history.
  - **Expenses by category** lists the month's expense categories, largest first. Equal amounts are in name order, and **No category** comes last. Archived categories appear as "Name (archived)". Each row shows its amount and a bar for its share of the month's expenses. Income is shown only as a total.
  - **Previous month**, **Next month** and **This month** move between months (`/dashboard?month=2026-11`) and keep the scroll position. **This month** appears only when it differs from **Next month**. After a change, keyboard focus moves to the new month's heading, so screen readers read it. Months run from January 1900 to the current month. Any other `month` value, such as a future month or malformed text, shows the current month.
  - A month without transactions shows ¥0 and "No transactions in November 2026."
- Dashboard links fetch fresh data on navigation. Browser privacy rules below apply to the Dashboard and every other private page.

## Browser privacy and session security

These rules apply to every signed-in page. `HandleInertiaRequests` applies the server side centrally, and `resources/js/lib/session-privacy.ts` handles the browser side.

- **Caching.** Every web response uses `Cache-Control: no-store, private`, so browsers and shared caches keep no copy.
  - `bootstrap/app.php` gives `HandleInertiaRequests` priority over `auth`, so guest redirects to login carry the policy too. Without that, Laravel's middleware sorting would run `auth` first.
  - Responses rendered by the exception handler outside that middleware, such as CSRF `419` and unknown-route `404`, receive the same policy.
  - Private pages such as Accounts and Settings are never prefetched.
- **History.** Inertia encrypts the history of signed-in pages when Laravel detects HTTPS or a loopback host (`localhost`, `127.0.0.1`, `[::1]`). Production must be served over HTTPS, with trusted proxies configured so Laravel detects it. Login, logout, profile deletion, and any change of signed-in user clear the history key. The key is kept per tab, so the browser also forgets it on every full page load and whenever a tab is hidden for a session change. A page from before that point is then fetched from the server as the current user instead of being decrypted from history.
- **Session marker.** Each sign-in receives a random marker that is shared as the `session_marker` page prop. It is not the session ID and grants nothing on its own. The browser sends it back in the `X-Bills-Session` header on every Inertia request.
- **Stale requests.** Laravel refuses a request whose marker does not belong to the current sign-in, before authentication and before any controller runs. A read reloads the whole page as the current user. A write is refused with `409` and saves nothing. The page reloads and says the change was not saved.
- **Other tabs.** Logout, login, and user switches send only the signal name (`session-ended` or `session-changed`) to other tabs over `BroadcastChannel`. A tab showing private data hides it immediately and reloads. No credentials, session IDs, markers, or financial data cross tabs.
- **Back and Forward.** A private page restored from history is checked with the server. A page from another sign-in is hidden and reloaded. Its history cannot be decrypted after that sign-in changes in this tab or after any full page load. Known limit: if a session ends without this tab being told, for example by idle expiry, Back within the same page load can briefly show an earlier page of that same sign-in before the server forces a full reload. These protections depend on encrypted history, so they need HTTPS (or loopback) with trusted proxies configured. A page frozen in the back-forward cache is hidden and reloaded. If the browser is offline, the page stays hidden and reloads once when the connection returns.
- **Expiry and failures.** An expired session (`419`) reloads the page, which leads to login when the session has ended. While offline, a write is not sent and nothing is queued. A network failure shows a warning, because the change may or may not have been saved. Failed writes are never resent automatically. Reload and check before trying again.
- **Idle sessions.** Bills never polls in the background, so an idle session expires as configured. Opt-in Remember me is unchanged.

## Planned login and first-time setup

The first functional milestone is **log in → create an account → record an expense → view the updated account balance**. The account page will show that balance before the full dashboard milestone. Category setup is offered but optional for transactions.

```mermaid
flowchart TD
    Start[Open Bills] --> Session{Logged in?}
    Session -->|No| Auth[Log in, or register from an invite link]
    Auth --> AuthOK{Authentication succeeds?}
    AuthOK -->|No| AuthError[Show helpful errors]
    AuthError --> Auth
    AuthOK -->|Yes| HasAccount{Any active owned accounts?}
    Session -->|Yes| HasAccount
    HasAccount -->|No| CreateAccount[Create first account with JPY opening balance]
    CreateAccount --> AccountOK{Valid account input?}
    AccountOK -->|No| AccountError[Show field errors and retain input]
    AccountError --> CreateAccount
    AccountOK -->|Yes| CategoryChoice{Set up categories now?}
    CategoryChoice -->|Yes| Categories[Create income or expense categories]
    Categories --> CategoryOK{Valid category input?}
    CategoryOK -->|No| Categories
    CategoryOK -->|Yes| AccountPage[Account overview and balance]
    CategoryChoice -->|Skip for now| AccountPage
    HasAccount -->|Yes| AccountPage
    AccountPage --> Manage[Manage owned accounts and categories later]
    Manage --> AccountPage
    AccountPage --> Entry[Record income or expense]
    Entry --> Transactions[Transaction workflow below]
    Transactions --> AccountPage
    AccountPage --> Dashboard[Later milestone: dashboard and monthly totals]
    Dashboard --> Budget[Later milestone: monthly expense-category budgets]
    Budget --> Dashboard
    Dashboard --> Bills[Later milestone: bill reminders and payments]
    Bills --> Dashboard
    AccountPage --> Logout[Log out]
    Logout --> Auth
```

## Planned transaction editing and deletion with bill payments

The edit and delete paths exist since Phase 5.5. The linked-payment check below arrives with bill payments.

```mermaid
flowchart TD
    Account[Account overview] --> New[New transaction form]
    Account --> History[Browse owned transactions]
    History --> Edit[Edit transaction form]
    New --> Validate{Authorized and valid whole-yen input?}
    Edit --> Validate
    Validate -->|No| Errors[Show field errors or deny access; save nothing]
    Errors --> Return[Return to the appropriate form if allowed]
    Validate -->|Yes| Save[Create or update the owned transaction]
    Save --> Updated[Show updated account balance and history]
    Edit --> Delete[Request transaction deletion]
    Delete --> Confirm{Confirm deletion and its balance effect?}
    Confirm -->|Cancel| Edit
    Confirm -->|Confirm| Check{Owned record and no linked bill payment?}
    Check -->|No| Refuse[Deny deletion; linked payments require undo-payment workflow]
    Refuse --> Edit
    Check -->|Yes| Remove[Delete transaction]
    Remove --> Updated
```

An edit of a linked bill payment's financial fields is also blocked until payment is undone. Neither the browser's confirmation nor a hidden button replaces server authorization. All transaction lists and summaries must be owner-scoped too.

## Planned bill payment and repeat-submission handling

```mermaid
flowchart TD
    List[View owned bill reminders] --> Unpaid{Bill unpaid?}
    Unpaid -->|No| Paid[Show existing payment; payment button unavailable]
    Unpaid -->|Yes| Submit[Submit payment date; disable button while pending]
    Submit --> Validate{Authorized and valid input?}
    Validate -->|No| Errors[Show errors or deny access; create nothing]
    Validate -->|Yes| Lock[Begin database transaction; lock and re-read owned bill]
    Lock --> Linked{Payment already linked?}
    Linked -->|Yes| Existing[End transaction; return existing payment with no new expense]
    Linked -->|No| Recheck[Recheck amount, account, category, and ownership]
    Recheck --> Atomic[Create expense and link bill in the same transaction]
    Atomic --> Result{Commit succeeds?}
    Result -->|Yes| Done[Show paid bill and updated balance]
    Result -->|No| Rollback[Roll back both changes; reload current bill state]
    Existing --> List
    Done --> List
    Rollback --> List
    Errors --> List
```

If rechecking fails after the lock, roll back and show an error without creating an expense. While pending, the UI should show progress; after any response it should refresh the authoritative bill state. A network timeout does not prove payment failed: reload first, and let any retry go through the same server check. This handles double-clicks, retries, and requests from multiple browser tabs without relying on the disabled button.

Undo payment is a separate planned action with explicit confirmation. It must authorize, lock and re-read the bill, clear its payment link, and delete the linked expense in one database transaction. A repeat undo must not remove any unrelated transaction. A paid reminder cannot be deleted until payment has been undone; an unpaid reminder can be deleted after confirmation without changing balances.

## Why this flow?

- Authentication comes before private data. A successful login identifies whose accounts, categories, and transactions may be used.
- A new user is directed to account creation before transaction entry because each transaction needs a place where money moved. Explain the opening balance and offer categories next, with a clear skip option. Do not silently create example financial records.
- If the user has no categories, the transaction form should offer category creation or an uncategorized entry. Budgets and bill reminders require an expense category and should point to setup when none exists. Any workflow requiring an account should similarly point to account setup if no active one exists.
- The account page is the first return point so users can see a balance change immediately. A later dashboard adds cross-account monthly summaries.
- Validation errors should appear beside form fields and preserve entered values. Access denials should not expose another user's record details.
- Editing and deleting have separate paths. Deleting needs explicit confirmation and a server check that the transaction is not a linked bill payment. Referenced accounts and categories are archived instead of deleted, and archived choices cannot be used for new financial entries.
- Recording payment is one database transaction: either the expense and bill link both save, or neither saves. This prevents a reminder appearing paid without a matching expense.
- Ordinary bill reminder creation, budget changes, and account/category changes also require validation and ownership checks; some error branches are omitted to keep the diagrams readable.
- Tests are planned alongside these workflows: first-time setup and skip behavior, denied cross-user actions, confirmed versus canceled deletion, exact JPY balance changes, and one expense after repeated or concurrent payment requests.

The reminder list is planned to derive `paid` from a linked payment, `overdue` from an unpaid due date before today, and `upcoming` from an unpaid due date today or later. Store the underlying facts instead of a status that can become stale overnight.
