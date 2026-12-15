<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BrowserPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const STALE_MARKER = 'synthetic-marker-from-an-ended-session';

    private function assertPrivateNoStore(TestResponse $response): void
    {
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'), 'Cache-Control must include no-store.');
        $this->assertTrue($response->headers->hasCacheControlDirective('private'), 'Cache-Control must include private.');
        $this->assertFalse($response->headers->hasCacheControlDirective('public'), 'Cache-Control must not include public.');
    }

    private function markerFor(User $user): string
    {
        $marker = $this->actingAs($user)->get('https://bills.test/accounts')->inertiaPage()['props']['session_marker'];

        $this->assertIsString($marker);
        $this->assertNotSame('', $marker);

        return $marker;
    }

    public function test_every_web_response_is_private_and_never_stored(): void
    {
        $this->assertPrivateNoStore($this->get('/'));
        $this->assertPrivateNoStore($this->get(route('login')));
        $this->assertPrivateNoStore($this->get(route('dashboard')));

        $user = User::factory()->create();

        foreach (['/dashboard', '/accounts', '/accounts/create', '/categories', '/categories/create', '/categories/setup', '/settings/profile', '/settings/password'] as $path) {
            $this->assertPrivateNoStore($this->actingAs($user)->get($path)->assertOk());
        }

        $this->assertPrivateNoStore(
            $this->actingAs($user)->post(route('accounts.store'), ['name' => 'Synthetic', 'opening_balance' => '1'])->assertRedirect(),
        );
    }

    public function test_private_pages_encrypt_history_on_https_and_loopback_only(): void
    {
        $user = User::factory()->create();

        foreach (['https://bills.test/accounts', 'http://127.0.0.1/accounts', 'http://localhost/settings/profile', 'http://[::1]/accounts'] as $url) {
            $this->assertTrue($this->actingAs($user)->get($url)->inertiaPage()['encryptHistory'], $url);
        }

        // Web Crypto is unavailable on plain HTTP outside loopback, so encryption would break the page there.
        $this->assertFalse($this->actingAs($user)->get('http://bills.test/accounts')->inertiaPage()['encryptHistory']);
    }

    public function test_guest_pages_share_no_session_marker_and_are_not_encrypted(): void
    {
        $page = $this->get('https://bills.test/login')->inertiaPage();

        $this->assertNull($page['props']['session_marker']);
        $this->assertFalse($page['encryptHistory']);
    }

    public function test_the_session_marker_is_stable_for_a_sign_in_and_is_not_the_session_id(): void
    {
        $user = User::factory()->create();
        $marker = $this->markerFor($user);

        $this->assertSame($marker, $this->markerFor($user));
        $this->assertNotSame(session()->getId(), $marker);
    }

    public function test_login_clears_browser_history_once_and_keeps_remember_me_opt_in(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('login'), ['email' => $user->email, 'password' => 'password', 'remember' => true]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $response->assertCookie(Auth::guard('web')->getRecallerName());
        $this->assertTrue($this->get('https://bills.test/dashboard')->inertiaPage()['clearHistory']);
        $this->assertFalse($this->get('https://bills.test/dashboard')->inertiaPage()['clearHistory']);
    }

    public function test_login_without_remember_me_sets_no_remember_cookie(): void
    {
        $user = User::factory()->create();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertCookieMissing(Auth::guard('web')->getRecallerName());
    }

    public function test_a_new_sign_in_receives_a_new_marker(): void
    {
        $user = User::factory()->create();
        $first = $this->markerFor($user);

        $this->post(route('logout'))->assertRedirect('/');
        $this->assertTrue($this->get('/')->inertiaPage()['clearHistory']);

        $this->assertNotSame($first, $this->markerFor($user));
    }

    public function test_a_write_with_the_current_marker_or_without_one_is_processed(): void
    {
        $user = User::factory()->create();
        $marker = $this->markerFor($user);

        $this->actingAs($user)
            ->withHeader(HandleInertiaRequests::SESSION_HEADER, $marker)
            ->post(route('accounts.store'), ['name' => 'Current tab', 'opening_balance' => '1200'])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('accounts.store'), ['name' => 'Plain form', 'opening_balance' => '-1'])
            ->assertRedirect();

        $this->assertSame(['1200', '-1'], $user->accounts()->orderBy('id')->pluck('opening_balance')->all());
    }

    public function test_a_write_from_a_page_of_another_sign_in_is_rejected_and_saves_nothing(): void
    {
        $user = User::factory()->create();
        $this->markerFor($user);

        $response = $this->actingAs($user)
            ->withHeaders([HandleInertiaRequests::SESSION_HEADER => self::STALE_MARKER, 'X-Inertia' => 'true'])
            ->post(route('accounts.store'), ['name' => 'Stale tab', 'opening_balance' => '5000']);

        $response->assertStatus(409);
        $response->assertHeader(HandleInertiaRequests::STALE_HEADER, '1');
        $response->assertHeaderMissing('X-Inertia-Location');
        $this->assertPrivateNoStore($response);
        $this->assertSame(0, $user->accounts()->count());
    }

    public function test_a_transaction_from_a_page_of_another_sign_in_is_rejected_and_saves_nothing(): void
    {
        $user = User::factory()->create();
        $account = $user->accounts()->create(['name' => 'Cash', 'opening_balance' => '10000']);
        $this->markerFor($user);

        $response = $this->actingAs($user)
            ->withHeaders([HandleInertiaRequests::SESSION_HEADER => self::STALE_MARKER, 'X-Inertia' => 'true'])
            ->post(route('accounts.transactions.store', $account), [
                'type' => 'expense',
                'amount' => '1200',
                'transaction_date' => '2026-12-01',
                'idempotency_key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            ]);

        $response->assertStatus(409)->assertHeader(HandleInertiaRequests::STALE_HEADER, '1');
        $this->assertPrivateNoStore($response);
        $this->assertSame(0, $account->transactions()->count());
        $this->assertDatabaseCount('transaction_submissions', 0);
    }

    public function test_the_edit_page_is_private_and_stale_edits_or_deletes_change_nothing(): void
    {
        $user = User::factory()->create();
        $account = $user->accounts()->create(['name' => 'Cash', 'opening_balance' => '10000']);
        $transaction = Transaction::factory()->for($user)->create([
            'account_id' => $account->id,
            'type' => 'expense',
            'amount' => '1200',
            'transaction_date' => '2026-12-01',
        ]);
        $url = 'https://bills.test'.route('accounts.transactions.edit', [$account, $transaction], absolute: false);

        $page = $this->actingAs($user)->get($url)->assertOk();
        $this->assertPrivateNoStore($page);
        $this->assertTrue($page->inertiaPage()['encryptHistory']);

        $this->markerFor($user);
        $stale = [HandleInertiaRequests::SESSION_HEADER => self::STALE_MARKER, 'X-Inertia' => 'true'];

        $edit = $this->actingAs($user)->withHeaders($stale)->put(route('accounts.transactions.update', [$account, $transaction]), [
            'type' => 'income',
            'amount' => '5000',
            'transaction_date' => '2026-12-02',
            'lock_version' => 0,
        ]);
        $edit->assertStatus(409)->assertHeader(HandleInertiaRequests::STALE_HEADER, '1');
        $this->assertPrivateNoStore($edit);

        $this->actingAs($user)->withHeaders($stale)
            ->delete(route('accounts.transactions.destroy', [$account, $transaction]), ['lock_version' => 0])
            ->assertStatus(409)
            ->assertHeader(HandleInertiaRequests::STALE_HEADER, '1');

        $fresh = $transaction->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame('1200', $fresh->amount);
        $this->assertSame(0, $fresh->lock_version);
    }

    public function test_the_category_edit_page_is_private_and_stale_category_writes_change_nothing(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->for($user)->create(['name' => 'Food']);
        $archived = Category::factory()->for($user)->archived()->create(['name' => 'Old hobby']);

        $page = $this->actingAs($user)->get('https://bills.test'.route('categories.edit', $category, absolute: false))->assertOk();
        $this->assertPrivateNoStore($page);
        $this->assertTrue($page->inertiaPage()['encryptHistory']);

        $this->markerFor($user);
        $stale = [HandleInertiaRequests::SESSION_HEADER => self::STALE_MARKER, 'X-Inertia' => 'true'];
        $writes = [
            fn () => $this->post(route('categories.store'), ['type' => 'expense', 'name' => 'Rent']),
            fn () => $this->put(route('categories.update', $category), ['name' => 'Groceries']),
            fn () => $this->patch(route('categories.archive', $category)),
            fn () => $this->patch(route('categories.restore', $archived)),
            fn () => $this->post(route('categories.setup.store'), ['suggestions' => ['income.salary']]),
        ];

        foreach ($writes as $write) {
            $this->actingAs($user)->withHeaders($stale);
            $response = $write();
            $response->assertStatus(409)->assertHeader(HandleInertiaRequests::STALE_HEADER, '1');
            $this->assertPrivateNoStore($response);
        }

        $this->assertSame(['Food', 'Old hobby'], $user->categories()->orderBy('id')->pluck('name')->all());
        $this->assertNull($category->fresh()->archived_at);
        $this->assertNotNull($archived->fresh()->archived_at);
    }

    public function test_switching_from_user_a_to_user_b_rejects_writes_from_user_a_pages(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $markerA = $this->markerFor($userA);

        // Another tab signs in as user B in the same browser session.
        $markerB = $this->markerFor($userB);
        $this->assertNotSame($markerA, $markerB);

        $this->actingAs($userB)
            ->withHeaders([HandleInertiaRequests::SESSION_HEADER => $markerA, 'X-Inertia' => 'true'])
            ->post(route('accounts.store'), ['name' => 'Typed while signed in as A', 'opening_balance' => '700'])
            ->assertStatus(409)
            ->assertHeader(HandleInertiaRequests::STALE_HEADER, '1');

        $this->assertSame(0, $userA->accounts()->count());
        $this->assertSame(0, $userB->accounts()->count());
    }

    public function test_a_read_from_a_page_of_another_sign_in_forces_a_full_reload(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $markerA = $this->markerFor($userA);
        $this->markerFor($userB);

        $response = $this->actingAs($userB)
            ->withHeaders([HandleInertiaRequests::SESSION_HEADER => $markerA, 'X-Inertia' => 'true'])
            ->get('https://bills.test/dashboard');

        // Inertia answers 409 with a location, and the browser loads the page in full as the current user.
        $response->assertStatus(409);
        $response->assertHeader('X-Inertia-Location', 'https://bills.test/dashboard');
        $this->assertStringNotContainsString('total_balance', (string) $response->getContent());
        $this->assertPrivateNoStore($response);
    }

    public function test_a_write_from_an_expired_session_is_rejected_before_any_controller_runs(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeaders([HandleInertiaRequests::SESSION_HEADER => self::STALE_MARKER, 'X-Inertia' => 'true'])
            ->post(route('accounts.store'), ['name' => 'After expiry', 'opening_balance' => '1']);

        $response->assertStatus(409)->assertHeader(HandleInertiaRequests::STALE_HEADER, '1');
        $this->assertPrivateNoStore($response);
        $this->assertGuest();
        $this->assertSame(0, $user->accounts()->count());
    }

    public function test_the_privacy_middleware_runs_before_authentication_on_private_routes(): void
    {
        // Resolving the HTTP kernel applies the configured middleware priority to the router, as a real request does.
        $this->app->make(HttpKernel::class);
        $router = $this->app['router'];

        foreach (['dashboard', 'accounts.store', 'accounts.transactions.store', 'accounts.transactions.update', 'accounts.transactions.destroy', 'categories.store', 'categories.update', 'categories.archive', 'categories.restore', 'categories.setup', 'categories.setup.store', 'logout'] as $name) {
            $middleware = $router->gatherRouteMiddleware($router->getRoutes()->getByName($name));
            $privacy = array_search(HandleInertiaRequests::class, $middleware, true);
            $authentication = array_search(Authenticate::class, $middleware, true);
            $bindings = array_search(SubstituteBindings::class, $middleware, true);
            $session = array_search(StartSession::class, $middleware, true);
            $csrf = array_search(ValidateCsrfToken::class, $middleware, true);

            $this->assertIsInt($privacy, "{$name} must run HandleInertiaRequests.");
            $this->assertIsInt($authentication, "{$name} must run authentication.");
            $this->assertIsInt($bindings, "{$name} must run route model binding.");
            $this->assertIsInt($session, "{$name} must start the session.");
            $this->assertIsInt($csrf, "{$name} must validate the CSRF token.");
            // The marker lives in the session, and CSRF must reject forged requests before the marker check runs.
            $this->assertLessThan($privacy, $session, "{$name} must start the session before the marker check.");
            $this->assertLessThan($privacy, $csrf, "{$name} must validate CSRF before the marker check.");
            // Laravel's priority sorting is active: authentication was moved ahead of the web group's SubstituteBindings.
            $this->assertLessThan($bindings, $authentication, "{$name} must be sorted by middleware priority.");
            $this->assertLessThan($authentication, $privacy, "{$name} must check the session marker before authentication.");
        }
    }

    public function test_a_guest_write_without_a_marker_is_still_redirected_by_authentication(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeader('X-Inertia', 'true')
            ->post(route('accounts.store'), ['name' => 'Guest', 'opening_balance' => '1']);

        $response->assertRedirect(route('login'));
        $this->assertPrivateNoStore($response);
        $this->assertGuest();
        $this->assertSame(0, $user->accounts()->count());
    }

    public function test_responses_rendered_outside_the_privacy_middleware_are_never_stored(): void
    {
        // Route matching fails before any route middleware runs.
        $this->assertPrivateNoStore($this->get('/synthetic-missing-page')->assertNotFound());

        // A CSRF failure is rendered by the exception handler from a middleware that runs before HandleInertiaRequests.
        $response = $this->app->make(ExceptionHandler::class)->render(Request::create('/accounts', 'POST'), new TokenMismatchException);

        $this->assertSame(419, $response->getStatusCode());
        $this->assertPrivateNoStore(TestResponse::fromBaseResponse($response));
    }

    public function test_a_logout_from_a_page_of_another_sign_in_is_refused(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $markerA = $this->markerFor($userA);
        $this->markerFor($userB);

        $this->actingAs($userB)
            ->withHeaders([HandleInertiaRequests::SESSION_HEADER => $markerA, 'X-Inertia' => 'true'])
            ->post(route('logout'))
            ->assertStatus(409);

        $this->assertAuthenticatedAs($userB);
    }
}
