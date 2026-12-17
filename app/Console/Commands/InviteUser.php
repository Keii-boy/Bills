<?php

namespace App\Console\Commands;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Creates or revokes a single-use invite link (release prep R1). Run by the owner on the server:
 *     php artisan bills:invite friend@example.com
 */
class InviteUser extends Command
{
    protected $signature = 'bills:invite
        {email : The email address of the person to invite}
        {--days=7 : Days until the link expires, from 1 to 30}
        {--revoke : Revoke this email\'s unused invites instead of creating one}';

    protected $description = 'Create a single-use invite link for one email, or revoke that email\'s unused invites';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));

        if (strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            $revoked = Invitation::query()->where('email', $email)->usable()->update(['revoked_at' => now()]);
            $this->info("Revoked {$revoked} unused invite(s) for {$email}.");

            return self::SUCCESS;
        }

        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => Invitation::MAX_DAYS]]);

        if ($days === false) {
            $this->error('--days must be a whole number from 1 to '.Invitation::MAX_DAYS.'.');

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->error("{$email} already has an account. No invite was created.");

            return self::FAILURE;
        }

        $token = Invitation::issue($email, $days);

        $this->info("Invite for {$email}, valid for {$days} day(s) and usable once:");
        $this->line(route('register', ['invite' => $token]));
        $this->warn('This link is shown only once. Send it privately; anyone holding it can create this account.');

        return self::SUCCESS;
    }
}
