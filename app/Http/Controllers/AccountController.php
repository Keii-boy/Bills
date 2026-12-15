<?php

namespace App\Http\Controllers;

use App\Http\Requests\Accounts\StoreAccountRequest;
use App\Models\Account;
use App\Models\Transaction;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    private const HISTORY_PAGE_SIZE = 20;

    public function index(Request $request): Response
    {
        $accounts = $request->user()->accounts()
            ->withActivityTotals()
            ->orderBy('id')
            ->get()
            ->map($this->accountProps(...));

        return Inertia::render('accounts/index', ['accounts' => $accounts]);
    }

    public function create(): Response
    {
        return Inertia::render('accounts/create');
    }

    public function store(StoreAccountRequest $request): RedirectResponse
    {
        $user = $request->user();
        $account = $user->accounts()->create($request->validated());

        // The first account of a user without categories: offer the starter categories once, with a skip (Phase 6.3).
        if ($user->accounts()->count() === 1 && ! $user->categories()->exists()) {
            return to_route('categories.setup', ['account' => $account->id]);
        }

        return to_route('accounts.show', $account);
    }

    public function show(Request $request, string $account): Response|RedirectResponse
    {
        $ownedAccount = $request->user()->accounts()
            ->withActivityTotals()
            ->findOrFail(Account::idFromRoute($account));

        // Newest first. The id breaks ties between transactions on the same date, so every page boundary is exact.
        $history = $ownedAccount->transactions()
            ->select(['id', 'type', 'amount', 'transaction_date', 'note', 'category_id'])
            // The database already guarantees each category has the transaction's owner. The owner filter is a second guard.
            ->with(['category' => fn ($query) => $query->select(['id', 'name'])->where('user_id', $ownedAccount->user_id)])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            // Never pass null: Laravel would then read "cursor" from any request input, including a JSON body, and skip
            // the checks in historyCursor(). An empty string decodes to "no cursor", so only the query string counts.
            ->cursorPaginate(self::HISTORY_PAGE_SIZE, ['*'], 'cursor', $this->historyCursor($request) ?? '');

        // A cursor past either end of the history gives an empty page with no links back. Start again from the newest.
        if ($history->isEmpty() && $request->query('cursor') !== null) {
            return to_route('accounts.show', $ownedAccount);
        }

        $pageUrl = fn (?Cursor $cursor): ?string => $cursor === null
            ? null
            : route('accounts.show', ['account' => $ownedAccount, 'cursor' => $cursor->encode()], absolute: false);

        return Inertia::render('accounts/show', [
            'account' => $this->accountProps($ownedAccount),
            'transactions' => [
                'data' => $history->getCollection()->map(fn (Transaction $transaction): array => [
                    'id' => $transaction->id,
                    'type' => $transaction->type,
                    'amount' => $transaction->amount,
                    'transaction_date' => $transaction->transaction_date,
                    'note' => $transaction->note,
                    'category' => $transaction->category?->name,
                    'edit_url' => route('accounts.transactions.edit', [$ownedAccount, $transaction], absolute: false),
                ])->values()->all(),
                'links' => [
                    'newer' => $pageUrl($history->previousCursor()),
                    'older' => $pageUrl($history->nextCursor()),
                ],
            ],
            'links' => [
                'record_transaction' => route('accounts.transactions.create', $ownedAccount, absolute: false),
            ],
        ]);
    }

    /**
     * Reads the history cursor, or answers 404 if it was not made by this page. Laravel's own decoder can fail with a
     * server error on a hand-made cursor, and PostgreSQL would reject a position that is not a date, so a cursor is
     * accepted only if it holds exactly a real Y-m-d date, a positive id, and a direction.
     */
    private function historyCursor(Request $request): ?Cursor
    {
        $encoded = $request->query('cursor');

        if ($encoded === null) {
            return null;
        }

        $decoded = is_string($encoded) ? base64_decode(strtr($encoded, '-_', '+/'), true) : false;
        $parameters = is_string($decoded) ? json_decode($decoded, true) : null;

        abort_unless(is_array($parameters), 404);

        ksort($parameters);
        abort_unless(array_keys($parameters) === ['_pointsToNextItems', 'id', 'transaction_date'], 404);

        $date = $parameters['transaction_date'];
        $id = $parameters['id'];
        // The shape is checked first: createFromFormat() throws on a NUL byte instead of returning false.
        $parsed = is_string($date) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date) === 1
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $date)
            : false;
        // Year 0000 parses in PHP, but PostgreSQL has no year zero.
        $isDate = $parsed !== false && $parsed->format('Y-m-d') === $date && $date >= '0001-01-01';

        abort_unless($isDate && is_int($id) && $id > 0 && is_bool($parameters['_pointsToNextItems']), 404);

        return new Cursor(['transaction_date' => $date, 'id' => $id], $parameters['_pointsToNextItems']);
    }

    /** @return array{id: int, name: string, opening_balance: string, current_balance: string} */
    private function accountProps(Account $account): array
    {
        return [
            'id' => $account->id,
            'name' => $account->name,
            'opening_balance' => $account->opening_balance,
            'current_balance' => $account->currentBalance(),
        ];
    }
}
