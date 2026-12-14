<?php

namespace Tests\Feature\Transactions;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TransactionHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function account(User $user, string $name = 'Cash'): Account
    {
        return $user->accounts()->create(['name' => $name, 'opening_balance' => '10000']);
    }

    /** @param array<string, mixed> $attributes */
    private function record(User $user, Account $account, array $attributes = []): Transaction
    {
        return Transaction::factory()->for($user)->create(['account_id' => $account->id, ...$attributes]);
    }

    /** @return array<string, mixed> */
    private function history(string $url): array
    {
        return $this->get($url)->assertOk()->inertiaPage()['props']['transactions'];
    }

    /** Builds a cursor the way Laravel encodes one, so hand-made cursors can be tested. */
    private static function cursor(mixed $parameters): string
    {
        return self::rawCursor(json_encode($parameters, JSON_THROW_ON_ERROR));
    }

    /** Encodes JSON text as written, for values PHP cannot produce itself, such as an id beyond PHP_INT_MAX. */
    private static function rawCursor(string $json): string
    {
        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    public function test_an_account_without_transactions_shows_an_empty_history_without_page_links(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);

        $this->actingAs($user)->get(route('accounts.show', $account))->assertInertia(
            fn (Assert $page) => $page->component('accounts/show', false)
                ->where('transactions', ['data' => [], 'links' => ['newer' => null, 'older' => null]]),
        );
    }

    public function test_the_history_lists_only_this_accounts_transactions_with_exact_values(): void
    {
        $user = User::factory()->create();
        $cash = $this->account($user);
        $bank = $this->account($user, 'Bank');
        $otherUser = User::factory()->create();
        $foreign = $this->account($otherUser, 'Private');

        $salary = $this->record($user, $cash, [
            'type' => 'income',
            'amount' => '999999999999',
            'transaction_date' => '2026-12-02',
            'note' => 'Synthetic salary',
        ]);
        $lunch = $this->record($user, $cash, ['amount' => '1200', 'transaction_date' => '2026-12-01', 'note' => null]);
        $this->record($user, $bank, ['amount' => '5', 'transaction_date' => '2026-12-03']);
        $this->record($otherUser, $foreign, ['amount' => '7', 'transaction_date' => '2026-12-04']);

        $this->actingAs($user)->get(route('accounts.show', $cash))->assertInertia(
            fn (Assert $page) => $page->component('accounts/show', false)->where('transactions.data', [
                [
                    'id' => $salary->id,
                    'type' => 'income',
                    'amount' => '999999999999',
                    'transaction_date' => '2026-12-02',
                    'note' => 'Synthetic salary',
                    'category' => null,
                    'edit_url' => '/accounts/'.$cash->id.'/transactions/'.$salary->id.'/edit',
                ],
                [
                    'id' => $lunch->id,
                    'type' => 'expense',
                    'amount' => '1200',
                    'transaction_date' => '2026-12-01',
                    'note' => null,
                    'category' => null,
                    'edit_url' => '/accounts/'.$cash->id.'/transactions/'.$lunch->id.'/edit',
                ],
            ]),
        );
    }

    public function test_newest_dates_come_first_and_the_latest_recorded_wins_a_tie(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $first = $this->record($user, $account, ['transaction_date' => '2026-12-01']);
        $newest = $this->record($user, $account, ['transaction_date' => '2026-12-03']);
        $sameDayLater = $this->record($user, $account, ['transaction_date' => '2026-12-01']);

        $ids = array_column($this->actingAs($user)->history(route('accounts.show', $account))['data'], 'id');

        $this->assertSame([$newest->id, $sameDayLater->id, $first->id], $ids);
    }

    public function test_pages_of_twenty_cover_every_transaction_once_and_lead_back(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        // 45 transactions over 15 dates, three per date, so page boundaries fall inside a date.
        Transaction::factory()->for($user)->count(45)
            ->state(new Sequence(fn (Sequence $sequence) => [
                'transaction_date' => sprintf('2026-11-%02d', intdiv($sequence->index, 3) + 1),
                'amount' => (string) ($sequence->index + 1),
            ]))
            ->create(['account_id' => $account->id]);
        $expected = $account->transactions()->orderByDesc('transaction_date')->orderByDesc('id')->pluck('id')->all();
        $this->actingAs($user);

        $first = $this->history(route('accounts.show', $account));
        $this->assertCount(20, $first['data']);
        $this->assertNull($first['links']['newer']);
        $this->assertStringStartsWith('/accounts/'.$account->id.'?cursor=', $first['links']['older']);

        $second = $this->history($first['links']['older']);
        $this->assertCount(20, $second['data']);
        $this->assertNotNull($second['links']['newer']);

        $third = $this->history($second['links']['older']);
        $this->assertCount(5, $third['data']);
        $this->assertNull($third['links']['older']);

        $this->assertSame($expected, array_column([...$first['data'], ...$second['data'], ...$third['data']], 'id'));

        $backToSecond = $this->history($third['links']['newer']);
        $this->assertSame(array_column($second['data'], 'id'), array_column($backToSecond['data'], 'id'));

        $backToFirst = $this->history($second['links']['newer']);
        $this->assertSame(array_column($first['data'], 'id'), array_column($backToFirst['data'], 'id'));
        $this->assertNull($backToFirst['links']['newer']);
        $this->assertNotNull($backToFirst['links']['older']);
    }

    public function test_a_cursor_cannot_reach_another_users_account(): void
    {
        $owner = User::factory()->create();
        $foreign = $this->account($owner, 'Private');
        $this->record($owner, $foreign);
        $cursor = self::cursor(['transaction_date' => '2027-01-01', 'id' => PHP_INT_MAX, '_pointsToNextItems' => true]);

        $this->actingAs(User::factory()->create())
            ->get(route('accounts.show', ['account' => $foreign, 'cursor' => $cursor]))
            ->assertNotFound();
    }

    public function test_a_well_formed_cursor_made_by_hand_only_moves_within_the_account(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $old = $this->record($user, $account, ['transaction_date' => '2026-11-30']);
        $this->record($user, $account, ['transaction_date' => '2026-12-05']);
        // Rows the cursor position would also match if the query stopped filtering by account.
        $this->record($user, $this->account($user, 'Bank'), ['transaction_date' => '2026-11-29']);
        $otherUser = User::factory()->create();
        $this->record($otherUser, $this->account($otherUser, 'Private'), ['transaction_date' => '2026-11-28']);
        $cursor = self::cursor(['transaction_date' => '2026-12-01', 'id' => 1, '_pointsToNextItems' => true]);

        $history = $this->actingAs($user)->history(route('accounts.show', ['account' => $account, 'cursor' => $cursor]));

        $this->assertSame([$old->id], array_column($history['data'], 'id'));
    }

    public function test_a_cursor_past_the_end_of_the_history_returns_to_the_newest_page(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $this->record($user, $account, ['transaction_date' => '2026-12-01']);
        $this->actingAs($user);

        foreach ([true, false] as $pointsToOlder) {
            $cursor = self::cursor(['transaction_date' => $pointsToOlder ? '1900-01-01' : '2099-12-31', 'id' => 1, '_pointsToNextItems' => $pointsToOlder]);

            $this->get(route('accounts.show', ['account' => $account, 'cursor' => $cursor]))
                ->assertRedirect(route('accounts.show', $account));
        }

        $this->assertCount(1, $this->history(route('accounts.show', $account))['data']);
    }

    public function test_a_cursor_sent_in_a_request_body_is_ignored(): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $newest = $this->record($user, $account, ['transaction_date' => '2026-12-02']);
        $older = $this->record($user, $account, ['transaction_date' => '2026-12-01']);
        $this->actingAs($user);

        $bodies = [
            self::rawCursor('1'),
            self::cursor(['transaction_date' => 'x', 'id' => 1, '_pointsToNextItems' => true]),
            self::cursor(['transaction_date' => '2026-12-02', '_pointsToNextItems' => true]),
            self::cursor(['transaction_date' => '2026-12-02', 'id' => $newest->id, '_pointsToNextItems' => true]),
        ];

        foreach ($bodies as $cursor) {
            $response = $this->call('GET', route('accounts.show', $account), [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['cursor' => $cursor]));

            $response->assertOk();
            $this->assertSame([$newest->id, $older->id], array_column($response->inertiaPage()['props']['transactions']['data'], 'id'));
        }
    }

    #[DataProvider('tamperedCursors')]
    public function test_a_tampered_cursor_answers_not_found(mixed $cursor): void
    {
        $user = User::factory()->create();
        $account = $this->account($user);
        $this->record($user, $account);

        $this->actingAs($user)
            ->get(route('accounts.show', ['account' => $account, 'cursor' => $cursor]))
            ->assertNotFound();
    }

    public static function tamperedCursors(): array
    {
        $valid = ['transaction_date' => '2026-12-01', 'id' => 5, '_pointsToNextItems' => true];

        return [
            'not base64' => ['%%%not-a-cursor%%%'],
            'base64 of text' => [rtrim(base64_encode('synthetic text'), '=')],
            'JSON null' => [self::cursor(null)],
            'JSON number' => [self::cursor(5)],
            'empty object' => [self::cursor([])],
            'missing direction' => [self::cursor(['transaction_date' => '2026-12-01', 'id' => 5])],
            'extra key' => [self::cursor([...$valid, 'user_id' => 1])],
            'text instead of a date' => [self::cursor([...$valid, 'transaction_date' => 'x'])],
            'impossible date' => [self::cursor([...$valid, 'transaction_date' => '2026-02-30'])],
            'year zero' => [self::cursor([...$valid, 'transaction_date' => '0000-01-01'])],
            'date with a time' => [self::cursor([...$valid, 'transaction_date' => '2026-12-01 00:00:00'])],
            'id as text' => [self::cursor([...$valid, 'id' => '5'])],
            'zero id' => [self::cursor([...$valid, 'id' => 0])],
            'fractional id' => [self::cursor([...$valid, 'id' => 5.5])],
            'direction as text' => [self::cursor([...$valid, '_pointsToNextItems' => 'yes'])],
            'cursor as an array' => [['a', 'b']],
            'id beyond PHP_INT_MAX' => [self::rawCursor('{"transaction_date":"2026-12-01","id":9223372036854775808,"_pointsToNextItems":true}')],
            'negative year' => [self::cursor([...$valid, 'transaction_date' => '-0001-01-01'])],
            'id as a list' => [self::cursor([...$valid, 'id' => [5]])],
            'date with a NUL byte' => [self::cursor([...$valid, 'transaction_date' => "2026-12-01\0"])],
        ];
    }
}
