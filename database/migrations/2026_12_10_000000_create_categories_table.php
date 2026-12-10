<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('type', 7);
            $table->boolean('is_archived')->default(false);
            $table->timestamps();

            // A unique (id, user_id) pair lets later tables (transactions, budgets, bills) reference a category
            // together with its owner, so the database itself rejects a row that points at another user's category.
            $table->unique(['id', 'user_id'], 'categories_id_user_id_unique');
            // Category lists and later budget/bill lookups read one user's categories by type.
            $table->index(['user_id', 'type', 'id'], 'categories_user_type_index');
        });

        $connection = Schema::getConnection();

        if ($connection->getDriverName() === 'pgsql') {
            $connection->statement(<<<'SQL'
                ALTER TABLE categories ADD CONSTRAINT categories_type_check CHECK (type IN ('income', 'expense'))
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
