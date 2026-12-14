<?php

namespace Tests\Feature\Categories;

use App\Http\Requests\Categories\StoreCategoryRequest;
use App\Http\Requests\Categories\UpdateCategoryRequest;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CategoryRoutesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function category(User $user, string $name, string $type = 'expense', bool $archived = false): Category
    {
        $factory = Category::factory()->for($user)->state(['name' => $name, 'type' => $type]);

        return ($archived ? $factory->archived() : $factory)->create();
    }

    public function test_guests_are_redirected_and_nothing_changes(): void
    {
        $category = $this->category(User::factory()->create(), 'Food');

        $this->get(route('categories.index'))->assertRedirectToRoute('login');
        $this->get(route('categories.create'))->assertRedirectToRoute('login');
        $this->post(route('categories.store'), ['type' => 'expense', 'name' => 'Rent'])->assertRedirectToRoute('login');
        $this->get(route('categories.edit', $category))->assertRedirectToRoute('login');
        $this->put(route('categories.update', $category), ['name' => 'Groceries'])->assertRedirectToRoute('login');
        $this->patch(route('categories.archive', $category))->assertRedirectToRoute('login');

        $this->assertSame(['Food'], Category::query()->pluck('name')->all());
        $this->assertNull($category->fresh()->archived_at);
    }

    public function test_the_index_lists_only_this_users_categories_in_name_order(): void
    {
        $user = User::factory()->create();
        $rent = $this->category($user, 'rent');
        $food = $this->category($user, 'Food');
        $salary = $this->category($user, 'Salary', 'income');
        $old = $this->category($user, 'Old hobby', archived: true);
        $this->category(User::factory()->create(), 'Private');

        $row = fn (Category $category, bool $archived = false) => [
            'id' => $category->id,
            'name' => $category->name,
            'type' => $category->type,
            'archived' => $archived,
            'edit_url' => '/categories/'.$category->id.'/edit',
            'archive_url' => '/categories/'.$category->id.'/archive',
            'restore_url' => '/categories/'.$category->id.'/restore',
        ];

        $this->actingAs($user)->get(route('categories.index'))->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('categories/index', false)
                ->where('categories', [$row($food), $row($old, true), $row($rent), $row($salary)])
                ->where('create_urls', ['expense' => '/categories/create?type=expense', 'income' => '/categories/create?type=income']),
        );
    }

    public function test_the_index_is_empty_for_a_new_user(): void
    {
        $this->actingAs(User::factory()->create())->get(route('categories.index'))->assertInertia(
            fn (Assert $page) => $page->component('categories/index', false)->where('categories', []),
        );
    }

    public function test_the_create_page_preselects_only_a_known_type(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['income' => 'income', 'expense' => 'expense', 'refund' => 'expense', '' => 'expense'] as $query => $expected) {
            $this->get(route('categories.create', ['type' => $query]))->assertInertia(
                fn (Assert $page) => $page->component('categories/create', false)->where('type', $expected)->where('max_length', 50),
            );
        }

        $this->get('/categories/create?type[]=income')->assertInertia(fn (Assert $page) => $page->where('type', 'expense'));
    }

    public function test_a_category_is_created_for_the_signed_in_user_only(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($user)->post(route('categories.store'), [
            'type' => 'income',
            'name' => '  Side job  ',
            'user_id' => (string) $otherUser->id,
            'archived_at' => '2026-12-01 00:00:00',
            'id' => '999',
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('categories.index');

        $category = Category::query()->sole();
        $this->assertSame('Side job', $category->name);
        $this->assertSame('income', $category->type);
        $this->assertSame($user->id, $category->user_id);
        $this->assertNull($category->archived_at);
        $this->assertNotSame(999, $category->id);
    }

    public function test_names_in_any_script_up_to_fifty_characters_are_accepted(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        // 50 CJK characters; Burmese with combining marks; an emoji family joined by U+200D; punctuation and accents.
        // Also Persian with a zero-width non-joiner, and an emoji newer than PHP's Unicode tables. Since Phase 6.2: an emoji
        // with a variation selector, the flag of England (a tag sequence), Khmer, and a blank Braille pattern between letters.
        $names = [
            str_repeat('食', 50),
            'ဈေးဝယ်',
            "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467} Family",
            'Rent & bills',
            'Café',
            "\u{06A9}\u{062A}\u{0627}\u{0628}\u{200C}\u{0647}\u{0627}",
            "\u{1FAEA}",
            "\u{2764}\u{FE0F} Gifts",
            "\u{1F3F4}\u{E0067}\u{E0062}\u{E0065}\u{E006E}\u{E0067}\u{E007F} Trips",
            'ខ្មែរ',
            "a\u{2800}b",
        ];

        foreach ($names as $name) {
            $this->post(route('categories.store'), ['type' => 'expense', 'name' => $name])->assertSessionHasNoErrors();
        }

        $this->assertSame($names, $user->categories()->orderBy('id')->pluck('name')->all());
    }

    #[DataProvider('invalidCategories')]
    public function test_invalid_categories_are_rejected(array $input, string $field): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('categories.store'), [...['type' => 'expense', 'name' => 'Food'], ...$input])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertSame(0, Category::query()->count());
    }

    public static function invalidCategories(): array
    {
        return [
            'missing name' => [['name' => null], 'name'],
            'blank name' => [['name' => '   '], 'name'],
            'name of 51 characters' => [['name' => str_repeat('a', 51)], 'name'],
            'name with a tab' => [['name' => "Food\tLunch"], 'name'],
            'name with a line break' => [['name' => "Food\nLunch"], 'name'],
            'name with a NUL byte' => [['name' => "Fo\0od"], 'name'],
            'name with a line separator' => [['name' => "Food\u{2028}Lunch"], 'name'],
            'name with a paragraph separator' => [['name' => "Food\u{2029}Lunch"], 'name'],
            'name with a C1 line break' => [['name' => "Food\u{0085}Lunch"], 'name'],
            'name with a bidi override' => [['name' => "\u{202E}dooF"], 'name'],
            'name with a bidi isolate' => [['name' => "Fo\u{2066}od"], 'name'],
            'name of a private-use character' => [['name' => "\u{E000}"], 'name'],
            'name of a zero-width joiner only' => [['name' => "\u{200D}"], 'name'],
            'name of a Hangul filler only' => [['name' => "\u{3164}"], 'name'],
            'name of a blank Braille pattern only' => [['name' => "\u{2800}"], 'name'],
            'name with a zero-width space inside' => [['name' => "Fo\u{200B}od"], 'name'],
            'name with a byte order mark inside' => [['name' => "Fo\u{FEFF}od"], 'name'],
            'name with a left-to-right mark inside' => [['name' => "Fo\u{200E}od"], 'name'],
            // Since Phase 6.2: every other invisible format character, filler and reserved code point.
            'name with a soft hyphen inside' => [['name' => "Fo\u{00AD}od"], 'name'],
            'name with a combining grapheme joiner' => [['name' => "Fo\u{034F}od"], 'name'],
            'name with a Hangul filler between letters' => [['name' => "Fo\u{3164}od"], 'name'],
            'name with a halfwidth Hangul filler inside' => [['name' => "Fo\u{FFA0}od"], 'name'],
            'name with a Khmer inherent vowel' => [['name' => "Fo\u{17B4}od"], 'name'],
            'name with a deprecated format character' => [['name' => "Fo\u{206A}od"], 'name'],
            'name with an interlinear annotation anchor' => [['name' => "Fo\u{FFF9}od"], 'name'],
            'name with an Arabic number sign' => [['name' => "\u{0600}12"], 'name'],
            'name with a musical format character' => [['name' => "Fo\u{1D173}od"], 'name'],
            'name with an unassigned invisible code point' => [['name' => "Fo\u{2065}od"], 'name'],
            'name with a reserved specials code point' => [['name' => "Food\u{FFF0}"], 'name'],
            'name with a stray tag character' => [['name' => "Food\u{E0067}"], 'name'],
            'name with an unfinished flag tag sequence' => [['name' => "\u{1F3F4}\u{E0067}\u{E0062}"], 'name'],
            'name with a tag sequence that is not a supported flag' => [['name' => "\u{1F3F4}\u{E0075}\u{E0073}\u{E0063}\u{E0061}\u{E007F}"], 'name'],
            'name with a language tag' => [['name' => "Food\u{E0001}"], 'name'],
            'name with a reserved tag-block code point' => [['name' => "Food\u{E0FFF}"], 'name'],
            'name with a noncharacter' => [['name' => "Fo\u{FDD0}od"], 'name'],
            'name with a plane-end noncharacter' => [['name' => "Food\u{10FFFF}"], 'name'],
            'name of joiners only' => [['name' => "\u{200C}\u{200D}"], 'name'],
            'name as a list' => [['name' => ['Food']], 'name'],
            'name as a number' => [['name' => 42], 'name'],
            'unknown type' => [['type' => 'refund'], 'type'],
            'missing type' => [['type' => null], 'type'],
            'type as a list' => [['type' => ['expense']], 'type'],
        ];
    }

    /**
     * Laravel's TrimStrings middleware strips some invisible characters from both ends before validation, so at the end
     * of a name they are either removed or refused, and never stored.
     */
    public function test_invisible_characters_at_the_end_of_a_name_are_never_stored(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (["\u{034F}", "\u{3164}", "\u{FFA0}", "\u{17B4}", "\u{1D173}", "\u{00AD}", "\u{2065}"] as $index => $invisible) {
            $name = 'Food'.$index;
            $response = $this->postJson(route('categories.store'), ['type' => 'expense', 'name' => $name.$invisible]);

            if ($response->status() === 422) {
                $response->assertJsonValidationErrors('name');
            } else {
                $response->assertRedirect();
                $this->assertSame($name, $user->categories()->latest('id')->value('name'));
            }
        }

        foreach ($user->categories()->pluck('name') as $stored) {
            $this->assertMatchesRegularExpression('/\A[A-Za-z0-9]+\z/', $stored);
        }
    }

    public function test_a_name_with_invalid_utf8_is_rejected(): void
    {
        // A form post, because JSON cannot carry invalid UTF-8.
        $this->actingAs(User::factory()->create())
            ->post(route('categories.store'), ['type' => 'expense', 'name' => "Caf\xC3\x28"])
            ->assertSessionHasErrors('name');

        $this->assertSame(0, Category::query()->count());
    }

    public function test_names_are_unique_per_user_and_type_ignoring_case_and_including_archived(): void
    {
        $user = User::factory()->create();
        $this->category($user, 'Food');
        $this->category($user, 'Hobby', archived: true);
        $this->category(User::factory()->create(), 'Gifts');
        $this->actingAs($user);

        foreach (['food', 'FOOD', ' Food ', 'hobby'] as $taken) {
            $this->post(route('categories.store'), ['type' => 'expense', 'name' => $taken])
                ->assertSessionHasErrors(['name' => StoreCategoryRequest::nameTakenMessage('expense')]);
        }

        // The same name of the other type, and a name another user has, are both free.
        $this->post(route('categories.store'), ['type' => 'income', 'name' => 'Food'])->assertSessionHasNoErrors();
        $this->post(route('categories.store'), ['type' => 'expense', 'name' => 'Gifts'])->assertSessionHasNoErrors();

        $this->assertSame(4, $user->categories()->count());
    }

    public function test_a_name_taken_between_the_check_and_the_insert_is_a_validation_error_not_a_server_error(): void
    {
        $user = User::factory()->create();

        // Another tab inserts the same name after this request has passed validation.
        $this->app->afterResolving(StoreCategoryRequest::class, function (StoreCategoryRequest $request) use ($user) {
            // Throws unless validation has already run, so the order is proven, not assumed.
            $this->assertSame('Food', $request->validated('name'));
            $this->category($user, 'FOOD');
        });
        // Proves the controller really tried the insert, so the error below comes from the unique index.
        $attempted = false;
        Category::creating(function (Category $category) use (&$attempted) {
            $attempted = $attempted || $category->name === 'Food';
        });

        $this->actingAs($user)
            ->from(route('categories.create'))
            ->post(route('categories.store'), ['type' => 'expense', 'name' => 'Food'])
            ->assertRedirectToRoute('categories.create')
            ->assertSessionHasErrors(['name' => StoreCategoryRequest::nameTakenMessage('expense')]);

        $this->assertTrue($attempted);
        $this->assertSame(['FOOD'], $user->categories()->pluck('name')->all());
    }

    public function test_a_name_taken_between_the_check_and_a_rename_is_a_validation_error_not_a_server_error(): void
    {
        $user = User::factory()->create();
        $groceries = $this->category($user, 'Groceries');
        $rent = $this->category($user, 'Rent');

        // Another tab renames Rent to FOOD after this request has passed validation.
        $this->app->afterResolving(UpdateCategoryRequest::class, function (UpdateCategoryRequest $request) use ($rent) {
            $this->assertSame('Food', $request->validated('name'));
            DB::table('categories')->where('id', $rent->id)->update(['name' => 'FOOD']);
        });
        $attempted = false;
        Category::updating(function (Category $category) use (&$attempted, $groceries) {
            $attempted = $attempted || $category->is($groceries);
        });

        $this->actingAs($user)
            ->from(route('categories.edit', $groceries))
            ->put(route('categories.update', $groceries), ['name' => 'Food'])
            ->assertRedirectToRoute('categories.edit', $groceries)
            ->assertSessionHasErrors(['name' => StoreCategoryRequest::nameTakenMessage('expense')]);

        $this->assertTrue($attempted);
        $this->assertSame('Groceries', $groceries->fresh()->name);
        $this->assertSame('FOOD', $rent->fresh()->name);
    }

    public function test_each_type_is_limited_to_one_hundred_categories_including_archived(): void
    {
        $user = User::factory()->create();
        Category::factory()->for($user)->count(99)->create();
        $this->category($user, 'Archived one', archived: true);
        $this->actingAs($user);

        $this->post(route('categories.store'), ['type' => 'expense', 'name' => 'One too many'])->assertSessionHasErrors('name');
        $this->assertSame(100, $user->categories()->where('type', 'expense')->count());

        $this->post(route('categories.store'), ['type' => 'income', 'name' => 'Salary'])->assertSessionHasNoErrors();
    }

    public function test_the_edit_page_shows_the_category(): void
    {
        $user = User::factory()->create();
        $category = $this->category($user, 'Salary', 'income', archived: true);

        $this->actingAs($user)->get(route('categories.edit', $category))->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('categories/edit', false)
                ->where('category', ['id' => $category->id, 'name' => 'Salary', 'type' => 'income', 'archived' => true])
                ->where('max_length', 50)
                ->where('update_url', '/categories/'.$category->id),
        );
    }

    public function test_renaming_changes_only_the_name(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $category = $this->category($user, 'food');

        $this->actingAs($user)->put(route('categories.update', $category), [
            'name' => 'Food',
            'type' => 'income',
            'user_id' => (string) $otherUser->id,
            'archived_at' => '2026-12-01 00:00:00',
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('categories.index');

        $fresh = $category->fresh();
        $this->assertSame('Food', $fresh->name);
        $this->assertSame('expense', $fresh->type);
        $this->assertSame($user->id, $fresh->user_id);
        $this->assertNull($fresh->archived_at);
    }

    public function test_renaming_to_a_name_taken_by_another_category_of_the_same_type_is_refused(): void
    {
        $user = User::factory()->create();
        $category = $this->category($user, 'Food');
        $this->category($user, 'Rent', archived: true);
        $this->category($user, 'Salary', 'income');
        $this->actingAs($user);

        $this->put(route('categories.update', $category), ['name' => 'RENT'])
            ->assertSessionHasErrors(['name' => StoreCategoryRequest::nameTakenMessage('expense')]);
        $this->assertSame('Food', $category->fresh()->name);

        $this->put(route('categories.update', $category), ['name' => 'Salary'])->assertSessionHasNoErrors();
        $this->assertSame('Salary', $category->fresh()->name);
    }

    public function test_an_invalid_rename_changes_nothing(): void
    {
        $user = User::factory()->create();
        $category = $this->category($user, 'Food');

        foreach (['', str_repeat('a', 51), "Fo\0od", ['Food']] as $name) {
            $this->actingAs($user)
                ->putJson(route('categories.update', $category), ['name' => $name])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('name');
        }

        $this->assertSame('Food', $category->fresh()->name);
    }

    public function test_archive_and_restore_are_idempotent(): void
    {
        $user = User::factory()->create();
        $category = $this->category($user, 'Food');
        $this->actingAs($user);

        $this->travelTo('2026-12-09 03:00:00');
        $this->patch(route('categories.archive', $category))->assertRedirectToRoute('categories.index');
        $archivedAt = $category->fresh()->archived_at;
        $this->assertSame('2026-12-09 03:00:00', $archivedAt->format('Y-m-d H:i:s'));

        // A second archive keeps the first time.
        $this->travelTo('2026-12-09 04:00:00');
        $this->patch(route('categories.archive', $category))->assertRedirectToRoute('categories.index');
        $this->assertEquals($archivedAt, $category->fresh()->archived_at);

        foreach (range(1, 2) as $attempt) {
            $this->patch(route('categories.restore', $category))->assertRedirectToRoute('categories.index');
            $this->assertNull($category->fresh()->archived_at);
        }

        $this->assertSame('Food', $category->fresh()->name);
    }

    /** Another user's category, or a missing or malformed id, answers 404 on every route and changes nothing. */
    public function test_categories_outside_this_user_answer_not_found_and_stay_unchanged(): void
    {
        $user = User::factory()->create();
        $foreign = $this->category(User::factory()->create(), 'Private');
        $foreignArchived = $this->category(User::factory()->create(), 'Private archived', archived: true);
        $this->actingAs($user);

        foreach ([$foreign->id, $foreignArchived->id, $foreignArchived->id + 100, 'invalid', '0', '-1', '9223372036854775808'] as $id) {
            $this->get('/categories/'.$id.'/edit')->assertNotFound();
            $this->put('/categories/'.$id, ['name' => 'Taken over'])->assertNotFound();
            // Ownership is checked before validation, so invalid input learns nothing beyond 404.
            $this->put('/categories/'.$id, ['name' => ''])->assertNotFound();
            $this->patch('/categories/'.$id.'/archive')->assertNotFound();
            $this->patch('/categories/'.$id.'/restore')->assertNotFound();
        }

        $this->assertSame('Private', $foreign->fresh()->name);
        $this->assertNull($foreign->fresh()->archived_at);
        $this->assertNotNull($foreignArchived->fresh()->archived_at);
    }

    public function test_categories_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $category = $this->category($user, 'Food');

        $this->actingAs($user)->delete('/categories/'.$category->id)->assertMethodNotAllowed();

        $this->assertModelExists($category);
    }
}
