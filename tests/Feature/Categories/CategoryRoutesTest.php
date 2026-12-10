<?php

namespace Tests\Feature\Categories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_guests_are_redirected_to_login_from_all_category_routes(): void
    {
        $category = Category::factory()->create();

        $this->get(route('categories.index'))->assertRedirectToRoute('login');
        $this->get(route('categories.create'))->assertRedirectToRoute('login');
        $this->post(route('categories.store'))->assertRedirectToRoute('login');
        $this->get(route('categories.edit', $category))->assertRedirectToRoute('login');
        $this->put(route('categories.update', $category))->assertRedirectToRoute('login');
    }

    public function test_the_index_shows_only_categories_owned_by_the_signed_in_user(): void
    {
        $user = User::factory()->create();
        Category::factory()->for(User::factory()->create())->create(['name' => 'Private', 'type' => Category::TYPE_EXPENSE]);

        $this->actingAs($user)->get(route('categories.index'))->assertInertia(
            fn (Assert $page) => $page->component('categories/index', false)->where('categories', []),
        );

        $salary = $user->categories()->create(['name' => 'Salary', 'type' => Category::TYPE_INCOME]);
        $groceries = $user->categories()->create(['name' => 'Groceries', 'type' => Category::TYPE_EXPENSE]);

        // Ordered by type, then name: expense categories come before income categories.
        $this->get(route('categories.index'))->assertInertia(
            fn (Assert $page) => $page->component('categories/index', false)->where('categories', [
                ['id' => $groceries->id, 'name' => 'Groceries', 'type' => 'expense', 'is_archived' => false],
                ['id' => $salary->id, 'name' => 'Salary', 'type' => 'income', 'is_archived' => false],
            ]),
        );
    }

    public function test_a_signed_in_user_can_open_the_create_page(): void
    {
        $this->actingAs(User::factory()->create())->get(route('categories.create'))->assertInertia(
            fn (Assert $page) => $page->component('categories/create', false),
        );
    }

    public function test_store_uses_the_signed_in_user_and_redirects_to_the_index(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $response = $this->actingAs($user)->post(route('categories.store'), [
            'name' => 'Groceries',
            'type' => 'expense',
            'user_id' => $otherUser->id,
            'is_archived' => true,
        ]);

        $response->assertSessionHasNoErrors()->assertRedirectToRoute('categories.index');

        $category = $user->categories()->sole();
        $this->assertSame('Groceries', $category->name);
        $this->assertSame(Category::TYPE_EXPENSE, $category->type);
        // A category always starts active; archiving happens only through the edit form.
        $this->assertFalse($category->is_archived);
        $this->assertDatabaseCount('categories', 1);
    }

    public function test_store_allows_the_same_name_once_per_type(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('categories.store'), ['name' => 'Transfers', 'type' => 'expense'])->assertSessionHasNoErrors();
        $this->post(route('categories.store'), ['name' => 'Transfers', 'type' => 'income'])->assertSessionHasNoErrors();

        $this->assertSame(2, $user->categories()->count());
    }

    public function test_store_rejects_a_duplicate_name_and_type_for_the_same_user(): void
    {
        $user = User::factory()->create();
        $user->categories()->create(['name' => 'Groceries', 'type' => Category::TYPE_EXPENSE]);
        $otherUser = User::factory()->create();
        $otherUser->categories()->create(['name' => 'Dining', 'type' => Category::TYPE_EXPENSE]);

        $this->actingAs($user)
            ->from(route('categories.create'))
            ->post(route('categories.store'), ['name' => 'Groceries', 'type' => 'expense'])
            ->assertRedirectToRoute('categories.create')
            ->assertSessionHasErrors('name');

        // Another user's identical category does not block this user.
        $this->post(route('categories.store'), ['name' => 'Dining', 'type' => 'expense'])->assertSessionHasNoErrors();

        $this->assertSame(2, $user->categories()->count());
    }

    #[DataProvider('invalidFields')]
    public function test_store_rejects_invalid_input_without_creating_a_category(string $field, mixed $value): void
    {
        $input = ['name' => 'Groceries', 'type' => 'expense'];
        $input[$field] = $value;

        $this->actingAs(User::factory()->create())
            ->from(route('categories.create'))
            ->post(route('categories.store'), $input)
            ->assertRedirectToRoute('categories.create')
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('categories', 0);
    }

    public static function invalidFields(): array
    {
        return [
            'blank name' => ['name', '   '],
            'name over 100 characters' => ['name', str_repeat('a', 101)],
            'missing type' => ['type', null],
            'unknown type' => ['type', 'refund'],
        ];
    }

    public function test_the_edit_page_shows_only_the_signed_in_users_category(): void
    {
        $user = User::factory()->create();
        $category = $user->categories()->create(['name' => 'Groceries', 'type' => Category::TYPE_EXPENSE]);
        $foreign = Category::factory()->create();

        $this->actingAs($user)->get(route('categories.edit', $category))->assertInertia(
            fn (Assert $page) => $page->component('categories/edit', false)->where('category', [
                'id' => $category->id,
                'name' => 'Groceries',
                'type' => 'expense',
                'is_archived' => false,
            ]),
        );

        $this->get(route('categories.edit', $foreign))->assertNotFound();
        $this->get(route('categories.edit', $category->id + 100))->assertNotFound();
        $this->get(route('categories.edit', 'invalid'))->assertNotFound();
        $this->get(route('categories.edit', '9223372036854775808'))->assertNotFound();
    }

    public function test_update_renames_and_archives_a_category(): void
    {
        $user = User::factory()->create();
        $category = $user->categories()->create(['name' => 'Groceries', 'type' => Category::TYPE_EXPENSE]);

        $this->actingAs($user)
            ->put(route('categories.update', $category), ['name' => 'Food', 'is_archived' => true])
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('categories.index');

        $category->refresh();
        $this->assertSame('Food', $category->name);
        $this->assertTrue($category->is_archived);
        $this->assertSame(Category::TYPE_EXPENSE, $category->type);
    }

    public function test_update_cannot_change_the_type_owner_or_a_foreign_category(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $category = $user->categories()->create(['name' => 'Groceries', 'type' => Category::TYPE_EXPENSE]);
        $foreign = $otherUser->categories()->create(['name' => 'Private', 'type' => Category::TYPE_EXPENSE]);

        $this->actingAs($user)
            ->put(route('categories.update', $category), [
                'name' => 'Groceries',
                'is_archived' => false,
                'type' => 'income',
                'user_id' => $otherUser->id,
            ])
            ->assertSessionHasNoErrors();

        $category->refresh();
        $this->assertSame(Category::TYPE_EXPENSE, $category->type);
        $this->assertTrue($category->user->is($user));

        $this->put(route('categories.update', $foreign), ['name' => 'Stolen', 'is_archived' => true])->assertNotFound();
        $this->assertSame('Private', $foreign->refresh()->name);
    }

    public function test_update_rejects_a_name_already_used_by_the_same_type(): void
    {
        $user = User::factory()->create();
        $user->categories()->create(['name' => 'Groceries', 'type' => Category::TYPE_EXPENSE]);
        $dining = $user->categories()->create(['name' => 'Dining', 'type' => Category::TYPE_EXPENSE]);

        $this->actingAs($user)
            ->from(route('categories.edit', $dining))
            ->put(route('categories.update', $dining), ['name' => 'Groceries', 'is_archived' => false])
            ->assertRedirectToRoute('categories.edit', $dining)
            ->assertSessionHasErrors('name');

        $this->assertSame('Dining', $dining->refresh()->name);
    }
}
