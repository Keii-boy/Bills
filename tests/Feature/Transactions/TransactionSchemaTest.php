<?php

namespace Tests\Feature\Transactions;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TransactionSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function account(User $user, string $name = 'Cash'): Account
    {
        return $user->accounts()->create(['name' => $name, 'opening_balance' => '10000']);
    }

    /** @param array<string, mixed> $attributes */
    private function record(User $user, Account $account, array $attributes = []): Transaction
    {
        $transaction = $user->transactions()->make([
            'type' => Transaction::TYPE_EXPENSE,
            'amount' => '1200',
            'transaction_date' => '2026-12-01',
            ...$attributes,
        ]);
        $transaction->account_id = $account->getKey();
        $transaction->save();

        return $transaction;
    }

    private function requirePostgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('This assertion requires PostgreSQL constraints.');
        }
    }

    public function test_a_transaction_round_trips_exact_whole_yen_amounts(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);

        foreach (['1', '1200', '999999999999'] as $amount) {
            $saved = $this->record($user, $account, ['amount' => $amount])->fresh();

            $this->assertSame($amount, $saved->amount);
        }

        $saved = $this->record($user, $account, ['type' => Transaction::TYPE_INCOME, 'note' => 'Synthetic salary'])->fresh();
        $this->assertSame(Transaction::TYPE_INCOME, $saved->type);
        $this->assertSame(0, $saved->lock_version);
        $this->assertSame('Synthetic salary', $saved->note);
        $this->assertTrue($saved->account->is($account));
        $this->assertTrue($saved->user->is($user));
        $this->assertSame(4, $account->transactions()->count());
        $this->assertSame(4, $user->transactions()->count());
    }

    public function test_the_transaction_date_is_stored_and_read_as_the_same_date_only_string_on_every_database(): void
    {
        $user = User::factory()->create();
        $transaction = $this->record($user, $this->account($user), ['transaction_date' => '2026-12-01']);

        // Raw column value, so a cast cannot hide a stored time such as "2026-12-01 00:00:00".
        $this->assertSame('2026-12-01', DB::table('transactions')->where('id', $transaction->id)->value('transaction_date'));
        $this->assertSame('2026-12-01', $transaction->fresh()->transaction_date);
        $this->assertSame(1, $user->transactions()->where('transaction_date', '2026-12-01')->count());
    }

    public function test_ownership_and_concurrency_columns_are_never_mass_assigned(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner);
        $other = User::factory()->create();

        $transaction = (new Transaction)->fill([
            'user_id' => $other->getKey(),
            'account_id' => $account->getKey(),
            'lock_version' => 7,
            'amount' => '1',
        ]);

        $this->assertNull($transaction->user_id);
        $this->assertNull($transaction->account_id);
        $this->assertSame(0, $transaction->lock_version);
        $this->assertSame('1', $transaction->amount);
    }

    public function test_a_transaction_cannot_reference_another_users_account(): void
    {
        $owner = User::factory()->create();
        $otherAccount = $this->account(User::factory()->create(), 'Not yours');

        $this->expectException(QueryException::class);

        $this->record($owner, $otherAccount);
    }

    public function test_a_transaction_cannot_reference_a_missing_account(): void
    {
        $owner = User::factory()->create();
        $account = $this->account($owner);
        $account->delete();

        $this->expectException(QueryException::class);

        $this->record($owner, $account);
    }

    public function test_a_transaction_requires_an_account(): void
    {
        $user = User::factory()->create();
        $transaction = $user->transactions()->make(['type' => Transaction::TYPE_EXPENSE, 'amount' => '1', 'transaction_date' => '2026-12-01']);

        $this->expectException(QueryException::class);

        $transaction->save();
    }

    public function test_an_account_with_transactions_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $this->record($user, $account);

        try {
            // A nested transaction is a savepoint, so after the rejection PostgreSQL can still run the check below.
            DB::transaction(fn () => $account->delete());
            $this->fail('An account that still has transactions must not be deletable.');
        } catch (QueryException) {
            // Rejected at the statement itself, so later code can catch it where the delete happens.
        }

        $this->assertModelExists($account);
    }

    public function test_an_account_without_transactions_can_still_be_deleted(): void
    {
        $user = User::factory()->create();
        $empty = $this->account($user, 'Empty');
        $this->record($user, $this->account($user, 'Used'));

        $empty->delete();

        $this->assertModelMissing($empty);
    }

    public function test_deleting_a_user_removes_only_their_accounts_and_transactions(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $ownerAccounts = [$this->account($owner, 'Cash'), $this->account($owner, 'Bank')];
        $otherAccount = $this->account($other);
        $ownerTransactions = [$this->record($owner, $ownerAccounts[0]), $this->record($owner, $ownerAccounts[1], ['type' => Transaction::TYPE_INCOME])];
        $otherTransaction = $this->record($other, $otherAccount);

        // One statement cascades to both tables. The owner key is checked only after both cascades have run.
        $owner->delete();

        foreach ([...$ownerAccounts, ...$ownerTransactions] as $model) {
            $this->assertModelMissing($model);
        }
        $this->assertModelExists($otherAccount);
        $this->assertModelExists($otherTransaction);
    }

    public function test_the_factory_builds_a_transaction_on_an_account_of_the_same_user(): void
    {
        $transaction = Transaction::factory()->income()->create();

        $this->assertSame($transaction->user_id, $transaction->account->user_id);
        $this->assertSame(Transaction::TYPE_INCOME, $transaction->type);
    }

    public function test_postgresql_checks_the_account_owner_key_immediately_and_blocks_account_deletion(): void
    {
        $this->requirePostgres();

        // Text results avoid depending on how the PDO driver maps PostgreSQL booleans and "char".
        $constraint = DB::selectOne(<<<'SQL'
            SELECT
                CASE WHEN condeferrable THEN 'deferrable' ELSE 'immediate' END AS check_time,
                confdeltype::text AS on_delete,
                pg_get_constraintdef(oid) AS definition
            FROM pg_constraint
            WHERE conname = 'transactions_account_owner_foreign'
            SQL);

        $this->assertNotNull($constraint, 'The account owner foreign key must exist.');
        $this->assertSame('immediate', $constraint->check_time);
        // 'a' is NO ACTION: an account that still has transactions cannot be deleted.
        $this->assertSame('a', $constraint->on_delete);
        $this->assertStringContainsString('FOREIGN KEY (account_id, user_id) REFERENCES accounts(id, user_id)', $constraint->definition);
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('invalidRows')]
    public function test_postgresql_rejects_invalid_transaction_rows(array $attributes, string $sqlState, string $reason): void
    {
        $this->requirePostgres();

        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = $user->transactions()->make([
            'type' => Transaction::TYPE_EXPENSE,
            'amount' => '1200',
            'transaction_date' => '2026-12-01',
        ]);
        $transaction->forceFill(['account_id' => $account->getKey(), ...$attributes]);

        try {
            $transaction->save();
            $this->fail('The row must be rejected.');
        } catch (QueryException $exception) {
            // The exact rule that rejected the row, so a test cannot pass because of some other error.
            $this->assertSame($sqlState, (string) $exception->getCode());
            $this->assertStringContainsString($reason, $exception->getMessage());
        }
    }

    public static function invalidRows(): array
    {
        return [
            'zero amount' => [['amount' => '0'], '23514', 'transactions_amount_range'],
            'negative amount' => [['amount' => '-1'], '23514', 'transactions_amount_range'],
            // PostgreSQL sorts NaN above every number, so the range check rejects it.
            'amount not a number' => [['amount' => 'NaN'], '23514', 'transactions_amount_range'],
            // Thirteen digits do not fit numeric(12,0): the column type itself rejects it before any check.
            'amount wider than twelve digits' => [['amount' => '1000000000000'], '22003', 'numeric field overflow'],
            // Fits varchar(7), so only the type check can reject it.
            'unknown type' => [['type' => 'refund'], '23514', 'transactions_type_check'],
            'negative lock version' => [['lock_version' => -1], '23514', 'transactions_lock_version_check'],
        ];
    }
}
