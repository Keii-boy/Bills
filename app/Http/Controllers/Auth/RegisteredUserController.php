<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Registration is by invite only (release prep R1). The new user's email always comes from the invite, never from the
 * form, and each invite creates at most one user.
 */
class RegisteredUserController extends Controller
{
    /** One message for a missing, malformed, unknown, expired, used or revoked invite, so it reveals nothing. */
    public const INVALID_INVITE_MESSAGE = 'This invite link is not valid any more. Ask the owner of this Bills for a new one.';

    public const EMAIL_TAKEN_MESSAGE = 'An account with this email already exists. Log in instead.';

    /**
     * Shows the form for a usable invite. Without one, the page explains that Bills is invite-only; with an invite that
     * cannot be used, it says so without saying why.
     */
    public function create(Request $request): Response
    {
        $token = $request->query('invite');
        $invitation = Invitation::findUsable($token);

        return Inertia::render('auth/register', [
            'invitation' => $invitation === null ? null : ['email' => $invitation->email, 'token' => $token],
            'invite_problem' => $invitation === null && $token !== null,
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $token = $request->input('invite');

        if (! Invitation::isWellFormed($token)) {
            throw ValidationException::withMessages(['invite' => self::INVALID_INVITE_MESSAGE]);
        }

        try {
            $user = DB::transaction(function () use ($request, $token) {
                // Locked on PostgreSQL, so a second request with the same link waits and then finds it used.
                $invitation = Invitation::query()->usable()->where('token_hash', Invitation::hash($token))->lockForUpdate()->first();

                if ($invitation === null) {
                    throw ValidationException::withMessages(['invite' => self::INVALID_INVITE_MESSAGE]);
                }

                if (User::query()->where('email', $invitation->email)->exists()) {
                    throw ValidationException::withMessages(['invite' => self::EMAIL_TAKEN_MESSAGE]);
                }

                $user = User::create([
                    'name' => $request->input('name'),
                    'email' => $invitation->email,
                    'password' => Hash::make($request->input('password')),
                ]);

                // The conditional update makes the invite single-use even where the row lock does not apply.
                $consumed = Invitation::query()->whereKey($invitation->getKey())->usable()
                    ->update(['used_at' => now(), 'user_id' => $user->id]);

                if ($consumed !== 1) {
                    throw ValidationException::withMessages(['invite' => self::INVALID_INVITE_MESSAGE]);
                }

                // Two invite commands run at the same moment could leave a second working link for this email. No link
                // may outlive the account it was for.
                Invitation::query()->where('email', $invitation->email)->usable()->update(['revoked_at' => now()]);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // The same email registered at the same moment through another request: nothing was saved here.
            throw ValidationException::withMessages(['invite' => self::EMAIL_TAKEN_MESSAGE]);
        }

        event(new Registered($user));

        Auth::login($user);

        return to_route('dashboard');
    }
}
