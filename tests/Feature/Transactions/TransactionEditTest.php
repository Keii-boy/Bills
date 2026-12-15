<?php

namespace Tests\Feature\Transactions;

use App\Http\Requests\Transactions\DestroyTransactionRequest;
use App\Http\Requests\Transactions\UpdateTransactionRequest;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TransactionEditTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // 12:00 in Tokyo on 9 December 2026.
        $this->travelTo('2026-12-09 03:00:00');
    }

    private function account(User $user, string $name = 'Cash', string $openingBalance = '10000'): Account
    {
        return $user->accounts()->create(['name' => $name, 'opening_balance' => $openingBalance]);
    }

    /** @param array<string, mixed> $attributes */
    private function record(User $user, Account $account, array $attributes = []): Transaction
    {
        return Transaction::factory()->for($user)->create([
            'account_id' => $account->id,
            'type' => 'expense',
            'amount' => '1200',
            'transaction_date' => '2026-12-01',
            'note' => 'Synthetic groceries',
            ...$attributes,
        ]);
    }

    /** @return array<string, mixed> */
    private function changes(array $overrides = []): array
    {
        return [
            'type' => 'expense',
            'amount' => '1500',
            'transaction_date' => '2026-12-02',
            'note' => 'Synthetic market',
            'lock_version' => 0,
            ...$overrides,
        ];
    }

    private function balanceOf(Account $account): string
    {
        return Account::query()->withActivityTotals()->findOrFail($account->id)->currentBalance();
    }

    /** @return array<string, string|null> */
    private function stored(Transaction $transaction): array
    {
        $fresh = $transaction->fresh();

        return [
            'type' => $fresh->type,
            'amount' => $fresh->amount,
            'transaction_date' => $fresh->transaction_date,
            'note' => $fresh->note,
            'lock_version' => (string) $fresh->lock_version,
        ];
    }

    public function test_guests_cannot_open_edit_or_delete_and_nothing_changes(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account);
        $route = ['account' => $account, 'transaction' => $transaction];

        $this->get(route('accounts.transactions.edit', $route))->assertRedirectToRoute('login');
        $this->put(route('accounts.transactions.update', $route), $this->changes())->assertRedirectToRoute('login');
        $this->delete(route('accounts.transactions.destroy', $route), ['lock_version' => 0])->assertRedirectToRoute('login');

        $this->assertSame('1200', $transaction->fresh()->amount);
    }

    public function test_the_edit_page_shows_the_saved_values_and_version(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account, ['note' => null]);
        $base = '/accounts/'.$account->id.'/transactions/'.$transaction->id;

        $this->actingAs($user)->get(route('accounts.transactions.edit', [$account, $transaction]))->assertInertia(
            fn (Assert $page) => $page->component('transactions/edit', false)
                ->where('account', ['id' => $account->id, 'name' => 'Cash'])
                ->where('transaction', [
                    'id' => $transaction->id,
                    'type' => 'expense',
                    'amount' => '1200',
                    'transaction_date' => '2026-12-01',
                    'note' => null,
                    'category_id' => null,
                    'lock_version' => 0,
                ])
                ->where('today', '2026-12-09')
                ->where('earliest_date', '1900-01-01')
                ->where('links', [
                    'account' => '/accounts/'.$account->id,
                    'edit' => $base.'/edit',
                    'update' => $base,
                    'destroy' => $base,
                    'add_category' => [
                        'income' => '/categories/create?type=income&return_account='.$account->id.'&return_transaction='.$transaction->id,
                        'expense' => '/categories/create?type=expense&return_account='.$account->id.'&return_transaction='.$transaction->id,
                    ],
                ]),
        );
    }

    public function test_the_history_links_each_row_to_its_edit_page(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account);

        $this->actingAs($user)->get(route('accounts.show', $account))->assertInertia(
            fn (Assert $page) => $page->component('accounts/show', false)
                ->where('transactions.data.0.edit_url', '/accounts/'.$account->id.'/transactions/'.$transaction->id.'/edit'),
        );
    }

    /** Another user's account, another user's transaction, or a transaction of another own account all answer 404. */
    public function test_transactions_outside_this_users_account_answer_not_found_and_stay_unchanged(): void
    {
        $user = User::factory()->create();
        $cash = $this->account($user);
        $bank = $this->account($user, 'Bank');
        $onBank = $this->record($user, $bank);
        $otherUser = User::factory()->create();
        $foreignAccount = $this->account($otherUser, 'Private');
        $foreign = $this->record($otherUser, $foreignAccount);
        $this->actingAs($user);

        $cases = [
            'transaction of another own account' => [$cash, $onBank],
            'another users transaction under own account' => [$cash, $foreign],
            'another users account and transaction' => [$foreignAccount, $foreign],
            'missing transaction' => [$cash, $foreign->id + 100],
            'malformed transaction id' => [$cash, 'invalid'],
            'zero transaction id' => [$cash, '0'],
            'negative transaction id' => [$cash, '-1'],
            'transaction id beyond bigint' => [$cash, '9223372036854775808'],
        ];

        foreach ($cases as $route) {
            $this->get(route('accounts.transactions.edit', $route))->assertNotFound();
            $this->put(route('accounts.transactions.update', $route), $this->changes())->assertNotFound();
            // Ownership is checked before validation, so even invalid input learns nothing beyond 404.
            $this->put(route('accounts.transactions.update', $route), ['amount' => 'bad'])->assertNotFound();
            $this->delete(route('accounts.transactions.destroy', $route), ['lock_version' => 0])->assertNotFound();
        }

        $this->assertSame('1200', $onBank->fresh()->amount);
        $this->assertSame('1200', $foreign->fresh()->amount);
        $this->assertSame(2, Transaction::query()->count());
    }

    public function test_an_edit_saves_exactly_and_moves_the_balance(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user, 'Cash', '10000');
        $transaction = $this->record($user, $account);
        $this->assertSame('8800', $this->balanceOf($account));
        $this->actingAs($user);

        $this->put(route('accounts.transactions.update', [$account, $transaction]), $this->changes())
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('accounts.show', $account);

        $this->assertSame([
            'type' => 'expense',
            'amount' => '1500',
            'transaction_date' => '2026-12-02',
            'note' => 'Synthetic market',
            'lock_version' => '1',
        ], $this->stored($transaction));
        $this->assertSame('8500', $this->balanceOf($account));

        // Turning the expense into income moves the balance by twice the amount.
        $this->put(route('accounts.transactions.update', [$account, $transaction]), $this->changes([
            'type' => 'income',
            'note' => '',
            'lock_version' => 1,
        ]))->assertSessionHasNoErrors();

        $this->assertSame('11500', $this->balanceOf($account));
        $this->assertNull($transaction->fresh()->note);
        $this->assertSame(2, $transaction->fresh()->lock_version);
    }

    public function test_an_edit_reaches_the_twelve_digit_limit_exactly(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user, 'Savings', '999999999999');
        $transaction = $this->record($user, $account, ['type' => 'income', 'amount' => '1']);

        $this->actingAs($user)
            ->put(route('accounts.transactions.update', [$account, $transaction]), $this->changes(['type' => 'income', 'amount' => '999999999999']))
            ->assertSessionHasNoErrors();

        $this->assertSame('1999999999998', $this->balanceOf($account));
    }

    public function test_a_stale_edit_is_refused_and_changes_nothing(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account);
        $this->actingAs($user);

        // Someone else saves first, from the same version 0.
        $this->put(route('accounts.transactions.update', [$account, $transaction]), $this->changes(['amount' => '1300']))
            ->assertSessionHasNoErrors();
        $afterFirst = $this->stored($transaction);

        $this->from(route('accounts.transactions.edit', [$account, $transaction]))
            ->put(route('accounts.transactions.update', [$account, $transaction]), $this->changes(['amount' => '1400']))
            ->assertRedirectToRoute('accounts.transactions.edit', [$account, $transaction])
            ->assertSessionHasErrors('lock_version')
            ->assertSessionHasInput('amount', '1400');

        $this->assertSame($afterFirst, $this->stored($transaction));
        $this->assertSame('1', $afterFirst['lock_version']);
    }

    public function test_the_same_edit_sent_twice_is_saved_once_without_an_error(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account);
        $this->actingAs($user);

        foreach (range(1, 2) as $attempt) {
            $this->put(route('accounts.transactions.update', [$account, $transaction]), $this->changes())
                ->assertSessionHasNoErrors()
                ->assertRedirectToRoute('accounts.show', $account);
        }

        $this->assertSame(1, $transaction->fresh()->lock_version);
        $this->assertSame('8500', $this->balanceOf($account));
    }

    public function test_body_fields_cannot_move_the_transaction_or_set_its_version(): void
    {
        $user = User::factory()->create();
        $cash = $this->account($user);
        $bank = $this->account($user, 'Bank');
        $otherUser = User::factory()->create();
        $transaction = $this->record($user, $cash);

        $this->actingAs($user)->put(route('accounts.transactions.update', [$cash, $transaction]), $this->changes([
            'account_id' => (string) $bank->id,
            'user_id' => (string) $otherUser->id,
            'id' => '999',
        ]))->assertSessionHasNoErrors();

        $fresh = $transaction->fresh();
        $this->assertSame($cash->id, $fresh->account_id);
        $this->assertSame($user->id, $fresh->user_id);
        $this->assertSame(1, $fresh->lock_version);
        $this->assertSame(0, $bank->transactions()->count());
    }

    #[DataProvider('invalidEdits')]
    public function test_invalid_edits_are_rejected_without_changes(string $field, mixed $value): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account);
        $before = $this->stored($transaction);

        $this->actingAs($user)
            ->putJson(route('accounts.transactions.update', [$account, $transaction]), $this->changes([$field => $value]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertSame($before, $this->stored($transaction));
    }

    public static function invalidEdits(): array
    {
        return [
            'unknown type' => ['type', 'refund'],
            'fractional amount' => ['amount', '1200.5'],
            'zero amount' => ['amount', '0'],
            'leading zero' => ['amount', '01200'],
            'thirteen digits' => ['amount', '1000000000000'],
            'JSON number amount' => ['amount', 1500],
            'tomorrow in Japan' => ['transaction_date', '2026-12-10'],
            'before 1900' => ['transaction_date', '1899-12-31'],
            'impossible date' => ['transaction_date', '2026-02-30'],
            'note over 255 characters' => ['note', str_repeat('a', 256)],
            'note with a NUL byte' => ['note', "Synthetic\0note"],
            'missing version' => ['lock_version', null],
            'negative version' => ['lock_version', -1],
            'version as text' => ['lock_version', 'one'],
            'fractional version' => ['lock_version', 1.5],
            'version beyond the column' => ['lock_version', 2147483648],
        ];
    }

    public function test_deleting_restores_the_balance_and_keeps_the_submission_key(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user, 'Cash', '10000');
        $this->actingAs($user);

        // Record through the real form, so the submission row exists.
        $this->post(route('accounts.transactions.store', $account), [
            'type' => 'expense',
            'amount' => '1200',
            'transaction_date' => '2026-12-01',
            'idempotency_key' => self::KEY,
        ])->assertSessionHasNoErrors();
        $transaction = $account->transactions()->sole();
        $this->assertSame('8800', $this->balanceOf($account));

        $this->delete(route('accounts.transactions.destroy', [$account, $transaction]), ['lock_version' => 0])
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('accounts.show', $account);

        $this->assertModelMissing($transaction);
        $this->assertSame('10000', $this->balanceOf($account));
        $this->assertDatabaseHas('transaction_submissions', ['idempotency_key' => self::KEY, 'transaction_id' => null]);

        // Replaying the original form does not bring it back.
        $this->post(route('accounts.transactions.store', $account), [
            'type' => 'expense',
            'amount' => '1200',
            'transaction_date' => '2026-12-01',
            'idempotency_key' => self::KEY,
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $account->transactions()->count());

        // A second delete of the same transaction finds nothing to delete.
        $this->delete(route('accounts.transactions.destroy', [$account, $transaction]), ['lock_version' => 0])->assertNotFound();
    }

    public function test_deleting_a_version_that_changed_since_it_was_confirmed_is_refused(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account);
        $this->actingAs($user);

        $this->put(route('accounts.transactions.update', [$account, $transaction]), $this->changes())->assertSessionHasNoErrors();

        $this->from(route('accounts.transactions.edit', [$account, $transaction]))
            ->delete(route('accounts.transactions.destroy', [$account, $transaction]), ['lock_version' => 0])
            ->assertRedirectToRoute('accounts.transactions.edit', [$account, $transaction])
            ->assertSessionHasErrors('lock_version');

        $this->assertModelExists($transaction);
        $this->assertSame('1500', $transaction->fresh()->amount);
    }

    #[DataProvider('invalidVersions')]
    public function test_a_delete_without_a_valid_version_is_rejected(mixed $version): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account);

        $this->actingAs($user)
            ->deleteJson(route('accounts.transactions.destroy', [$account, $transaction]), ['lock_version' => $version])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lock_version');

        $this->assertModelExists($transaction);
    }

    public static function invalidVersions(): array
    {
        return [
            'missing' => [null],
            'negative' => [-1],
            'text' => ['one'],
            'beyond the column' => [2147483648],
        ];
    }

    /** Another tab deletes the transaction after this request found it, but before its write. */
    private function deleteOnceResolved(string $request, Transaction $transaction): void
    {
        // The framework validates a form request in an earlier after-resolving callback, so this runs after authorize().
        $this->app->afterResolving($request, function (UpdateTransactionRequest|DestroyTransactionRequest $resolved) use ($transaction) {
            // Throws unless authorize() has already found the transaction, so the hook order is proven, not assumed.
            $this->assertSame($transaction->id, $resolved->ownedTransaction()->id);
            Transaction::query()->whereKey($transaction->id)->delete();
        });
    }

    public function test_an_edit_of_a_transaction_deleted_meanwhile_answers_not_found(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account);
        $this->deleteOnceResolved(UpdateTransactionRequest::class, $transaction);

        $this->actingAs($user)
            ->put(route('accounts.transactions.update', [$account, $transaction]), $this->changes())
            ->assertNotFound();

        $this->assertModelMissing($transaction);
        $this->assertSame('10000', $this->balanceOf($account));
    }

    public function test_a_delete_of_a_transaction_deleted_meanwhile_returns_to_the_account(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account);
        $this->deleteOnceResolved(DestroyTransactionRequest::class, $transaction);
        $this->actingAs($user);

        $writes = $this->writesWhile(
            fn () => $this->delete(route('accounts.transactions.destroy', [$account, $transaction]), ['lock_version' => 0])
                ->assertSessionHasNoErrors()
                ->assertRedirectToRoute('accounts.show', $account),
            'delete from "transactions"',
        );

        // Two deletes ran: the other tab's (by id only) and then this request's guarded one, which found nothing.
        $this->assertCount(2, $writes);
        $this->assertStringNotContainsString('"lock_version"', $writes[0]);
        $this->assertGuardedByOwnerAndVersion($writes[1]);
        $this->assertModelMissing($transaction);
    }

    /** @return list<string> */
    private function writesWhile(callable $send, string $prefix): array
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $send();

        return array_values(array_filter($queries, fn (string $sql) => str_starts_with($sql, $prefix)));
    }

    private function assertGuardedByOwnerAndVersion(string $sql): void
    {
        foreach (['"id" = ?', '"account_id" = ?', '"user_id" = ?', '"lock_version" = ?'] as $condition) {
            $this->assertStringContainsString($condition, substr($sql, strpos($sql, ' where ')), $condition);
        }
    }

    public function test_an_edit_checks_owner_and_version_in_the_same_statement_as_the_write(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account);
        $this->actingAs($user);

        $writes = $this->writesWhile(
            fn () => $this->put(route('accounts.transactions.update', [$account, $transaction]), $this->changes())->assertSessionHasNoErrors(),
            'update "transactions"',
        );

        $this->assertCount(1, $writes);
        $this->assertStringContainsString('"lock_version" = "lock_version" + 1', $writes[0]);
        $this->assertGuardedByOwnerAndVersion($writes[0]);
    }

    public function test_a_delete_checks_owner_and_version_in_the_same_statement_as_the_write(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account);
        $this->actingAs($user);

        $writes = $this->writesWhile(
            fn () => $this->delete(route('accounts.transactions.destroy', [$account, $transaction]), ['lock_version' => 0])->assertSessionHasNoErrors(),
            'delete from "transactions"',
        );

        $this->assertCount(1, $writes);
        $this->assertGuardedByOwnerAndVersion($writes[0]);
    }
}
