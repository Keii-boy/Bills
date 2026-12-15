<?php

namespace App\Http\Controllers;

use App\Http\Requests\Transactions\DestroyTransactionRequest;
use App\Http\Requests\Transactions\StoreTransactionRequest;
use App\Http\Requests\Transactions\UpdateTransactionRequest;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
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

        // ?category= comes back from Categories > Add (Phase 6.3). Only the user's own active category is used; it also
        // sets the type. Anything else is ignored.
        $categoryId = $request->query('category');
        $categoryId = is_string($categoryId) ? filter_var($categoryId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        $preset = $categoryId === false ? null : $request->user()->categories()->whereNull('archived_at')->find($categoryId);

        return Inertia::render('transactions/create', [
            'account' => ['id' => $ownedAccount->id, 'name' => $ownedAccount->name],
            'preset' => $preset === null ? null : ['type' => $preset->type, 'category_id' => $preset->id],
            'categories' => $this->categoryChoices($request->user()),
            'today' => Transaction::today(),
            'earliest_date' => Transaction::EARLIEST_DATE,
            'links' => [
                'account' => route('accounts.show', $ownedAccount, absolute: false),
                'store' => route('accounts.transactions.store', $ownedAccount, absolute: false),
                ...$this->addCategoryLinks(['return_account' => $ownedAccount->id]),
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
        $key = strtolower($request->validated('idempotency_key'));
        $details = $request->details();
        $requestHash = $this->requestHash(['account_id' => $account->id, ...$details]);

        $outcome = DB::transaction(function () use ($user, $account, $key, $details, $requestHash): string {
            $claimed = DB::table('transaction_submissions')->insertOrIgnore([
                'user_id' => $user->id,
                'idempotency_key' => $key,
                'request_hash' => $requestHash,
                'created_at' => now(),
            ]);

            if ($claimed === 1) {
                // forceFill: category_id is not fillable, and every value here has passed validation and the owner check.
                $transaction = (new Transaction)->forceFill($details);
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

    public function edit(Request $request, string $account, string $transaction): Response
    {
        $ownedAccount = $request->user()->accounts()->findOrFail(Account::idFromRoute($account));
        $ownedTransaction = $ownedAccount->transactions()->findOrFail(Transaction::idFromRoute($transaction));
        $transactionUrl = route('accounts.transactions.update', [$ownedAccount, $ownedTransaction], absolute: false);

        return Inertia::render('transactions/edit', [
            'account' => ['id' => $ownedAccount->id, 'name' => $ownedAccount->name],
            'transaction' => [
                'id' => $ownedTransaction->id,
                'type' => $ownedTransaction->type,
                'amount' => $ownedTransaction->amount,
                'transaction_date' => $ownedTransaction->transaction_date,
                'note' => $ownedTransaction->note,
                'category_id' => $ownedTransaction->category_id,
                'lock_version' => $ownedTransaction->lock_version,
            ],
            'categories' => $this->categoryChoices($request->user(), $ownedTransaction->category_id),
            'today' => Transaction::today(),
            'earliest_date' => Transaction::EARLIEST_DATE,
            'links' => [
                'account' => route('accounts.show', $ownedAccount, absolute: false),
                'edit' => route('accounts.transactions.edit', [$ownedAccount, $ownedTransaction], absolute: false),
                'update' => $transactionUrl,
                'destroy' => $transactionUrl,
                ...$this->addCategoryLinks(['return_account' => $ownedAccount->id, 'return_transaction' => $ownedTransaction->id]),
            ],
        ]);
    }

    /**
     * Saves an edit only if nobody changed the transaction since the form was opened. The version check and the write
     * are one statement, so of two edits made from the same version, exactly one succeeds.
     */
    public function update(UpdateTransactionRequest $request): RedirectResponse
    {
        $account = $request->account();
        $transaction = $request->ownedTransaction();
        $details = $request->details();

        $saved = $this->sameVersion($transaction, $request->lockVersion())->increment('lock_version', 1, $details);

        if ($saved === 0) {
            $current = $transaction->fresh();

            // Deleted after the request found it: nothing was saved, so answer as for any missing transaction.
            abort_if($current === null, 404);

            // The same form sent again after it was saved: the stored values already match, so there is nothing to do.
            if (! $this->hasDetails($current, $details)) {
                throw ValidationException::withMessages([
                    'lock_version' => 'This transaction changed since you opened it. Nothing was saved. Load the latest version to edit it again.',
                ]);
            }
        }

        return to_route('accounts.show', $account);
    }

    /**
     * Deletes the transaction only if it is still the version the user confirmed. Its submission record keeps the key
     * with a NULL link, so replaying the original form cannot record it again.
     */
    public function destroy(DestroyTransactionRequest $request): RedirectResponse
    {
        $account = $request->account();
        $transaction = $request->ownedTransaction();

        $deleted = $this->sameVersion($transaction, $request->lockVersion())->delete();

        if ($deleted === 0 && $transaction->fresh() !== null) {
            throw ValidationException::withMessages([
                'lock_version' => 'This transaction changed since you opened it. Nothing was deleted. Load the latest version and check it first.',
            ]);
        }

        return to_route('accounts.show', $account);
    }

    /**
     * A query for exactly this transaction, of this account and owner, at the given version.
     *
     * @return Builder<Transaction>
     */
    private function sameVersion(Transaction $transaction, int $lockVersion): Builder
    {
        return Transaction::query()
            ->whereKey($transaction->getKey())
            ->where('account_id', $transaction->account_id)
            ->where('user_id', $transaction->user_id)
            ->where('lock_version', $lockVersion);
    }

    /** @param array{type: string, amount: string, transaction_date: string, note: string|null, category_id: int|null} $details */
    private function hasDetails(Transaction $transaction, array $details): bool
    {
        return $transaction->type === $details['type']
            && $transaction->amount === $details['amount']
            && $transaction->transaction_date === $details['transaction_date']
            && $transaction->note === $details['note']
            && $transaction->category_id === $details['category_id'];
    }

    /**
     * The categories a form may offer, by type and in name order: the user's active ones, plus on an edit the
     * transaction's current category if it has been archived since, so the form can keep it.
     *
     * @return array<string, list<array{id: int, name: string, archived: bool}>>
     */
    private function categoryChoices(User $user, ?int $currentCategoryId = null): array
    {
        $categories = $user->categories()
            ->select(['id', 'name', 'type', 'archived_at'])
            ->where(fn (Builder $query) => $query
                ->whereNull('archived_at')
                ->when($currentCategoryId !== null, fn (Builder $query) => $query->orWhere('id', $currentCategoryId)))
            ->orderByRaw('lower(name)')
            ->orderBy('id')
            ->get();

        $choices = array_fill_keys(Category::TYPES, []);

        foreach ($categories as $category) {
            $choices[$category->type][] = ['id' => $category->id, 'name' => $category->name, 'archived' => $category->isArchived()];
        }

        return $choices;
    }

    /**
     * Categories > Add for each type. The return parameters bring the user back to this form after saving (Phase 6.3);
     * the category controller checks them again and builds the address itself.
     *
     * @param  array<string, int>  $returnTo
     * @return array{add_category: array<string, string>}
     */
    private function addCategoryLinks(array $returnTo): array
    {
        $links = [];

        foreach (Category::TYPES as $type) {
            $links[$type] = route('categories.create', ['type' => $type, ...$returnTo], absolute: false);
        }

        return ['add_category' => $links];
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
