<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Transaction;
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
            'name' => 'Synthetic '.fake()->unique()->numerify('Category ####'),
            'type' => Transaction::TYPE_EXPENSE,
            'archived_at' => null,
        ];
    }

    public function income(): static
    {
        return $this->state(['type' => Transaction::TYPE_INCOME]);
    }

    public function archived(): static
    {
        return $this->state(['archived_at' => now()]);
    }
}
