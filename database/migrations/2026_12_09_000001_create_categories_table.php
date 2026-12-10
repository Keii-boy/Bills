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
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            // Set once when the category is created. Phase 6.2 relies on it never changing (see the key below).
            $table->string('type', 7);
            // NULL while the category is in use. Archived categories stay for history but are not offered for new entries.
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            // Lets transactions reference a category together with its owner and type (Phase 6.2), so the database itself
            // rejects another user's category or an income category on an expense. The id is already unique.
            $table->unique(['id', 'user_id', 'type'], 'categories_id_owner_type_unique');
        });

        $connection = Schema::getConnection();

        // One name per user and type, ignoring letter case, archived categories included, so a restore never clashes.
        // Both databases support this expression index. Requests check the same rule first, with the database's own lower().
        $connection->statement('CREATE UNIQUE INDEX categories_owner_type_name_unique ON categories (user_id, type, lower(name))');

        if ($connection->getDriverName() === 'pgsql') {
            $connection->statement(<<<'SQL'
                ALTER TABLE categories
                    ADD CONSTRAINT categories_type_check CHECK (type IN ('income', 'expense')),
                    ADD CONSTRAINT categories_name_not_blank CHECK (btrim(name) <> '')
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
