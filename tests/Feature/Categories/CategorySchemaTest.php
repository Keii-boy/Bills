<?php

namespace Tests\Feature\Categories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CategorySchemaTest extends TestCase
{
    use RefreshDatabase;

    /** Inserts directly, past every request check, so only the database decides. */
    private function insert(User $user, string $name, string $type = 'expense'): void
    {
        DB::table('categories')->insert([
            'user_id' => $user->id,
            'name' => $name,
            'type' => $type,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** PostgreSQL names the exact kind of failure; SQLite reports every constraint failure as 23000. */
    private function assertRejectedWith(string $postgresSqlState, callable $write): void
    {
        try {
            // A savepoint, so PostgreSQL can still run later checks after the rejection.
            DB::transaction($write);
        } catch (QueryException $exception) {
            $this->assertSame(DB::getDriverName() === 'pgsql' ? $postgresSqlState : '23000', (string) $exception->getCode());

            return;
        }

        $this->fail('The database must reject this write.');
    }

    public function test_the_database_refuses_a_second_name_of_the_same_user_and_type_in_any_letter_case(): void
    {
        $user = User::factory()->create();
        $this->insert($user, 'Food');

        foreach (['Food', 'food', 'FOOD'] as $name) {
            $this->assertRejectedWith('23505', fn () => $this->insert($user, $name));
        }

        // The same name as income, and the same name for another user, are separate categories.
        $this->insert($user, 'Food', 'income');
        $this->insert(User::factory()->create(), 'Food');

        $this->assertSame(3, Category::query()->count());
    }

    public function test_the_owner_and_type_are_never_mass_assigned(): void
    {
        $category = new Category(['name' => 'Food', 'user_id' => 1, 'type' => 'income', 'archived_at' => now()]);

        $this->assertSame(['name' => 'Food'], $category->getAttributes());
    }

    public function test_a_category_requires_an_existing_owner(): void
    {
        $this->assertRejectedWith('23503', fn () => DB::table('categories')->insert([
            'user_id' => 999999,
            'name' => 'Orphan',
            'type' => 'expense',
        ]));
    }

    public function test_deleting_a_user_removes_only_their_categories(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        Category::factory()->for($user)->count(2)->create();
        $kept = Category::factory()->for($otherUser)->create();

        $user->delete();

        $this->assertSame([$kept->id], Category::query()->pluck('id')->all());
    }

    #[DataProvider('invalidRows')]
    public function test_postgresql_rejects_invalid_category_rows(string $name, string $type, string $sqlState): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('This assertion requires PostgreSQL constraints.');
        }

        $user = User::factory()->create();

        $this->assertRejectedWith($sqlState, fn () => $this->insert($user, $name, $type));
        $this->assertSame(0, Category::query()->count());
    }

    public static function invalidRows(): array
    {
        return [
            'unknown type' => ['Food', 'refund', '23514'],
            'blank name' => ['   ', 'expense', '23514'],
            'empty name' => ['', 'expense', '23514'],
            'name of 51 characters' => [str_repeat('a', 51), 'expense', '22001'],
        ];
    }
}
