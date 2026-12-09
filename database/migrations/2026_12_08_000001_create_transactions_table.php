<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('account_id');
            $table->string('type', 7);
            // Exact whole yen, the same representation as accounts.opening_balance. Never a float.
            $table->decimal('amount', 12, 0);
            // Date only, written as a "Y-m-d" string so SQLite and PostgreSQL store the same value.
            $table->date('transaction_date');
            $table->string('note', 255)->nullable();
            // Optimistic concurrency for edits (Phase 5.5): an update must name the version it read.
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            // History lists one user's transactions by date; balances read one account's transactions.
            $table->index(['user_id', 'transaction_date', 'id'], 'transactions_user_date_index');
            $table->index(['account_id', 'user_id'], 'transactions_account_owner_index');

            // The account must belong to the same user as the transaction, and an account that still has
            // transactions cannot be deleted (NO ACTION). Deleting a user still works: the database runs the NO ACTION
            // check at the end of the statement, after the user's accounts and transactions have both been removed.
            $table->foreign(['account_id', 'user_id'], 'transactions_account_owner_foreign')
                ->references(['id', 'user_id'])
                ->on('accounts');
        });

        $connection = Schema::getConnection();

        if ($connection->getDriverName() === 'pgsql') {
            $connection->statement(<<<'SQL'
                ALTER TABLE transactions
                    ADD CONSTRAINT transactions_type_check CHECK (type IN ('income', 'expense')),
                    ADD CONSTRAINT transactions_amount_range CHECK (amount BETWEEN 1 AND 999999999999),
                    ADD CONSTRAINT transactions_lock_version_check CHECK (lock_version >= 0)
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
