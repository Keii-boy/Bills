<?php

namespace Database\Factories;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Synthetic transactions for tests. The account always belongs to the same user as the transaction.
 *
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'account_id' => fn (array $attributes) => User::findOrFail($attributes['user_id'])
                ->accounts()
                ->create(['name' => 'Synthetic Wallet', 'opening_balance' => '0'])
                ->getKey(),
            'type' => Transaction::TYPE_EXPENSE,
            'amount' => (string) fake()->numberBetween(1, 50000),
            'transaction_date' => '2026-12-01',
            'note' => null,
        ];
    }

    public function income(): static
    {
        return $this->state(['type' => Transaction::TYPE_INCOME]);
    }
}
