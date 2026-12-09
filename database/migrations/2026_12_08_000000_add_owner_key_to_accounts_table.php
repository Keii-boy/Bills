<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A unique (id, user_id) pair lets other tables reference an account together with its owner, so the database
     * itself rejects a row that points at another user's account. The id is already unique, so no row can conflict.
     */
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->unique(['id', 'user_id'], 'accounts_id_user_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropUnique('accounts_id_user_id_unique');
        });
    }
};
