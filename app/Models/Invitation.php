<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A single-use invite link (release prep R1). The plain token exists only in the link the owner sends; the database
 * keeps its SHA-256 hash. Nothing here is mass assignable: invites are created only through issue().
 */
class Invitation extends Model
{
    public const TOKEN_LENGTH = 48;

    /** Exactly TOKEN_LENGTH ASCII letters and digits, the alphabet of Str::random(). */
    private const TOKEN_PATTERN = '/\A[A-Za-z0-9]{48}\z/';

    public const DEFAULT_DAYS = 7;

    public const MAX_DAYS = 30;

    protected $guarded = ['*'];

    /**
     * Creates an invite for the email and returns its plain token. Older unused invites for the same email are revoked,
     * so each email has at most one working link.
     */
    public static function issue(string $email, int $days): string
    {
        $email = Str::lower($email);
        $token = Str::random(self::TOKEN_LENGTH);

        DB::transaction(function () use ($email, $token, $days) {
            static::query()->where('email', $email)->usable()->update(['revoked_at' => now()]);

            $invitation = new static;
            $invitation->forceFill([
                'email' => $email,
                'token_hash' => self::hash($token),
                'expires_at' => now()->addDays($days),
            ])->save();
        });

        return $token;
    }

    /** The usable invite for a token from a link, or null for anything else, including malformed values. */
    public static function findUsable(mixed $token): ?self
    {
        return self::isWellFormed($token) ? static::query()->usable()->where('token_hash', self::hash($token))->first() : null;
    }

    /** @phpstan-assert-if-true string $token */
    public static function isWellFormed(mixed $token): bool
    {
        return is_string($token) && preg_match(self::TOKEN_PATTERN, $token) === 1;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Not used, not revoked and not expired.
     *
     * @param  Builder<Invitation>  $query
     */
    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    /** "usable", "used", "revoked" or "expired", for the owner's list. */
    public function status(): string
    {
        return match (true) {
            $this->used_at !== null => 'used',
            $this->revoked_at !== null => 'revoked',
            ! $this->expires_at->isFuture() => 'expired',
            default => 'usable',
        };
    }

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
