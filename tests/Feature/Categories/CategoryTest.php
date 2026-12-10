<?php

namespace Tests\Feature\Categories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_category_belongs_to_its_owner(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $category = $owner->categories()->create([
            'name' => 'Groceries',
            'type' => Category::TYPE_EXPENSE,
        ]);

        $this->assertTrue($category->user->is($owner));
        $this->assertSame([$category->id], $owner->categories()->pluck('id')->all());
        $this->assertFalse($otherUser->categories()->whereKey($category->id)->exists());
    }

    public function test_a_category_is_not_archived_by_default(): void
    {
        $category = User::factory()->create()->categories()->create([
            'name' => 'Salary',
            'type' => Category::TYPE_INCOME,
        ]);

        $this->assertFalse($category->refresh()->is_archived);
    }

    public function test_the_same_name_is_allowed_for_income_and_expense(): void
    {
        $user = User::factory()->create();
        $user->categories()->create(['name' => 'Transfers', 'type' => Category::TYPE_EXPENSE]);
        $user->categories()->create(['name' => 'Transfers', 'type' => Category::TYPE_INCOME]);

        $this->assertSame(2, $user->categories()->where('name', 'Transfers')->count());
    }

    public function test_deleting_a_user_removes_only_their_categories(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $category = $owner->categories()->create(['name' => 'Groceries', 'type' => Category::TYPE_EXPENSE]);
        $otherCategory = $otherUser->categories()->create(['name' => 'Rent', 'type' => Category::TYPE_EXPENSE]);

        $owner->delete();

        $this->assertModelMissing($category);
        $this->assertModelExists($otherCategory);
    }

    public function test_the_factory_builds_expense_income_and_archived_categories(): void
    {
        $expense = Category::factory()->create();
        $income = Category::factory()->income()->create();
        $archived = Category::factory()->archived()->create();

        $this->assertSame(Category::TYPE_EXPENSE, $expense->type);
        $this->assertSame(Category::TYPE_INCOME, $income->type);
        $this->assertTrue($archived->is_archived);
        $this->assertNotNull($expense->user);
    }
}
