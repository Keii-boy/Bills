<?php

namespace App\Http\Controllers;

use App\Http\Requests\Transactions\StoreTransactionRequest;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class TransactionController extends Controller
{
    public function create(Request $request, string $account): Response
    {
        $ownedAccount = $request->user()->accounts()->findOrFail(Account::idFromRoute($account));

        return Inertia::render('transactions/create', [
            'account' => ['id' => $ownedAccount->id, 'name' => $ownedAccount->name],
            'today' => Transaction::today(),
            'earliest_date' => Transaction::EARLIEST_DATE,
            'links' => [
                'account' => route('accounts.show', $ownedAccount, absolute: false),
                'store' => route('accounts.transactions.store', $ownedAccount, absolute: false),
            ],
        ]);
    }

    /**
     * Records one transaction per submitted form. The submission row and the transaction are written in one database
     * transaction, and the unique (user_id, idempotency_key) index lets only one request claim a key, so a double
     * click, a retried request, or two requests at once create a single transaction.
     */
    public function store(StoreTransactionRequest $request): RedirectResponse
    {
        $user = $request->user();
        $account = $request->account();
        $validated = $request->validated();
        $key = strtolower($validated['idempotency_key']);
        $details = [
            'type' => $validated['type'],
            'amount' => $validated['amount'],
            'transaction_date' => $validated['transaction_date'],
            'note' => $validated['note'] ?? null,
        ];
        $requestHash = $this->requestHash(['account_id' => $account->id, ...$details]);

        $outcome = DB::transaction(function () use ($user, $account, $key, $details, $requestHash): string {
            $claimed = DB::table('transaction_submissions')->insertOrIgnore([
                'user_id' => $user->id,
                'idempotency_key' => $key,
                'request_hash' => $requestHash,
                'created_at' => now(),
            ]);

            if ($claimed === 1) {
                $transaction = new Transaction($details);
                $transaction->user()->associate($user);
                $transaction->account()->associate($account);
                $transaction->save();

                DB::table('transaction_submissions')
                    ->where('user_id', $user->id)
                    ->where('idempotency_key', $key)
                    ->update(['transaction_id' => $transaction->id]);

                return 'created';
            }

            // The key was claimed before. Same details: the first request already recorded it, so record nothing.
            $storedHash = DB::table('transaction_submissions')
                ->where('user_id', $user->id)
                ->where('idempotency_key', $key)
                ->value('request_hash');

            if (! is_string($storedHash)) {
                throw new RuntimeException('A claimed submission key could not be read back.');
            }

            return hash_equals($storedHash, $requestHash) ? 'replayed' : 'conflict';
        });

        if ($outcome === 'conflict') {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This form was already submitted with different details. Check the account before recording it again.',
            ]);
        }

        return to_route('accounts.show', $account);
    }

    /**
     * A keyed hash of the canonical submission. The row outlives a deleted transaction, and a plain SHA-256 of a
     * guessable amount and date could be reversed by anyone holding a copy of the database.
     *
     * @param  array<string, int|string|null>  $submission
     */
    private function requestHash(array $submission): string
    {
        $appKey = config('app.key');

        if (! is_string($appKey) || $appKey === '') {
            throw new RuntimeException('The application key is required to record transactions.');
        }

        return hash_hmac('sha256', json_encode($submission, JSON_THROW_ON_ERROR), 'bills.transaction-submissions|'.$appKey);
    }
}
