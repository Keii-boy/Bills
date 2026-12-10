<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Synthetic categories for tests.
 *
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->word(),
            'type' => Category::TYPE_EXPENSE,
            'is_archived' => false,
        ];
    }

    public function income(): static
    {
        return $this->state(['type' => Category::TYPE_INCOME]);
    }

    public function archived(): static
    {
        return $this->state(['is_archived' => true]);
    }
}
