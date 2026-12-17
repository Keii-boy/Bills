<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Release prep R1: registration only through a single-use invite link, invites created and revoked by the owner's
 * artisan commands, and throttled guest form posts. Only synthetic users and emails.
 */
class InvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-12-15 03:00:00');
    }

    /** @return array<string, string> */
    private function registration(string $token, array $overrides = []): array
    {
        return [
            'name' => 'Synthetic Friend',
            'invite' => $token,
            'password' => 'a-long-synthetic-password',
            'password_confirmation' => 'a-long-synthetic-password',
            ...$overrides,
        ];
    }

    private function tokenFromCommandOutput(string $output): string
    {
        $this->assertSame(1, preg_match('~/register\?invite=([A-Za-z0-9]{48})~', $output, $matches), $output);

        return $matches[1];
    }

    // ---- the register page

    public function test_without_an_invite_the_page_explains_that_bills_is_invite_only(): void
    {
        $this->get('/register')->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('auth/register', false)->where('invitation', null)->where('invite_problem', false),
        );
    }

    public function test_a_usable_invite_shows_the_form_for_its_email(): void
    {
        $token = Invitation::issue('Friend@Example.com', 7);

        $this->get('/register?invite='.$token)->assertOk()->assertInertia(
            fn (Assert $page) => $page->where('invitation', ['email' => 'friend@example.com', 'token' => $token])->where('invite_problem', false),
        );
    }

    #[DataProvider('unusableInvites')]
    public function test_an_unusable_invite_shows_one_neutral_message_and_registers_nobody(string $case): void
    {
        $token = match ($case) {
            'unknown' => Str::random(Invitation::TOKEN_LENGTH),
            'expired' => Invitation::issue('friend@example.com', 1),
            'used' => tap(Invitation::issue('friend@example.com', 7), fn () => Invitation::query()->update(['used_at' => now()])),
            'revoked' => tap(Invitation::issue('friend@example.com', 7), fn () => Artisan::call('bills:invite', ['email' => 'friend@example.com', '--revoke' => true])),
            'replaced' => tap(Invitation::issue('friend@example.com', 7), fn () => Invitation::issue('friend@example.com', 7)),
            'too short' => Str::random(47),
            'not alphanumeric' => str_repeat('a', 47).'-',
            'with a NUL byte' => str_repeat('a', 24)."\0".str_repeat('a', 23),
        };

        if ($case === 'expired') {
            $this->travel(1)->days();
        }

        $this->get('/register?'.http_build_query(['invite' => $token]))->assertOk()->assertInertia(
            fn (Assert $page) => $page->where('invitation', null)->where('invite_problem', true),
        );

        $this->post('/register', $this->registration($token))
            ->assertSessionHasErrors(['invite' => RegisteredUserController::INVALID_INVITE_MESSAGE]);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    /** @return array<string, array{string}> */
    public static function unusableInvites(): array
    {
        $cases = ['unknown', 'expired', 'used', 'revoked', 'replaced', 'too short', 'not alphanumeric', 'with a NUL byte'];

        return array_combine($cases, array_map(fn (string $case) => [$case], $cases));
    }

    public function test_a_list_shaped_invite_is_refused_without_an_error(): void
    {
        $token = Invitation::issue('friend@example.com', 7);

        $this->get('/register?invite[]='.$token)->assertOk()->assertInertia(fn (Assert $page) => $page->where('invitation', null));
        $this->post('/register', $this->registration($token, ['invite' => [$token]]))->assertSessionHasErrors('invite');
        $this->post('/register', array_diff_key($this->registration($token), ['invite' => true]))->assertSessionHasErrors('invite');

        $this->assertDatabaseCount('users', 0);
    }

    // ---- registering

    public function test_an_invite_creates_exactly_one_user_with_its_email_and_is_then_used(): void
    {
        $token = Invitation::issue('friend@example.com', 7);

        // The email in the form is ignored: the account is always for the invited email.
        $this->post('/register', $this->registration($token, ['email' => 'someone-else@example.com']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('friend@example.com', $user->email);
        $this->assertSame('Synthetic Friend', $user->name);

        $invitation = Invitation::query()->sole();
        $this->assertNotNull($invitation->used_at);
        $this->assertSame($user->id, $invitation->user_id);

        // Sending the same form again, signed out, creates nobody.
        auth()->logout();
        $this->post('/register', $this->registration($token, ['name' => 'Second try']))
            ->assertSessionHasErrors(['invite' => RegisteredUserController::INVALID_INVITE_MESSAGE]);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_an_invite_for_an_email_that_already_has_an_account_creates_nothing_and_stays_unused(): void
    {
        $token = Invitation::issue('friend@example.com', 7);
        User::factory()->create(['email' => 'friend@example.com']);

        $this->post('/register', $this->registration($token))
            ->assertSessionHasErrors(['invite' => RegisteredUserController::EMAIL_TAKEN_MESSAGE]);

        $this->assertDatabaseCount('users', 1);
        $this->assertNull(Invitation::query()->sole()->used_at);
    }

    public function test_the_usual_name_and_password_rules_still_apply_and_keep_the_invite_unused(): void
    {
        $token = Invitation::issue('friend@example.com', 7);

        $this->post('/register', $this->registration($token, ['name' => '', 'password_confirmation' => 'different']))
            ->assertSessionHasErrors(['name', 'password']);

        $this->assertDatabaseCount('users', 0);
        $this->assertNull(Invitation::query()->sole()->used_at);
    }

    public function test_a_failed_post_does_not_flash_the_token_as_old_input(): void
    {
        $token = Invitation::issue('friend@example.com', 7);

        $this->post('/register', $this->registration($token, ['password_confirmation' => 'different']))
            ->assertSessionHasErrors('password');

        // Other fields are still kept as old input, so the check below is not passing only because nothing was kept.
        // Known limit: a full page load of the link still records it as the session's previous URL.
        $this->assertSame('Synthetic Friend', session()->getOldInput('name'));
        $this->assertNull(session()->getOldInput('invite'));
    }

    public function test_an_invite_used_up_by_another_request_mid_registration_creates_nothing(): void
    {
        $token = Invitation::issue('friend@example.com', 7);

        // Another request uses the invite between the lookup and the conditional update.
        User::created(fn () => DB::table('invitations')->update(['used_at' => now()]));

        $this->post('/register', $this->registration($token))
            ->assertSessionHasErrors(['invite' => RegisteredUserController::INVALID_INVITE_MESSAGE]);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        // Everything in the transaction was rolled back, including the other request's simulated write.
        $this->assertNull(Invitation::query()->sole()->used_at);
    }

    public function test_the_same_email_registered_at_the_same_moment_elsewhere_gives_a_friendly_error(): void
    {
        $token = Invitation::issue('friend@example.com', 7);

        // Another request creates the same email after the "already has an account" check, so the unique index fails.
        User::creating(fn (User $user) => DB::table('users')->insert([
            'name' => 'Synthetic Racer',
            'email' => $user->email,
            'password' => 'not-a-real-hash',
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $this->post('/register', $this->registration($token))
            ->assertSessionHasErrors(['invite' => RegisteredUserController::EMAIL_TAKEN_MESSAGE]);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertNull(Invitation::query()->sole()->used_at);
    }

    public function test_registering_stops_any_other_working_link_for_the_same_email(): void
    {
        $first = Invitation::issue('friend@example.com', 7);
        $other = Invitation::issue('other@example.com', 7);

        // Two invite commands at the same moment can each create a link before either revokes the other.
        $second = Str::random(Invitation::TOKEN_LENGTH);
        (new Invitation)->forceFill([
            'email' => 'friend@example.com',
            'token_hash' => Invitation::hash($second),
            'expires_at' => now()->addDays(7),
        ])->save();

        $this->post('/register', $this->registration($first))->assertSessionHasNoErrors();

        $this->assertNull(Invitation::findUsable($second));
        $this->assertSame('revoked', Invitation::query()->where('token_hash', Invitation::hash($second))->sole()->status());
        $this->assertSame('used', Invitation::query()->where('token_hash', Invitation::hash($first))->sole()->status());
        $this->assertNotNull(Invitation::findUsable($other));
    }

    public function test_the_database_keeps_only_a_hash_of_the_token(): void
    {
        $token = Invitation::issue('friend@example.com', 7);
        $row = DB::table('invitations')->sole();

        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertStringNotContainsString($token, json_encode($row));
        $this->assertSame('friend@example.com', $row->email);
    }

    // ---- the owner's commands

    public function test_the_invite_command_prints_a_working_single_use_link(): void
    {
        $this->assertSame(0, Artisan::call('bills:invite', ['email' => '  Friend@Example.COM ']));
        $output = Artisan::output();
        $this->assertStringContainsString('Invite for friend@example.com', $output);
        $token = $this->tokenFromCommandOutput($output);

        $invitation = Invitation::query()->sole();
        $this->assertSame('friend@example.com', $invitation->email);
        $this->assertTrue($invitation->expires_at->equalTo(now()->addDays(Invitation::DEFAULT_DAYS)));

        $this->post('/register', $this->registration($token))->assertSessionHasNoErrors();
        $this->assertSame('friend@example.com', User::query()->sole()->email);
    }

    public function test_a_new_invite_replaces_the_older_unused_one_for_the_same_email(): void
    {
        $first = Invitation::issue('friend@example.com', 7);
        $second = Invitation::issue('friend@example.com', 7);
        $other = Invitation::issue('other@example.com', 7);

        $this->assertNull(Invitation::findUsable($first));
        $this->assertNotNull(Invitation::findUsable($second));
        $this->assertNotNull(Invitation::findUsable($other));
    }

    #[DataProvider('refusedCommands')]
    public function test_the_invite_command_refuses_bad_input_and_creates_nothing(array $arguments): void
    {
        User::factory()->create(['email' => 'member@example.com']);

        $this->artisan('bills:invite', $arguments)->assertFailed();

        $this->assertDatabaseCount('invitations', 0);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function refusedCommands(): array
    {
        return [
            'not an email' => [['email' => 'not-an-email']],
            'an email that already has an account' => [['email' => 'MEMBER@example.com']],
            'zero days' => [['email' => 'friend@example.com', '--days' => '0']],
            'too many days' => [['email' => 'friend@example.com', '--days' => '31']],
            'days as text' => [['email' => 'friend@example.com', '--days' => 'week']],
        ];
    }

    public function test_revoking_stops_unused_invites_for_that_email_only(): void
    {
        $friend = Invitation::issue('friend@example.com', 7);
        $other = Invitation::issue('other@example.com', 7);

        $this->artisan('bills:invite', ['email' => 'FRIEND@example.com', '--revoke' => true])
            ->expectsOutputToContain('Revoked 1 unused invite(s) for friend@example.com.')
            ->assertSuccessful();

        $this->assertNull(Invitation::findUsable($friend));
        $this->assertNotNull(Invitation::findUsable($other));
    }

    public function test_the_invite_list_shows_status_but_never_a_token_or_hash(): void
    {
        $usable = Invitation::issue('usable@example.com', 7);
        Invitation::issue('expired@example.com', 1);
        $this->travel(2)->days();
        Invitation::issue('revoked@example.com', 7);
        $this->artisan('bills:invite', ['email' => 'revoked@example.com', '--revoke' => true]);
        $used = Invitation::issue('used@example.com', 7);
        $this->post('/register', $this->registration($used))->assertSessionHasNoErrors();

        Artisan::call('bills:invites');
        $output = Artisan::output();

        foreach (['usable' => 'usable', 'expired' => 'expired', 'revoked' => 'revoked', 'used' => 'used'] as $name => $status) {
            $this->assertMatchesRegularExpression("/\\| {$name}@example\\.com\\s*\\| {$status}\\s/", $output);
        }

        foreach ([$usable, $used] as $token) {
            $this->assertStringNotContainsString($token, $output);
            $this->assertStringNotContainsString(hash('sha256', $token), $output);
        }
    }

    // ---- throttles

    public function test_registration_posts_are_throttled_per_address(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->post('/register', $this->registration(Str::random(Invitation::TOKEN_LENGTH)))->assertSessionHasErrors('invite');
        }

        $this->post('/register', $this->registration(Str::random(Invitation::TOKEN_LENGTH)))->assertTooManyRequests();

        // Each form has its own counter: a used-up registration limit does not block password reset or login.
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertRedirect()->assertSessionHas('status');
        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
    }

    public function test_password_reset_requests_are_throttled_per_address(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->post('/forgot-password', ['email' => "nobody{$attempt}@example.com"])->assertSessionHasNoErrors();
        }

        $this->post('/forgot-password', ['email' => 'nobody6@example.com'])->assertTooManyRequests();
    }
}
