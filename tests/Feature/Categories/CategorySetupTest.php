<?php

namespace Tests\Feature\Categories;

use App\Http\Requests\Categories\SetupCategoriesRequest;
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
 * Phase 6.3: the one-time category setup after the first account, and returning to the transaction form after adding a
 * category. Only synthetic users and records.
 */
class CategorySetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-12-14 03:00:00');
    }

    private function account(User $user, string $name = 'Cash'): Account
    {
        return $user->accounts()->create(['name' => $name, 'opening_balance' => '10000']);
    }

    private function category(User $user, string $name, string $type = 'expense', bool $archived = false): Category
    {
        $factory = Category::factory()->for($user);

        return ($archived ? $factory->archived() : $factory)->create(['name' => $name, 'type' => $type]);
    }

    /** @return list<array{string, string}> each category as [type, name], in id order */
    private function categoriesOf(User $user): array
    {
        return $user->categories()->orderBy('id')->get()->map(fn (Category $category) => [$category->type, $category->name])->all();
    }

    // ---- the prompt after the first account

    public function test_guests_cannot_open_or_send_the_setup_and_nothing_is_created(): void
    {
        $this->get(route('categories.setup'))->assertRedirectToRoute('login');
        $this->post(route('categories.setup.store'), ['suggestions' => ['expense.food']])->assertRedirectToRoute('login');

        $this->assertDatabaseCount('categories', 0);
    }

    public function test_the_first_account_of_a_user_without_categories_leads_to_the_setup_once(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('accounts.store'), ['name' => 'Cash', 'opening_balance' => '1000'])
            ->assertRedirect(route('categories.setup', ['account' => $user->accounts()->sole()->id]));

        // A second account goes to its own page, even though there are still no categories.
        $this->post(route('accounts.store'), ['name' => 'Bank', 'opening_balance' => '0'])
            ->assertRedirectToRoute('accounts.show', $user->accounts()->where('name', 'Bank')->sole());

        $this->assertDatabaseCount('categories', 0);
    }

    public function test_a_first_account_of_a_user_who_already_has_categories_goes_to_its_page(): void
    {
        $user = User::factory()->create();
        $this->category($user, 'Old hobby', archived: true);

        $this->actingAs($user)->post(route('accounts.store'), ['name' => 'Cash', 'opening_balance' => '1000'])
            ->assertRedirectToRoute('accounts.show', $user->accounts()->sole());
    }

    // ---- the setup page

    public function test_the_setup_page_offers_every_suggestion_unticked_and_marks_names_the_user_has(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $this->category($user, 'FOOD');
        $this->category($user, 'salary', 'income', archived: true);
        // Same name, other type: not the expense suggestion.
        $this->category($user, 'Rent', 'income');
        $this->category(User::factory()->create(), 'Transport');

        $this->actingAs($user)->get(route('categories.setup', ['account' => $account->id]))->assertInertia(
            fn (Assert $page) => $page->component('categories/setup', false)
                ->where('suggestions.expense', [
                    ['key' => 'expense.food', 'name' => 'Food', 'added' => true],
                    ['key' => 'expense.transport', 'name' => 'Transport', 'added' => false],
                    ['key' => 'expense.rent', 'name' => 'Rent', 'added' => false],
                    ['key' => 'expense.utilities', 'name' => 'Utilities', 'added' => false],
                    ['key' => 'expense.phone-internet', 'name' => 'Phone & internet', 'added' => false],
                    ['key' => 'expense.shopping', 'name' => 'Shopping', 'added' => false],
                    ['key' => 'expense.health', 'name' => 'Health', 'added' => false],
                    ['key' => 'expense.entertainment', 'name' => 'Entertainment', 'added' => false],
                ])
                ->where('suggestions.income', [
                    ['key' => 'income.salary', 'name' => 'Salary', 'added' => true],
                    ['key' => 'income.part-time-job', 'name' => 'Part-time job', 'added' => false],
                    ['key' => 'income.scholarship', 'name' => 'Scholarship', 'added' => false],
                    ['key' => 'income.allowance', 'name' => 'Allowance', 'added' => false],
                    ['key' => 'income.other', 'name' => 'Other income', 'added' => false],
                ])
                ->where('account', $account->id)
                ->where('links', [
                    'store' => '/categories/setup',
                    'continue' => '/accounts/'.$account->id,
                    'add_own' => '/categories/create',
                ]),
        );
    }

    /** Another user's account, or a malformed value, is ignored: the page continues to the dashboard. */
    #[DataProvider('unusableAccounts')]
    public function test_the_setup_page_ignores_an_account_that_is_not_the_users(string $case): void
    {
        $user = User::factory()->create();
        $own = $this->account($user);
        $query = match ($case) {
            'foreign' => '?account='.$this->account(User::factory()->create())->id,
            'missing' => '?account=999999',
            'text' => '?account=abc',
            'zero' => '?account=0',
            'negative' => '?account=-1',
            'overflow' => '?account=9223372036854775808',
            // The user's own account id, but as a list: still ignored.
            'list' => '?account[]='.$own->id,
            'none' => '',
        };

        $this->actingAs($user)->get('/categories/setup'.$query)->assertOk()->assertInertia(
            fn (Assert $page) => $page->where('account', null)->where('links.continue', '/dashboard'),
        );
    }

    /** @return array<string, array{string}> */
    public static function unusableAccounts(): array
    {
        return array_map(fn (string $case) => [$case], [
            'another user\'s account' => 'foreign',
            'an account that does not exist' => 'missing',
            'text' => 'text',
            'zero' => 'zero',
            'a negative number' => 'negative',
            'beyond the largest id' => 'overflow',
            'a list' => 'list',
            'no account' => 'none',
        ]);
    }

    // ---- saving the setup

    public function test_only_the_ticked_suggestions_are_created_for_the_signed_in_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $account = $this->account($user);

        $this->actingAs($user)
            ->post(route('categories.setup.store'), [
                'suggestions' => ['income.part-time-job', 'expense.food', 'expense.phone-internet'],
                'account' => (string) $account->id,
                'user_id' => $other->id,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/accounts/'.$account->id);

        // Created in the order of the suggestion list, never from names in the request.
        $this->assertSame(
            [['expense', 'Food'], ['expense', 'Phone & internet'], ['income', 'Part-time job']],
            $this->categoriesOf($user),
        );
        $this->assertSame([], $this->categoriesOf($other));
        $this->assertSame(0, $user->categories()->whereNotNull('archived_at')->count());
    }

    public function test_the_page_sends_the_account_as_a_json_number_and_continues_to_it(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);

        $this->actingAs($user)
            ->postJson(route('categories.setup.store'), ['suggestions' => ['expense.food'], 'account' => $account->id])
            ->assertRedirect('/accounts/'.$account->id);

        $this->assertSame([['expense', 'Food']], $this->categoriesOf($user));
    }

    /** The categories are still created; only the next page falls back to the dashboard. */
    #[DataProvider('unusableSetupAccounts')]
    public function test_without_an_own_account_the_setup_continues_to_the_dashboard(string $case): void
    {
        $user = User::factory()->create();
        $own = $this->account($user);
        $account = match ($case) {
            'foreign' => $this->account(User::factory()->create())->id,
            'text' => 'abc',
            'zero' => 0,
            'decimal' => (string) $own->id.'.0',
            'list' => [$own->id],
            'none' => null,
        };

        $this->actingAs($user)
            ->postJson(route('categories.setup.store'), ['suggestions' => ['expense.food'], 'account' => $account])
            ->assertRedirect('/dashboard');

        $this->assertSame([['expense', 'Food']], $this->categoriesOf($user));
    }

    /** @return array<string, array{string}> */
    public static function unusableSetupAccounts(): array
    {
        $cases = ['foreign', 'text', 'zero', 'decimal', 'list', 'none'];

        return array_combine($cases, array_map(fn (string $case) => [$case], $cases));
    }

    public function test_names_the_user_has_in_any_letter_case_or_archived_are_skipped_and_a_repeat_changes_nothing(): void
    {
        $user = User::factory()->create();
        $this->category($user, 'FOOD');
        $this->category($user, 'rent', archived: true);
        $this->actingAs($user);

        foreach ([1, 2] as $attempt) {
            $this->post(route('categories.setup.store'), ['suggestions' => ['expense.food', 'expense.rent', 'expense.health', 'expense.health']])
                ->assertSessionHasNoErrors()
                ->assertRedirect('/dashboard');
        }

        $this->assertSame([['expense', 'FOOD'], ['expense', 'rent'], ['expense', 'Health']], $this->categoriesOf($user));
    }

    public function test_a_name_added_by_another_request_meanwhile_is_skipped_not_an_error(): void
    {
        $user = User::factory()->create();
        $raced = false;

        // While Food is being saved, "transport" appears as if another tab had just added it. The check before the loop
        // did not see it, so the unique index refuses the setup's own Transport, which must simply be skipped.
        Category::creating(function (Category $category) use ($user, &$raced) {
            if (! $raced && $category->name === 'Food') {
                $raced = true;
                DB::table('categories')->insert([
                    'user_id' => $user->id, 'name' => 'transport', 'type' => 'expense', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $this->actingAs($user)
            ->post(route('categories.setup.store'), ['suggestions' => ['expense.food', 'expense.transport', 'expense.rent']])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/dashboard');

        $this->assertTrue($raced);
        $this->assertSame([['expense', 'transport'], ['expense', 'Food'], ['expense', 'Rent']], $this->categoriesOf($user));
    }

    #[DataProvider('invalidSetups')]
    public function test_invalid_setups_are_rejected_and_create_nothing(mixed $suggestions, string $message): void
    {
        $user = User::factory()->create();
        $body = $suggestions === 'MISSING' ? [] : ['suggestions' => $suggestions];

        $this->actingAs($user)
            ->postJson(route('categories.setup.store'), $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['suggestions' => $message]);

        $this->assertDatabaseCount('categories', 0);
    }

    /** @return array<string, array{mixed, string}> */
    public static function invalidSetups(): array
    {
        $unknown = SetupCategoriesRequest::UNKNOWN_MESSAGE;

        return [
            'nothing sent' => ['MISSING', SetupCategoriesRequest::CHOOSE_MESSAGE],
            'nothing ticked' => [[], SetupCategoriesRequest::CHOOSE_MESSAGE],
            'a plain string' => ['expense.food', $unknown],
            'an unknown key' => [['expense.food', 'expense.yachts'], $unknown],
            'a category name instead of a key' => [['Food'], $unknown],
            'a nested list' => [[['expense.food']], $unknown],
            'a number' => [[1], $unknown],
            'a keyed object' => [['first' => 'expense.food'], $unknown],
            'more entries than suggestions' => [array_fill(0, 14, 'expense.food'), $unknown],
        ];
    }

    public function test_the_setup_never_goes_past_one_hundred_categories_of_a_type(): void
    {
        $user = User::factory()->create();
        Category::factory()->for($user)->count(Category::MAX_PER_TYPE - 1)->create();
        $this->actingAs($user);

        $this->postJson(route('categories.setup.store'), ['suggestions' => ['expense.food', 'expense.rent']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('suggestions');
        $this->assertSame(Category::MAX_PER_TYPE - 1, $user->categories()->count());

        // Income is counted separately, and one more expense still fits.
        $this->post(route('categories.setup.store'), ['suggestions' => ['expense.food', 'income.salary']])->assertSessionHasNoErrors();
        $this->assertSame(Category::MAX_PER_TYPE, $user->categories()->where('type', 'expense')->count());
        $this->assertSame(1, $user->categories()->where('type', 'income')->count());

        // At the limit, ticking only names the user already has adds nothing and is not an error.
        $this->post(route('categories.setup.store'), ['suggestions' => ['expense.food']])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/dashboard');
        $this->assertSame(Category::MAX_PER_TYPE, $user->categories()->where('type', 'expense')->count());
    }

    // ---- returning to the transaction form

    public function test_adding_a_category_from_the_record_form_returns_there_with_it_chosen(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $this->actingAs($user);

        $this->get(route('categories.create', ['type' => 'income', 'return_account' => $account->id]))->assertInertia(
            fn (Assert $page) => $page->component('categories/create', false)
                ->where('type', 'income')
                ->where('return_to', ['account' => $account->id, 'transaction' => null, 'url' => '/accounts/'.$account->id.'/transactions/create']),
        );

        $response = $this->post(route('categories.store'), [
            'type' => 'income', 'name' => 'Tutoring', 'return_account' => $account->id, 'return_transaction' => '',
        ]);
        $tutoring = $user->categories()->sole();
        $response->assertRedirect('/accounts/'.$account->id.'/transactions/create?category='.$tutoring->id);

        $this->get('/accounts/'.$account->id.'/transactions/create?category='.$tutoring->id)->assertInertia(
            fn (Assert $page) => $page->component('transactions/create', false)
                ->where('preset', ['type' => 'income', 'category_id' => $tutoring->id])
                ->where('categories.income.0.id', $tutoring->id),
        );
    }

    public function test_adding_a_category_from_the_edit_form_returns_there_without_changing_the_choice(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $transaction = Transaction::factory()->for($user)->create(['account_id' => $account->id]);
        $edit = '/accounts/'.$account->id.'/transactions/'.$transaction->id.'/edit';
        $this->actingAs($user);

        $this->get(route('categories.create', ['return_account' => $account->id, 'return_transaction' => $transaction->id]))->assertInertia(
            fn (Assert $page) => $page->where('return_to', ['account' => $account->id, 'transaction' => $transaction->id, 'url' => $edit]),
        );

        $this->post(route('categories.store'), [
            'type' => 'expense', 'name' => 'Books', 'return_account' => $account->id, 'return_transaction' => (string) $transaction->id,
        ])->assertRedirect($edit);

        $this->assertNull($transaction->fresh()->category_id);
    }

    /** Never someone else's page, never a URL from the request: anything not the user's own goes to the list. */
    #[DataProvider('unusableReturns')]
    public function test_a_return_that_is_not_the_users_own_form_goes_to_the_category_list(string $case): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $otherAccount = $this->account($user, 'Bank');
        $stranger = User::factory()->create();
        $strangerAccount = $this->account($stranger);
        [$returnAccount, $returnTransaction] = match ($case) {
            'foreign account' => [$strangerAccount->id, null],
            'foreign transaction' => [$strangerAccount->id, Transaction::factory()->for($stranger)->create(['account_id' => $strangerAccount->id])->id],
            'transaction of another own account' => [$account->id, Transaction::factory()->for($user)->create(['account_id' => $otherAccount->id])->id],
            'missing transaction' => [$account->id, 999999],
            'malformed account' => ['abc', null],
            'malformed transaction' => [$account->id, '1.5'],
            'a URL' => ['//evil.example/phish', null],
            'a list' => [[$account->id], null],
        };
        $this->actingAs($user);

        $this->get('/categories/create?'.http_build_query(['return_account' => $returnAccount, 'return_transaction' => $returnTransaction]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('return_to', null));

        $this->post(route('categories.store'), [
            'type' => 'expense', 'name' => 'Books', 'return_account' => $returnAccount, 'return_transaction' => $returnTransaction,
        ])->assertRedirectToRoute('categories.index');

        $this->assertSame([['expense', 'Books']], $this->categoriesOf($user));
        $this->assertSame([], $this->categoriesOf($stranger));
    }

    /** @return array<string, array{string}> */
    public static function unusableReturns(): array
    {
        $cases = ['foreign account', 'foreign transaction', 'transaction of another own account', 'missing transaction', 'malformed account', 'malformed transaction', 'a URL', 'a list'];

        return array_combine($cases, array_map(fn (string $case) => [$case], $cases));
    }

    public function test_a_refused_name_keeps_the_user_on_the_form_with_the_return_intact(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $this->category($user, 'Books');
        $create = route('categories.create', ['type' => 'expense', 'return_account' => $account->id]);

        $this->actingAs($user)->from($create)
            ->post(route('categories.store'), ['type' => 'expense', 'name' => 'books', 'return_account' => $account->id])
            ->assertRedirect($create)
            ->assertSessionHasErrors('name');

        $this->assertSame(1, $user->categories()->count());
    }

    /** ?category= on the record form is used only for the user's own active category. */
    #[DataProvider('unusablePresets')]
    public function test_the_record_form_ignores_a_category_that_is_not_the_users_own_active_one(string $case): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $query = match ($case) {
            'archived' => (string) $this->category($user, 'Old', archived: true)->id,
            'foreign' => (string) $this->category(User::factory()->create(), 'Foreign')->id,
            'missing' => '999999',
            'text' => 'abc',
            'zero' => '0',
            'overflow' => '9223372036854775808',
        };

        $this->actingAs($user)->get('/accounts/'.$account->id.'/transactions/create?category='.$query)->assertInertia(
            fn (Assert $page) => $page->where('preset', null),
        );
    }

    public function test_the_record_form_has_no_preset_without_a_usable_category_query(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $live = $this->category($user, 'Live');
        $this->actingAs($user);

        // Without ?category=, and with the user's own active category sent as a list.
        foreach (['', '?category[]='.$live->id] as $query) {
            $this->get('/accounts/'.$account->id.'/transactions/create'.$query)->assertInertia(
                fn (Assert $page) => $page->where('preset', null),
            );
        }

        // The same id as a plain value is used, so the cases above are refused for their shape alone.
        $this->get('/accounts/'.$account->id.'/transactions/create?category='.$live->id)->assertInertia(
            fn (Assert $page) => $page->where('preset', ['type' => 'expense', 'category_id' => $live->id]),
        );
    }

    /** @return array<string, array{string}> */
    public static function unusablePresets(): array
    {
        $cases = ['archived', 'foreign', 'missing', 'text', 'zero', 'overflow'];

        return array_combine($cases, array_map(fn (string $case) => [$case], $cases));
    }
}
