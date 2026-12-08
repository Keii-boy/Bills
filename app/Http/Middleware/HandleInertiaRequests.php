<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The request header in which the browser echoes the session marker of the page it is showing.
     */
    public const SESSION_HEADER = 'X-Bills-Session';

    /**
     * The response header that marks a request rejected because it came from a page of another session.
     */
    public const STALE_HEADER = 'X-Bills-Session-Stale';

    /**
     * The session key holding the signed-in user's identifier and the marker issued for that sign-in.
     */
    private const SESSION_KEY = 'bills.session_marker';

    /**
     * Hosts that browsers treat as a secure context without HTTPS, so Web Crypto is available.
     */
    private const LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '[::1]', '::1'];

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Applies the browser privacy policy to every web response.
     *
     * bootstrap/app.php places this middleware ahead of AuthenticatesRequests in the priority list. Without that,
     * Laravel sorts `auth` before it, so guest redirects would skip this policy and stale writes would reach `auth` first.
     * Exceptions rendered outside this middleware, such as CSRF 419, receive the same cache policy from bootstrap/app.php.
     *
     * - A request from a page that belongs to another sign-in is refused before authentication or any controller runs.
     * - History is encrypted for signed-in users and cleared whenever the signed-in identity changes.
     * - Every response is private and never stored by the browser or shared caches.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->isFromAnotherSession($request)) {
            return self::withPrivateCachePolicy($this->staleSessionResponse($request));
        }

        $identityBefore = $request->user()?->getAuthIdentifier();

        $response = parent::handle($request, function (Request $request) use ($next, $identityBefore) {
            // Browser history encryption requires Web Crypto, which is available on HTTPS or loopback only.
            if ($identityBefore !== null) {
                Inertia::encryptHistory($this->isSecureContext($request));
            }

            return $next($request);
        });

        // Login, logout, or a user switch rotates the history key so an earlier user's pages cannot be restored.
        if ($request->user()?->getAuthIdentifier() !== $identityBefore) {
            Inertia::clearHistory();
        }

        return self::withPrivateCachePolicy($response);
    }

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
            ],
            // An opaque, per-sign-in value. It is not the session ID and grants nothing on its own.
            'session_marker' => fn () => $this->sessionMarker($request),
        ]);
    }

    /**
     * Returns the marker of the current sign-in, issuing a new one when the signed-in user has none.
     */
    private function sessionMarker(Request $request): ?string
    {
        $identifier = $request->user()?->getAuthIdentifier();

        if ($identifier === null || ! $request->hasSession()) {
            return null;
        }

        $session = $request->session();
        $stored = $session->get(self::SESSION_KEY);

        if (is_array($stored) && ($stored['user'] ?? null) === (string) $identifier && is_string($stored['marker'] ?? null)) {
            return $stored['marker'];
        }

        $marker = Str::random(40);
        $session->put(self::SESSION_KEY, ['user' => (string) $identifier, 'marker' => $marker]);

        return $marker;
    }

    /**
     * A request that names a marker is valid only for the sign-in that issued it.
     */
    private function isFromAnotherSession(Request $request): bool
    {
        $claimed = $request->headers->get(self::SESSION_HEADER);

        if (! is_string($claimed)) {
            return false;
        }

        return ! hash_equals($this->sessionMarker($request) ?? '', $claimed);
    }

    /**
     * Reads reload in full as the current user. Writes are refused and never performed or replayed.
     */
    private function staleSessionResponse(Request $request): Response
    {
        if ($request->isMethod('GET') && $request->headers->has('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        return response()->json(
            ['message' => 'This page belongs to a session that has ended or changed. Nothing was saved.'],
            Response::HTTP_CONFLICT,
            [self::STALE_HEADER => '1'],
        );
    }

    private function isSecureContext(Request $request): bool
    {
        return $request->isSecure() || in_array($request->getHost(), self::LOOPBACK_HOSTS, true);
    }

    /**
     * The single private, no-store cache policy, shared with the exception renderer in bootstrap/app.php.
     */
    public static function withPrivateCachePolicy(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
