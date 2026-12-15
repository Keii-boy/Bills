<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 7: the dashboard's monthly income, expenses, net and expenses by category. "Today" is 15 December 2026 in
 * Japan unless a test moves the clock. Only synthetic users and records.
 */
class DashboardMonthlyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-12-15 03:00:00');
    }

    private function account(User $user, string $openingBalance = '0'): Account
    {
        return $user->accounts()->create(['name' => 'Cash', 'opening_balance' => $openingBalance]);
    }

    private function record(Account $account, string $type, string $amount, string $date, ?Category $category = null): Transaction
    {
        return Transaction::factory()->for($account->user)->create([
            'account_id' => $account->id,
            'type' => $type,
            'amount' => $amount,
            'transaction_date' => $date,
            'category_id' => $category?->id,
        ]);
    }

    private function category(User $user, string $name, string $type = 'expense', bool $archived = false): Category
    {
        $factory = Category::factory()->for($user);

        return ($archived ? $factory->archived() : $factory)->create(['name' => $name, 'type' => $type]);
    }

    public function test_the_month_counts_only_its_transactions_never_the_opening_balance(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user, '10000');
        $this->record($account, 'income', '2000', '2026-12-03');
        $this->record($account, 'expense', '1200', '2026-12-05');

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->component('dashboard', false)
                ->where('total_balance', '10800')
                ->where('month', [
                    'value' => '2026-12',
                    'label' => 'December 2026',
                    'is_current' => true,
                    'has_transactions' => true,
                    'income' => '2000',
                    'expenses' => '1200',
                    'net' => '800',
                    'expense_categories' => [
                        ['id' => null, 'name' => null, 'archived' => false, 'total' => '1200', 'share_permille' => 1000],
                    ],
                    'links' => ['previous' => '/dashboard?month=2026-11', 'next' => null, 'current' => null],
                ]),
        );
    }

    public function test_a_month_runs_from_its_first_day_up_to_but_not_including_the_next_months_first_day(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $this->record($account, 'expense', '1', '2026-11-30');
        $this->record($account, 'expense', '10', '2026-12-01');
        $this->record($account, 'expense', '100', '2026-12-31');
        $this->record($account, 'expense', '1000', '2027-01-01');
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('month.expenses', '110'));
        $this->get(route('dashboard', ['month' => '2026-11']))->assertInertia(
            fn (Assert $page) => $page->where('month.value', '2026-11')->where('month.expenses', '1')->where('month.is_current', false),
        );
    }

    public function test_the_current_month_follows_the_date_in_japan(): void
    {
        $user = User::factory()->create();
        $this->account($user);
        $this->actingAs($user);

        // 14:59:59 UTC on 30 November is still 30 November in Japan; 15:30 UTC is already 1 December there.
        $this->travelTo('2026-11-30 14:59:59');
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('month.value', '2026-11')->where('month.links.next', null));

        $this->travelTo('2026-11-30 15:30:00');
        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->where('month.value', '2026-12')->where('month.label', 'December 2026'),
        );
    }

    public function test_another_users_transactions_and_categories_never_count(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $account = $this->account($user);
        $otherAccount = $this->account($other);
        $this->record($account, 'expense', '300', '2026-12-02', $this->category($user, 'Food'));
        $this->record($otherAccount, 'expense', '5000', '2026-12-02', $this->category($other, 'Secret'));
        $this->record($otherAccount, 'income', '7000', '2026-12-02');

        $this->actingAs($user)->get(route('dashboard', ['user_id' => $other->id]))->assertInertia(
            fn (Assert $page) => $page
                ->where('month.income', '0')
                ->where('month.expenses', '300')
                ->where('month.net', '-300')
                ->has('month.expense_categories', 1)
                ->where('month.expense_categories.0.name', 'Food'),
        );
    }

    public function test_expenses_by_category_are_largest_first_then_by_name_with_no_category_last(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $food = $this->category($user, 'Food');
        $books = $this->category($user, 'books');
        $transport = $this->category($user, 'Transport');
        $hobby = $this->category($user, 'Old hobby', archived: true);
        $salary = $this->category($user, 'Salary', 'income');

        $this->record($account, 'expense', '1000', '2026-12-02', $food);
        $this->record($account, 'expense', '2000', '2026-12-20', $food);
        $this->record($account, 'expense', '3000', '2026-12-03', $books);
        $this->record($account, 'expense', '3000', '2026-12-04');
        $this->record($account, 'expense', '1000', '2026-12-05', $transport);
        $this->record($account, 'expense', '500', '2026-12-06', $hobby);
        $this->record($account, 'income', '5000', '2026-12-07', $salary);
        // Another month: not counted.
        $this->record($account, 'expense', '9999', '2026-11-07', $transport);

        // Expenses: 10,500. Each share is rounded down to thousandths: 3000 -> 285, 1000 -> 95, 500 -> 47.
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page
                ->where('month.income', '5000')
                ->where('month.expenses', '10500')
                ->where('month.net', '-5500')
                ->where('month.expense_categories', [
                    ['id' => $books->id, 'name' => 'books', 'archived' => false, 'total' => '3000', 'share_permille' => 285],
                    ['id' => $food->id, 'name' => 'Food', 'archived' => false, 'total' => '3000', 'share_permille' => 285],
                    ['id' => null, 'name' => null, 'archived' => false, 'total' => '3000', 'share_permille' => 285],
                    ['id' => $transport->id, 'name' => 'Transport', 'archived' => false, 'total' => '1000', 'share_permille' => 95],
                    ['id' => $hobby->id, 'name' => 'Old hobby', 'archived' => true, 'total' => '500', 'share_permille' => 47],
                ]),
        );
    }

    public function test_monthly_sums_stay_exact_above_the_javascript_safe_integer_limit(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $category = $this->category($user, 'Rent');
        $row = [
            'user_id' => $user->id, 'account_id' => $account->id, 'category_id' => $category->id, 'type' => 'expense',
            'amount' => '999999999999', 'transaction_date' => '2026-12-10', 'note' => null, 'lock_version' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ];

        for ($remaining = 9010; $remaining > 0; $remaining -= 250) {
            DB::table('transactions')->insert(array_fill(0, min($remaining, 250), $row));
        }

        $this->record($account, 'expense', '1', '2026-12-11');

        // 9,010 x ¥999,999,999,999 + ¥1 is past 2^53 (9,007,199,254,740,992).
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page
                ->where('month.expenses', '9009999999990991')
                ->where('month.net', '-9009999999990991')
                ->where('month.expense_categories.0.total', '9009999999990990')
                ->where('month.expense_categories.0.share_permille', 999)
                ->where('month.expense_categories.1.total', '1')
                ->where('month.expense_categories.1.share_permille', 0),
        );
    }

    public function test_a_month_without_transactions_shows_zero_and_no_categories(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user, '5000');
        $this->record($account, 'income', '100', '2026-11-03');

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page
                ->where('total_balance', '5100')
                ->where('month.has_transactions', false)
                ->where('month.income', '0')
                ->where('month.expenses', '0')
                ->where('month.net', '0')
                ->where('month.expense_categories', []),
        );

        // A user with no accounts still gets a well-formed month.
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->where('month.value', '2026-12')->where('month.has_transactions', false),
        );
    }

    public function test_month_links_step_through_months_and_years_and_stop_at_both_ends(): void
    {
        $this->actingAs(User::factory()->create());

        $links = fn (string $month) => $this->get(route('dashboard', ['month' => $month]));

        // Next already leads to the current month, so there is no separate "This month" link.
        $links('2026-11')->assertInertia(fn (Assert $page) => $page->where('month.links', [
            'previous' => '/dashboard?month=2026-10', 'next' => '/dashboard', 'current' => null,
        ]));
        $links('2026-10')->assertInertia(fn (Assert $page) => $page->where('month.links', [
            'previous' => '/dashboard?month=2026-09', 'next' => '/dashboard?month=2026-11', 'current' => '/dashboard',
        ]));
        $links('2026-01')->assertInertia(fn (Assert $page) => $page->where('month.label', 'January 2026')->where('month.links', [
            'previous' => '/dashboard?month=2025-12', 'next' => '/dashboard?month=2026-02', 'current' => '/dashboard',
        ]));
        $links('1900-01')->assertInertia(fn (Assert $page) => $page->where('month.value', '1900-01')->where('month.links', [
            'previous' => null, 'next' => '/dashboard?month=1900-02', 'current' => '/dashboard',
        ]));
        // The current month named explicitly is the same as no month at all.
        $links('2026-12')->assertInertia(fn (Assert $page) => $page->where('month.is_current', true)->where('month.links', [
            'previous' => '/dashboard?month=2026-11', 'next' => null, 'current' => null,
        ]));
    }

    /** Anything that is not exactly a month from 1900-01 to the current month shows the current month, never an error. */
    #[DataProvider('unusableMonths')]
    public function test_an_unusable_month_shows_the_current_month(string $query): void
    {
        $user = User::factory()->create();
        $this->record($this->account($user), 'expense', '700', '2026-11-05');

        $this->actingAs($user)->get('/dashboard?'.$query)->assertOk()->assertInertia(
            fn (Assert $page) => $page->where('month.value', '2026-12')->where('month.is_current', true)->where('month.expenses', '0'),
        );
    }

    /** @return array<string, array{string}> */
    public static function unusableMonths(): array
    {
        $values = [
            'a future month' => '2027-01',
            'before 1900' => '1899-12',
            'month 13' => '2026-13',
            'month 00' => '2026-00',
            'one-digit month' => '2026-1',
            'a full date' => '2026-11-05',
            // Surrounding whitespace and NUL bytes are not listed: Laravel's TrimStrings middleware trims them from query
            // values first, so what remains is checked as usual.
            'a space inside' => '2026 -11',
            'text' => 'november',
            'empty' => '',
            'five-digit year' => '20261-11',
            'non-ASCII digits' => '٢٠٢٦-١١',
            'slash' => '2026/11',
            'a null byte inside' => "2026\0-11",
            'invalid UTF-8' => "2026-11\xC3",
            'a very long value' => '2026-11'.str_repeat('9', 5000),
        ];
        $cases = array_map(fn (string $value) => [http_build_query(['month' => $value])], $values);
        $cases['a list'] = ['month[]=2026-11'];

        return $cases;
    }
}
