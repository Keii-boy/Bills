<?php

namespace Tests\Feature\Transactions;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TransactionRoutesTest extends TestCase
{
    use RefreshDatabase;

    // Synthetic keys only. Real forms get a fresh random key from the browser.
    private const KEY_A = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private const KEY_B = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // 12:00 in Tokyo, well away from the date boundary unless a test moves the clock itself.
        $this->travelTo('2026-12-09 03:00:00');
    }

    private function account(User $user, string $openingBalance = '10000', string $name = 'Cash'): Account
    {
        return $user->accounts()->create(['name' => $name, 'opening_balance' => $openingBalance]);
    }

    /** @return array<string, string> */
    private function input(array $overrides = []): array
    {
        return [
            'type' => 'expense',
            'amount' => '1200',
            'transaction_date' => '2026-12-09',
            'note' => 'Synthetic groceries',
            'idempotency_key' => self::KEY_A,
            ...$overrides,
        ];
    }

    private function balanceOf(Account $account): string
    {
        return Account::query()->withActivityTotals()->findOrFail($account->id)->currentBalance();
    }

    public function test_guests_are_redirected_to_login_and_nothing_is_saved(): void
    {
        $account = $this->account(User::factory()->create());

        $this->get(route('accounts.transactions.create', $account))->assertRedirectToRoute('login');
        $this->post(route('accounts.transactions.store', $account), $this->input())->assertRedirectToRoute('login');

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('transaction_submissions', 0);
    }

    public function test_the_create_page_names_the_account_and_todays_date_in_japan(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        // 15:30 UTC on 9 December is already 10 December in Tokyo.
        $this->travelTo('2026-12-09 15:30:00');

        $this->actingAs($user)->get(route('accounts.transactions.create', $account))->assertInertia(
            fn (Assert $page) => $page->component('transactions/create', false)
                ->where('account', ['id' => $account->id, 'name' => 'Cash'])
                ->where('today', '2026-12-10')
                ->where('earliest_date', '1900-01-01')
                ->where('links', [
                    'account' => '/accounts/'.$account->id,
                    'store' => '/accounts/'.$account->id.'/transactions',
                    'add_category' => [
                        'income' => '/categories/create?type=income&return_account='.$account->id,
                        'expense' => '/categories/create?type=expense&return_account='.$account->id,
                    ],
                ]),
        );
    }

    public function test_the_account_page_links_to_the_create_page(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);

        $this->actingAs($user)->get(route('accounts.show', $account))->assertInertia(
            fn (Assert $page) => $page->component('accounts/show', false)
                ->where('links.record_transaction', '/accounts/'.$account->id.'/transactions/create'),
        );
    }

    public function test_recording_expenses_and_income_updates_the_balance_exactly(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user, '10000');

        $this->actingAs($user)
            ->post(route('accounts.transactions.store', $account), $this->input())
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('accounts.show', $account);

        $this->assertSame('8800', $this->balanceOf($account));

        $this->post(route('accounts.transactions.store', $account), $this->input([
            'type' => 'income',
            'amount' => '2000',
            'note' => '',
            'idempotency_key' => self::KEY_B,
        ]))->assertSessionHasNoErrors();

        $this->get(route('accounts.show', $account))->assertInertia(
            fn (Assert $page) => $page->component('accounts/show', false)->where('account', [
                'id' => $account->id,
                'name' => 'Cash',
                'opening_balance' => '10000',
                'current_balance' => '10800',
            ]),
        );

        $expense = $account->transactions()->where('type', 'expense')->sole();
        $this->assertSame('1200', $expense->amount);
        $this->assertSame('2026-12-09', $expense->transaction_date);
        $this->assertSame('Synthetic groceries', $expense->note);
        $this->assertTrue($expense->user->is($user));
        $this->assertNull($account->transactions()->where('type', 'income')->sole()->note);

        $this->assertDatabaseHas('transaction_submissions', [
            'user_id' => $user->id,
            'idempotency_key' => self::KEY_A,
            'transaction_id' => $expense->id,
        ]);

        // The stored fingerprint is keyed: it is not the plain SHA-256 of the guessable details.
        $storedHash = DB::table('transaction_submissions')->where('idempotency_key', self::KEY_A)->value('request_hash');
        $plainHash = hash('sha256', json_encode([
            'account_id' => $account->id,
            'type' => 'expense',
            'amount' => '1200',
            'transaction_date' => '2026-12-09',
            'note' => 'Synthetic groceries',
            'category_id' => null,
        ], JSON_THROW_ON_ERROR));
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $storedHash);
        $this->assertNotSame($plainHash, $storedHash);
    }

    public function test_balances_stay_exact_beyond_twelve_digits_in_both_directions(): void
    {
        $user = User::factory()->create();
        $rich = $this->account($user, '999999999999', 'Savings');
        $poor = $this->account($user, '-999999999999', 'Card');

        $this->actingAs($user)->post(route('accounts.transactions.store', $rich), $this->input([
            'type' => 'income',
            'amount' => '999999999999',
        ]))->assertSessionHasNoErrors();

        $this->post(route('accounts.transactions.store', $poor), $this->input([
            'amount' => '999999999999',
            'idempotency_key' => self::KEY_B,
        ]))->assertSessionHasNoErrors();

        $this->assertSame('1999999999998', $this->balanceOf($rich));
        $this->assertSame('-1999999999998', $this->balanceOf($poor));

        $this->get(route('accounts.index'))->assertInertia(
            fn (Assert $page) => $page->component('accounts/index', false)
                ->where('accounts.0.current_balance', '1999999999998')
                ->where('accounts.1.current_balance', '-1999999999998'),
        );
    }

    public function test_the_dashboard_total_includes_only_the_users_own_activity(): void
    {
        $user = User::factory()->create();
        $cash = $this->account($user, '10000');
        $bank = $this->account($user, '500', 'Bank');
        $otherUser = User::factory()->create();
        $foreign = $this->account($otherUser, '7');

        Transaction::factory()->for($user)->create(['account_id' => $cash->id, 'amount' => '1200']);
        Transaction::factory()->for($user)->income()->create(['account_id' => $bank->id, 'amount' => '3000']);
        Transaction::factory()->for($otherUser)->income()->create(['account_id' => $foreign->id, 'amount' => '99999']);

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->component('dashboard', false)
                ->where('total_balance', '12300')
                ->where('accounts', [
                    ['name' => 'Cash', 'current_balance' => '8800', 'href' => '/accounts/'.$cash->id],
                    ['name' => 'Bank', 'current_balance' => '3500', 'href' => '/accounts/'.$bank->id],
                ]),
        );
    }

    public function test_the_current_balance_refuses_to_guess_without_activity_totals(): void
    {
        $account = $this->account(User::factory()->create());

        $this->expectException(LogicException::class);

        $account->currentBalance();
    }

    public function test_another_users_account_answers_not_found_and_saves_nothing(): void
    {
        $foreign = $this->account(User::factory()->create(), '0', 'Private');
        $this->actingAs(User::factory()->create());

        $this->get(route('accounts.transactions.create', $foreign))->assertNotFound();
        $this->post(route('accounts.transactions.store', $foreign), $this->input())->assertNotFound();
        // Ownership is checked before validation, so even invalid input learns nothing beyond 404.
        $this->post(route('accounts.transactions.store', $foreign), ['amount' => 'bad'])->assertNotFound();

        foreach ([$foreign->id + 1, 'invalid', '0', '-1', '9223372036854775808'] as $segment) {
            $this->get(route('accounts.transactions.create', $segment))->assertNotFound();
            $this->post(route('accounts.transactions.store', $segment), $this->input())->assertNotFound();
        }

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('transaction_submissions', 0);
    }

    public function test_body_fields_cannot_choose_the_account_owner_or_version(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $otherUser = User::factory()->create();
        $foreign = $this->account($otherUser);

        $this->actingAs($user)->post(route('accounts.transactions.store', $account), $this->input([
            'account_id' => (string) $foreign->id,
            'user_id' => (string) $otherUser->id,
            'lock_version' => '9',
        ]))->assertSessionHasNoErrors();

        $transaction = Transaction::query()->sole();
        $this->assertSame($account->id, $transaction->account_id);
        $this->assertSame($user->id, $transaction->user_id);
        $this->assertSame(0, $transaction->fresh()->lock_version);
        $this->assertSame(0, $foreign->transactions()->count());
    }

    public function test_replaying_the_same_form_records_it_once(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user, '10000');
        $this->actingAs($user);

        foreach (range(1, 3) as $attempt) {
            $this->post(route('accounts.transactions.store', $account), $this->input())
                ->assertSessionHasNoErrors()
                ->assertRedirectToRoute('accounts.show', $account);
        }

        // An upper-case copy of the same key is the same key.
        $this->post(route('accounts.transactions.store', $account), $this->input(['idempotency_key' => strtoupper(self::KEY_A)]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Transaction::query()->count());
        $this->assertDatabaseCount('transaction_submissions', 1);
        $this->assertSame('8800', $this->balanceOf($account));
    }

    public function test_reusing_a_key_for_different_details_is_rejected_and_records_nothing_new(): void
    {
        $user = User::factory()->create();
        $cash = $this->account($user, '10000');
        $bank = $this->account($user, '0', 'Bank');
        $this->actingAs($user);

        $this->post(route('accounts.transactions.store', $cash), $this->input())->assertSessionHasNoErrors();

        $changes = [
            'amount' => ['amount' => '1300'],
            'type' => ['type' => 'income'],
            'date' => ['transaction_date' => '2026-12-08'],
            'note' => ['note' => 'Changed'],
        ];

        foreach ($changes as $change) {
            $this->postJson(route('accounts.transactions.store', $cash), $this->input($change))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('idempotency_key');
        }

        // The same details on another account are different details too.
        $this->from(route('accounts.transactions.create', $bank))
            ->post(route('accounts.transactions.store', $bank), $this->input())
            ->assertRedirectToRoute('accounts.transactions.create', $bank)
            ->assertSessionHasErrors('idempotency_key');

        $this->assertSame(1, Transaction::query()->count());
        $this->assertSame('8800', $this->balanceOf($cash));
        $this->assertSame('0', $this->balanceOf($bank));
    }

    public function test_the_same_key_from_two_users_records_one_transaction_each(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $firstAccount = $this->account($first);
        $secondAccount = $this->account($second);

        $this->actingAs($first)->post(route('accounts.transactions.store', $firstAccount), $this->input())->assertSessionHasNoErrors();
        $this->actingAs($second)->post(route('accounts.transactions.store', $secondAccount), $this->input())->assertSessionHasNoErrors();

        $this->assertSame(1, $firstAccount->transactions()->count());
        $this->assertSame(1, $secondAccount->transactions()->count());
    }

    public function test_a_failed_validation_does_not_use_up_the_key(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $this->actingAs($user);

        $this->post(route('accounts.transactions.store', $account), $this->input(['amount' => '12.5']))->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('transaction_submissions', 0);

        $this->post(route('accounts.transactions.store', $account), $this->input())->assertSessionHasNoErrors();
        $this->assertSame(1, Transaction::query()->count());
    }

    public function test_a_deleted_transaction_is_not_recreated_by_a_late_replay(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $this->actingAs($user);

        $this->post(route('accounts.transactions.store', $account), $this->input())->assertSessionHasNoErrors();
        Transaction::query()->sole()->delete();

        $this->assertDatabaseHas('transaction_submissions', ['idempotency_key' => self::KEY_A, 'transaction_id' => null]);

        $this->post(route('accounts.transactions.store', $account), $this->input())->assertSessionHasNoErrors();
        $this->assertSame(0, Transaction::query()->count());
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected_without_saving(string $field, mixed $value): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);

        $this->actingAs($user)
            ->postJson(route('accounts.transactions.store', $account), $this->input([$field => $value]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('transaction_submissions', 0);
    }

    public static function invalidInputs(): array
    {
        return [
            'missing type' => ['type', null],
            'unknown type' => ['type', 'refund'],
            'missing amount' => ['amount', null],
            'zero amount' => ['amount', '0'],
            'negative amount' => ['amount', '-1200'],
            'plus sign' => ['amount', '+1200'],
            'fractional amount' => ['amount', '1200.5'],
            'trailing zero fraction' => ['amount', '1200.0'],
            'leading zero' => ['amount', '01200'],
            'grouped digits' => ['amount', '1,200'],
            'exponent' => ['amount', '1e3'],
            'thirteen digits' => ['amount', '1000000000000'],
            'JSON number' => ['amount', 1200],
            'JSON float' => ['amount', 1200.5],
            'missing date' => ['transaction_date', null],
            'impossible date' => ['transaction_date', '2026-02-30'],
            'wrong date format' => ['transaction_date', '09/12/2026'],
            'date with time' => ['transaction_date', '2026-12-09 00:00:00'],
            // Inside the value: Laravel's TrimStrings middleware already strips a NUL byte at either end.
            'date with a NUL byte' => ['transaction_date', "2026\x00-12-09"],
            'tomorrow in Japan' => ['transaction_date', '2026-12-10'],
            'year zero' => ['transaction_date', '0000-01-01'],
            'before 1900' => ['transaction_date', '1899-12-31'],
            'note over 255 characters' => ['note', str_repeat('a', 256)],
            'note as an array' => ['note', ['a']],
            'note with a NUL byte' => ['note', "Synthetic\0note"],
            'note with a control character' => ['note', "Synthetic\x1Bnote"],
            'missing key' => ['idempotency_key', null],
            'malformed key' => ['idempotency_key', 'not-a-uuid'],
            'key as a number' => ['idempotency_key', 12345],
        ];
    }

    public function test_the_earliest_accepted_date_is_the_first_day_of_1900(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);

        $this->actingAs($user)
            ->post(route('accounts.transactions.store', $account), $this->input(['transaction_date' => '1900-01-01']))
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('accounts.show', $account);

        $this->assertSame('1900-01-01', $account->transactions()->sole()->transaction_date);
    }

    public function test_the_future_date_check_follows_midnight_in_japan(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $this->actingAs($user);

        // 23:59:59 on 9 December in Tokyo.
        $this->travelTo('2026-12-09 14:59:59');
        $this->postJson(route('accounts.transactions.store', $account), $this->input(['transaction_date' => '2026-12-10']))
            ->assertJsonValidationErrors('transaction_date');
        $this->postJson(route('accounts.transactions.store', $account), $this->input(['transaction_date' => '2026-12-09']))
            ->assertRedirectToRoute('accounts.show', $account);

        // 00:00:00 on 10 December in Tokyo, while UTC is still 9 December.
        $this->travelTo('2026-12-09 15:00:00');
        $this->postJson(route('accounts.transactions.store', $account), $this->input([
            'transaction_date' => '2026-12-10',
            'idempotency_key' => self::KEY_B,
        ]))->assertRedirectToRoute('accounts.show', $account);

        $this->assertSame(['2026-12-09', '2026-12-10'], $account->transactions()->orderBy('id')->pluck('transaction_date')->all());
    }

    public function test_a_note_that_is_not_valid_utf8_is_a_validation_error_not_a_server_error(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);

        // A form post can carry raw bytes that a JSON body cannot.
        $this->actingAs($user)
            ->from(route('accounts.transactions.create', $account))
            ->post(route('accounts.transactions.store', $account), $this->input(['note' => "Synthetic \xFF note"]))
            ->assertRedirectToRoute('accounts.transactions.create', $account)
            ->assertSessionHasErrors('note');

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('transaction_submissions', 0);
    }

    public function test_the_longest_note_and_a_multibyte_note_are_kept_exactly(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $note = str_repeat('食', 255);

        $this->actingAs($user)
            ->post(route('accounts.transactions.store', $account), $this->input(['note' => $note]))
            ->assertSessionHasNoErrors();

        $this->assertSame($note, DB::table('transactions')->value('note'));
    }
}
