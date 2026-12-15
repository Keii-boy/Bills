<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\User;
use App\Support\CalendarMonth;
use App\Support\WholeYen;
use Brick\Math\BigInteger;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $ownedAccounts = $user->accounts()
            ->select(['id', 'name', 'opening_balance'])
            ->withActivityTotals()
            ->orderBy('id')
            ->get();

        $accounts = [];
        $totalBalance = BigInteger::zero();

        foreach ($ownedAccounts as $account) {
            $balance = $account->currentBalance();
            $totalBalance = $totalBalance->plus($balance);

            $accounts[] = [
                'name' => $account->name,
                'current_balance' => $balance,
                'href' => route('accounts.show', $account, absolute: false),
            ];
        }

        // HandleInertiaRequests applies the no-store cache policy and history encryption to every private page.
        return Inertia::render('dashboard', [
            'total_balance' => (string) $totalBalance,
            'accounts' => $accounts,
            'month' => $this->monthlySummary($user, $request->query('month')),
            'links' => [
                'dashboard' => route('dashboard', absolute: false),
                'accounts' => route('accounts.index', absolute: false),
                'create_account' => route('accounts.create', absolute: false),
            ],
        ]);
    }

    /**
     * Income, expenses and net for one month, and the month's expenses by category (Phase 7). Only transaction dates in
     * the month count; opening balances never do. All sums are done by the database and kept as exact whole yen.
     *
     * @return array<string, mixed>
     */
    private function monthlySummary(User $user, mixed $requestedMonth): array
    {
        // Read the clock once, so the month and its links always agree, even at midnight in Japan.
        $current = CalendarMonth::current();
        $month = CalendarMonth::fromQuery($requestedMonth, $current);

        $totals = $this->transactionsIn($user, $month)
            ->groupBy('transactions.type')
            ->selectRaw('transactions.type as type, sum(transactions.amount) as total')
            ->pluck('total', 'type');

        $income = WholeYen::fromSum($totals[Transaction::TYPE_INCOME] ?? null);
        $expenses = WholeYen::fromSum($totals[Transaction::TYPE_EXPENSE] ?? null);
        $previous = $month->previous();

        return [
            'value' => $month->key(),
            'label' => $month->label(),
            'is_current' => $month->equals($current),
            // Every amount is at least ¥1, so a month with transactions never sums to zero on both sides.
            'has_transactions' => ! $income->isZero() || ! $expenses->isZero(),
            'income' => (string) $income,
            'expenses' => (string) $expenses,
            'net' => (string) $income->minus($expenses),
            'expense_categories' => $expenses->isZero() ? [] : $this->expensesByCategory($user, $month),
            'links' => [
                'previous' => $previous === null ? null : $this->monthUrl($previous, $current),
                'next' => $month->equals($current) ? null : $this->monthUrl($month->next(), $current),
                // Not needed when the current month is shown, or when Next already leads to it.
                'current' => $month->equals($current) || $month->next()->equals($current) ? null : $this->monthUrl($current, $current),
            ],
        ];
    }

    /**
     * One row per expense category used in the month, plus one row for expenses without a category. Largest first;
     * equal amounts by name, with "No category" last. share_permille is the row's share of these rows' total in
     * thousandths, rounded down, so the page never divides large amounts in floating point. The rows' own total is used,
     * not the separate expenses figure, so a transaction saved between the two queries can never push a share past
     * 1000.
     *
     * @return list<array{id: int|null, name: string|null, archived: bool, total: string, share_permille: int}>
     */
    private function expensesByCategory(User $user, CalendarMonth $month): array
    {
        $rows = $this->transactionsIn($user, $month)
            // The category must have the same owner as the transaction. The foreign key already guarantees this; the
            // join repeats it so this query alone never shows another user's category name.
            ->leftJoin('categories', fn (JoinClause $join) => $join
                ->on('categories.id', '=', 'transactions.category_id')
                ->on('categories.user_id', '=', 'transactions.user_id'))
            ->where('transactions.type', Transaction::TYPE_EXPENSE)
            ->groupBy('transactions.category_id', 'categories.name', 'categories.archived_at')
            ->select(['transactions.category_id', 'categories.name', 'categories.archived_at'])
            ->selectRaw('sum(transactions.amount) as total')
            ->get();

        $categories = [];
        $rowsTotal = BigInteger::zero();

        foreach ($rows as $row) {
            $total = WholeYen::fromSum($row->total);
            $rowsTotal = $rowsTotal->plus($total);
            $uncategorized = $row->category_id === null;
            $categories[] = [
                'id' => $uncategorized ? null : (int) $row->category_id,
                'name' => $uncategorized ? null : $row->name,
                'archived' => ! $uncategorized && $row->archived_at !== null,
                'total' => $total,
            ];
        }

        foreach ($categories as &$category) {
            $category['share_permille'] = $category['total']->multipliedBy(1000)->quotient($rowsTotal)->toInt();
        }
        unset($category);

        usort($categories, fn (array $a, array $b) => $b['total']->compareTo($a['total'])
            ?: ($a['name'] === null) <=> ($b['name'] === null)
            ?: strcmp(mb_strtolower($a['name'] ?? ''), mb_strtolower($b['name'] ?? ''))
            ?: ($a['id'] ?? 0) <=> ($b['id'] ?? 0));

        return array_map(fn (array $category) => [...$category, 'total' => (string) $category['total']], $categories);
    }

    /** The signed-in user's transactions dated in the month: from its first day up to, not including, the next month's. */
    private function transactionsIn(User $user, CalendarMonth $month): Builder
    {
        return DB::table('transactions')
            ->where('transactions.user_id', $user->id)
            ->where('transactions.transaction_date', '>=', $month->firstDay())
            ->where('transactions.transaction_date', '<', $month->firstDayOfNext());
    }

    /** The current month has the plain dashboard address; other months add ?month=. */
    private function monthUrl(CalendarMonth $month, CalendarMonth $current): string
    {
        return $month->equals($current)
            ? route('dashboard', absolute: false)
            : route('dashboard', ['month' => $month->key()], absolute: false);
    }
}
