<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per submitted "record transaction" form. The unique (user_id, idempotency_key) pair lets the database
     * itself refuse a second insert of the same form, so a double click, a retry, or two simultaneous requests can
     * create at most one transaction. The row is kept even after its transaction is deleted, so an old request
     * replayed later still cannot create it again.
     */
    public function up(): void
    {
        Schema::create('transaction_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('idempotency_key');
            // HMAC-SHA-256 of the account and the submitted fields, keyed with the app key, to detect one key reused for
            // different details without keeping a guessable fingerprint of a later-deleted transaction.
            $table->char('request_hash', 64);
            $table->foreignId('transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'idempotency_key'], 'transaction_submissions_user_key_unique');
            // PostgreSQL does not index foreign key columns. Without this, every transaction delete scans the table.
            $table->index('transaction_id', 'transaction_submissions_transaction_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_submissions');
    }
};
