<?php

namespace Tests\Feature\Transactions;

use App\Http\Requests\Transactions\StoreTransactionRequest;
use App\Http\Requests\Transactions\UpdateTransactionRequest;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 6.2: an optional category on each transaction. Only synthetic users and records.
 */
class TransactionCategoryTest extends TestCase
{
    use RefreshDatabase;

    private const KEY_A = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

    private const KEY_B = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

    private const UNKNOWN = 'Choose one of your categories, or no category.';

    private const ARCHIVED = 'This category is archived. Restore it on the Categories page, or choose another.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // 12:00 in Tokyo on 9 December 2026.
        $this->travelTo('2026-12-09 03:00:00');
    }

    private function account(User $user, string $name = 'Cash'): Account
    {
        return $user->accounts()->create(['name' => $name, 'opening_balance' => '10000']);
    }

    private function category(User $user, string $name = 'Food', string $type = 'expense', bool $archived = false): Category
    {
        $factory = Category::factory()->for($user);

        return ($archived ? $factory->archived() : $factory)->create(['name' => $name, 'type' => $type]);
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

    /** @return array<string, int|string|null> */
    private function stored(Transaction $transaction): array
    {
        $fresh = $transaction->fresh();

        return [
            'type' => $fresh->type,
            'amount' => $fresh->amount,
            'transaction_date' => $fresh->transaction_date,
            'note' => $fresh->note,
            'category_id' => $fresh->category_id,
            'lock_version' => $fresh->lock_version,
        ];
    }

    private function assertRejectedByDatabase(callable $write): void
    {
        try {
            // A nested transaction is a savepoint, so after the rejection PostgreSQL can still run later checks.
            DB::transaction($write);
        } catch (QueryException $exception) {
            // 23503 is PostgreSQL's foreign key violation; SQLite reports every constraint failure as 23000.
            $this->assertSame(DB::getDriverName() === 'pgsql' ? '23503' : '23000', (string) $exception->getCode());

            return;
        }

        $this->fail('The database must reject this write.');
    }

    // ---- recording

    public function test_a_transaction_is_recorded_with_one_of_the_users_categories_or_with_none(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user);
        $salary = $this->category($user, 'Salary', 'income');

        $this->actingAs($user);
        // A form post sends the id as a string.
        $this->post(route('accounts.transactions.store', $account), $this->input(['category_id' => (string) $food->id]))
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('accounts.show', $account);
        $this->postJson(route('accounts.transactions.store', $account), $this->input([
            'type' => 'income',
            'idempotency_key' => self::KEY_B,
            'category_id' => $salary->id,
        ]))->assertRedirectToRoute('accounts.show', $account);
        $this->post(route('accounts.transactions.store', $account), $this->input([
            'idempotency_key' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
            'category_id' => '',
        ]))->assertSessionHasNoErrors();
        $this->post(route('accounts.transactions.store', $account), $this->input([
            'idempotency_key' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd',
        ]))->assertSessionHasNoErrors();

        $this->assertSame([$food->id, $salary->id, null, null], $account->transactions()->orderBy('id')->pluck('category_id')->all());
    }

    #[DataProvider('unusableCategories')]
    public function test_an_unusable_category_is_rejected_and_nothing_is_recorded(string $case, string $message): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $value = $this->unusableCategory($case, $user);

        $this->actingAs($user)
            ->postJson(route('accounts.transactions.store', $account), $this->input(['category_id' => $value]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id' => $message])
            ->assertJsonMissingValidationErrors(['type', 'amount', 'transaction_date', 'note', 'idempotency_key']);

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('transaction_submissions', 0);
    }

    /** @return array<string, array{string, string}> */
    public static function unusableCategories(): array
    {
        return [
            'another user\'s category' => ['foreign', self::UNKNOWN],
            'a category that does not exist' => ['missing', self::UNKNOWN],
            'a category of the other type' => ['income', 'Choose an expense category, or no category.'],
            'an archived category' => ['archived', self::ARCHIVED],
            'text' => ['text', self::UNKNOWN],
            'a decimal' => ['decimal', self::UNKNOWN],
            'a leading zero' => ['leading-zero', self::UNKNOWN],
            'zero' => ['zero', self::UNKNOWN],
            'a negative number' => ['negative', self::UNKNOWN],
            'beyond the largest id' => ['overflow', self::UNKNOWN],
            'a list' => ['list', self::UNKNOWN],
            'true' => ['true', self::UNKNOWN],
            'a NUL byte' => ['nul', self::UNKNOWN],
        ];
    }

    private function unusableCategory(string $case, User $user): mixed
    {
        return match ($case) {
            'foreign' => $this->category(User::factory()->create())->id,
            'missing' => 999999,
            'income' => $this->category($user, 'Salary', 'income')->id,
            'archived' => $this->category($user, 'Old', 'expense', archived: true)->id,
            'text' => 'abc',
            'decimal' => '1.5',
            'leading-zero' => '01',
            'zero' => 0,
            'negative' => '-1',
            'overflow' => '9223372036854775808',
            'list' => ['1'],
            'true' => true,
            'nul' => "1\0",
        };
    }

    /**
     * JSON "12.0" arrives as a float, which the regex rule alone would read as "12". PHP's json_encode() writes 12.0 as
     * 12, so the body is encoded here with JSON_PRESERVE_ZERO_FRACTION to really send a float.
     */
    public function test_a_whole_number_float_is_not_accepted_as_a_category_id(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user);
        $transaction = $this->record($user, $account);
        $sendJson = fn (string $method, string $uri, array $body) => $this->actingAs($user)->call(
            $method, $uri, [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode($body, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR),
        );

        $float = (float) $food->id;
        $this->assertStringContainsString('.0', json_encode($float, JSON_PRESERVE_ZERO_FRACTION));

        $sendJson('POST', route('accounts.transactions.store', $account), $this->input(['category_id' => $float]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id' => self::UNKNOWN]);
        $sendJson('PUT', route('accounts.transactions.update', [$account, $transaction]), $this->changes(['category_id' => $float]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id' => self::UNKNOWN]);

        $this->assertSame(1, Transaction::query()->count());
        $this->assertNull($transaction->fresh()->category_id);
        $this->assertSame(0, $transaction->fresh()->lock_version);
        $this->assertDatabaseCount('transaction_submissions', 0);

        // The same id as an integer is accepted.
        $sendJson('POST', route('accounts.transactions.store', $account), $this->input(['category_id' => $food->id]))
            ->assertRedirectToRoute('accounts.show', $account);
        $this->assertSame($food->id, $account->transactions()->latest('id')->value('category_id'));
    }

    public function test_another_users_category_and_a_missing_one_give_the_same_answer(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $foreign = $this->category(User::factory()->create());

        $answer = fn (int $id) => $this->actingAs($user)
            ->postJson(route('accounts.transactions.store', $account), $this->input(['category_id' => $id]))
            ->assertUnprocessable()
            ->json('errors');

        $this->assertSame($answer($foreign->id), $answer($foreign->id + 1000));
    }

    public function test_the_same_form_sent_again_is_recorded_once_but_a_different_category_is_a_conflict(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user);
        $travel = $this->category($user, 'Travel');

        $this->actingAs($user);
        $this->post(route('accounts.transactions.store', $account), $this->input(['category_id' => $food->id]))->assertSessionHasNoErrors();
        $this->post(route('accounts.transactions.store', $account), $this->input(['category_id' => $food->id]))->assertSessionHasNoErrors();
        $this->post(route('accounts.transactions.store', $account), $this->input(['category_id' => $travel->id]))
            ->assertSessionHasErrors('idempotency_key');
        $this->post(route('accounts.transactions.store', $account), $this->input())->assertSessionHasErrors('idempotency_key');

        $this->assertSame([$food->id], $account->transactions()->pluck('category_id')->all());
    }

    public function test_a_category_archived_after_validation_is_still_saved_as_documented(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user);

        // Runs after the framework's own validation callback: the category was usable when it was checked.
        $this->app->afterResolving(StoreTransactionRequest::class, function () use ($food) {
            Category::query()->whereKey($food->id)->update(['archived_at' => now()]);
        });

        $this->actingAs($user)
            ->post(route('accounts.transactions.store', $account), $this->input(['category_id' => $food->id]))
            ->assertSessionHasNoErrors();

        // The accepted race: owner and type are still guaranteed by the database, only the archive state is not.
        $this->assertSame($food->id, $account->transactions()->sole()->category_id);
        $this->assertTrue($food->fresh()->isArchived());
    }

    // ---- forms

    public function test_the_create_page_offers_only_this_users_active_categories_by_type_in_name_order(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user, 'Food');
        $apples = $this->category($user, 'apples');
        $salary = $this->category($user, 'Salary', 'income');
        $this->category($user, 'Old', 'expense', archived: true);
        $this->category(User::factory()->create(), 'Foreign');

        $this->actingAs($user)->get(route('accounts.transactions.create', $account))->assertInertia(
            fn (Assert $page) => $page->component('transactions/create', false)->where('categories', [
                'income' => [['id' => $salary->id, 'name' => 'Salary', 'archived' => false]],
                'expense' => [
                    ['id' => $apples->id, 'name' => 'apples', 'archived' => false],
                    ['id' => $food->id, 'name' => 'Food', 'archived' => false],
                ],
            ]),
        );
    }

    public function test_a_new_user_gets_empty_category_lists(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('accounts.transactions.create', $this->account($user)))->assertInertia(
            fn (Assert $page) => $page->where('categories', ['income' => [], 'expense' => []]),
        );
    }

    public function test_the_edit_page_keeps_the_transactions_own_archived_category_as_a_choice(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user, 'Food');
        $old = $this->category($user, 'Old');
        $this->category($user, 'Older', 'expense', archived: true);
        $transaction = $this->record($user, $account, ['category_id' => $old->id]);
        Category::query()->whereKey($old->id)->update(['archived_at' => now()]);

        $this->actingAs($user)->get(route('accounts.transactions.edit', [$account, $transaction]))->assertInertia(
            fn (Assert $page) => $page->component('transactions/edit', false)
                ->where('transaction.category_id', $old->id)
                ->where('categories', [
                    'income' => [],
                    'expense' => [
                        ['id' => $food->id, 'name' => 'Food', 'archived' => false],
                        ['id' => $old->id, 'name' => 'Old', 'archived' => true],
                    ],
                ]),
        );
    }

    // ---- editing

    public function test_an_edit_can_set_change_and_remove_the_category(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user);
        $travel = $this->category($user, 'Travel');
        $transaction = $this->record($user, $account);
        $update = route('accounts.transactions.update', [$account, $transaction]);

        $this->actingAs($user);
        $this->put($update, $this->changes(['category_id' => (string) $food->id]))->assertSessionHasNoErrors();
        $this->assertSame($food->id, $transaction->fresh()->category_id);

        $this->put($update, $this->changes(['category_id' => $travel->id, 'lock_version' => 1]))->assertSessionHasNoErrors();
        $this->assertSame($travel->id, $transaction->fresh()->category_id);

        $this->put($update, $this->changes(['category_id' => '', 'lock_version' => 2]))->assertSessionHasNoErrors();
        $this->assertNull($transaction->fresh()->category_id);
        $this->assertSame(3, $transaction->fresh()->lock_version);
    }

    public function test_an_edit_keeps_an_archived_category_unchanged_but_cannot_switch_to_another_archived_one(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $old = $this->category($user, 'Old');
        $older = $this->category($user, 'Older', 'expense', archived: true);
        $transaction = $this->record($user, $account, ['category_id' => $old->id]);
        Category::query()->whereKey($old->id)->update(['archived_at' => now()]);
        $update = route('accounts.transactions.update', [$account, $transaction]);

        $this->actingAs($user);
        $this->putJson($update, $this->changes(['category_id' => $older->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id' => self::ARCHIVED]);
        $this->assertSame($old->id, $transaction->fresh()->category_id);
        $this->assertSame(0, $transaction->fresh()->lock_version);

        $this->put($update, $this->changes(['category_id' => $old->id]))->assertSessionHasNoErrors();
        $saved = $transaction->fresh();
        $this->assertSame(['1500', $old->id, 1], [$saved->amount, $saved->category_id, $saved->lock_version]);
    }

    public function test_changing_the_type_without_changing_the_category_is_rejected_and_changes_nothing(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user);
        $transaction = $this->record($user, $account, ['category_id' => $food->id]);
        $before = $this->stored($transaction);

        $this->actingAs($user)
            ->putJson(route('accounts.transactions.update', [$account, $transaction]), $this->changes(['type' => 'income', 'category_id' => $food->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id' => 'Choose an income category, or no category.']);

        $this->assertSame($before, $this->stored($transaction));
    }

    #[DataProvider('unusableCategories')]
    public function test_an_edit_with_an_unusable_category_changes_nothing(string $case, string $message): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $this->record($user, $account);
        $before = $this->stored($transaction);

        $this->actingAs($user)
            ->putJson(route('accounts.transactions.update', [$account, $transaction]), $this->changes(['category_id' => $this->unusableCategory($case, $user)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id' => $message]);

        $this->assertSame($before, $this->stored($transaction));
    }

    public function test_an_edit_sent_twice_is_saved_once_but_a_stale_edit_with_another_category_is_refused(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user);
        $travel = $this->category($user, 'Travel');
        $transaction = $this->record($user, $account);
        $update = route('accounts.transactions.update', [$account, $transaction]);

        $this->actingAs($user);
        $this->put($update, $this->changes(['category_id' => $food->id]))->assertSessionHasNoErrors();
        // The same form again: the stored values match, so nothing to do and no error.
        $this->put($update, $this->changes(['category_id' => $food->id]))->assertSessionHasNoErrors();
        // A form from the same old version that differs only in the category is a stale edit.
        $this->put($update, $this->changes(['category_id' => $travel->id]))->assertSessionHasErrors('lock_version');

        $this->assertSame([$food->id, 1], [$transaction->fresh()->category_id, $transaction->fresh()->lock_version]);
    }

    public function test_an_edit_does_not_trust_a_category_archived_meanwhile_on_another_transaction(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user);
        $first = $this->record($user, $account, ['category_id' => $food->id]);
        $second = $this->record($user, $account);
        Category::query()->whereKey($food->id)->update(['archived_at' => now()]);

        // The archived category is allowed only on the transaction that already has it.
        $this->actingAs($user)
            ->putJson(route('accounts.transactions.update', [$account, $second]), $this->changes(['category_id' => $food->id]))
            ->assertJsonValidationErrors(['category_id' => self::ARCHIVED]);
        $this->put(route('accounts.transactions.update', [$account, $first]), $this->changes(['category_id' => $food->id]))
            ->assertSessionHasNoErrors();

        $this->assertNull($second->fresh()->category_id);
    }

    public function test_the_archived_exception_reads_the_category_saved_when_the_request_was_authorized(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user, 'Food', 'expense', archived: true);
        $transaction = $this->record($user, $account);

        // A body field cannot claim the archived category is the transaction's own.
        $this->app->afterResolving(UpdateTransactionRequest::class, function (UpdateTransactionRequest $request) {
            $this->assertNull($request->ownedTransaction()->category_id);
        });

        $this->actingAs($user)
            ->putJson(route('accounts.transactions.update', [$account, $transaction]), $this->changes([
                'category_id' => $food->id,
                'current_category_id' => $food->id,
            ]))
            ->assertJsonValidationErrors(['category_id' => self::ARCHIVED]);
    }

    // ---- history

    public function test_the_history_shows_each_transactions_category_including_archived_ones(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user);
        $old = $this->category($user, 'Old');
        $this->record($user, $account, ['category_id' => $food->id, 'transaction_date' => '2026-12-03']);
        $this->record($user, $account, ['category_id' => $old->id, 'transaction_date' => '2026-12-02']);
        $this->record($user, $account, ['transaction_date' => '2026-12-01']);
        Category::query()->whereKey($old->id)->update(['archived_at' => now()]);

        $this->actingAs($user)->get(route('accounts.show', $account))->assertInertia(
            fn (Assert $page) => $page->component('accounts/show', false)
                ->where('transactions.data.0.category', 'Food')
                ->where('transactions.data.1.category', 'Old')
                ->where('transactions.data.2.category', null),
        );
    }

    // ---- database

    public function test_the_category_is_never_mass_assigned(): void
    {
        $food = $this->category(User::factory()->create());

        $this->assertNull((new Transaction(['category_id' => $food->id]))->category_id);
    }

    public function test_the_database_refuses_another_users_category_a_missing_one_and_one_of_the_other_type(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user);
        $foreign = $this->category(User::factory()->create(), 'Foreign');

        $this->assertRejectedByDatabase(fn () => $this->record($user, $account, ['category_id' => $foreign->id]));
        $this->assertRejectedByDatabase(fn () => $this->record($user, $account, ['category_id' => $foreign->id + 1000]));
        $this->assertRejectedByDatabase(fn () => $this->record($user, $account, ['type' => 'income', 'category_id' => $food->id]));

        $transaction = $this->record($user, $account, ['category_id' => $food->id]);
        // Changing only the type would orphan the category: the database refuses that too.
        $this->assertRejectedByDatabase(fn () => Transaction::query()->whereKey($transaction->id)->update(['type' => 'income']));

        $this->assertSame([$food->id], Transaction::query()->pluck('category_id')->all());
        $this->assertNull($this->record($user, $account)->fresh()->category_id);
    }

    public function test_a_category_that_classifies_a_transaction_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $food = $this->category($user);
        $unused = $this->category($user, 'Unused');
        $this->record($user, $this->account($user), ['category_id' => $food->id]);

        $this->assertRejectedByDatabase(fn () => $food->delete());
        $this->assertModelExists($food);

        $unused->delete();
        $this->assertModelMissing($unused);
    }

    public function test_deleting_a_user_removes_their_categorized_transactions_and_nothing_of_others(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $ownerCategory = $this->category($owner);
        $ownerTransaction = $this->record($owner, $this->account($owner), ['category_id' => $ownerCategory->id]);
        $otherCategory = $this->category($other);
        $otherTransaction = $this->record($other, $this->account($other), ['category_id' => $otherCategory->id]);

        // One statement cascades to categories and transactions. The category key is checked only after both have run.
        $owner->delete();

        $this->assertModelMissing($ownerCategory);
        $this->assertModelMissing($ownerTransaction);
        $this->assertModelExists($otherCategory);
        $this->assertSame($otherCategory->id, $otherTransaction->fresh()->category_id);
    }

    public function test_postgresql_checks_the_category_key_immediately_with_no_action(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('This assertion requires PostgreSQL constraints.');
        }

        $constraint = DB::selectOne(<<<'SQL'
            SELECT
                CASE WHEN condeferrable THEN 'deferrable' ELSE 'immediate' END AS check_time,
                confdeltype::text AS on_delete,
                confupdtype::text AS on_update,
                confmatchtype::text AS match_type,
                pg_get_constraintdef(oid) AS definition
            FROM pg_constraint
            WHERE conname = 'transactions_category_owner_type_foreign'
            SQL);

        $this->assertNotNull($constraint, 'The category owner and type foreign key must exist.');
        $this->assertSame('immediate', $constraint->check_time);
        // 'a' is NO ACTION; 's' is MATCH SIMPLE, so a NULL category is allowed.
        $this->assertSame('a', $constraint->on_delete);
        $this->assertSame('a', $constraint->on_update);
        $this->assertSame('s', $constraint->match_type);
        $this->assertStringContainsString(
            'FOREIGN KEY (category_id, user_id, type) REFERENCES categories(id, user_id, type)',
            $constraint->definition,
        );
    }
}
