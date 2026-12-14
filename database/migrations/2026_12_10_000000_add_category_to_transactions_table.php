<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An optional category for each transaction (Phase 6.2). Existing transactions keep no category.
     *
     * Each step is its own Schema::table call. SQLite (local tests only) adds a foreign key by rebuilding the table, and
     * the rebuild must see the column and index that the earlier steps created.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id')->nullable()->after('account_id');
        });

        Schema::table('transactions', function (Blueprint $table) {
            // Also serves the foreign key check when a user's categories are deleted with the user.
            $table->index(['category_id', 'user_id', 'type'], 'transactions_category_owner_type_index');
        });

        Schema::table('transactions', function (Blueprint $table) {
            // The category must belong to the same user and have the same type as the transaction. A NULL category_id is
            // not checked (MATCH SIMPLE), so a transaction may have no category. NO ACTION: a category that still
            // classifies transactions cannot be deleted. Deleting a user still works: the check runs at the end of the
            // statement, after the user's categories and transactions have both been removed.
            $table->foreign(['category_id', 'user_id', 'type'], 'transactions_category_owner_type_foreign')
                ->references(['id', 'user_id', 'type'])
                ->on('categories');
        });
    }

    /** Rolling back removes every transaction's category. */
    public function down(): void
    {
        // SQLite cannot drop a foreign key by name, only by its columns. Given columns, PostgreSQL would look for Laravel's
        // generated name instead of this one, so it is dropped by name there.
        $foreignKey = Schema::getConnection()->getDriverName() === 'sqlite'
            ? ['category_id', 'user_id', 'type']
            : 'transactions_category_owner_type_foreign';

        Schema::table('transactions', function (Blueprint $table) use ($foreignKey) {
            $table->dropForeign($foreignKey);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_category_owner_type_index');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn('category_id');
        });
    }
};
