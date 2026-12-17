<?php

namespace App\Console\Commands;

use App\Models\Invitation;
use Illuminate\Console\Command;

/**
 * Lists recent invites and their status (release prep R1). Links cannot be shown again: only their hashes are stored.
 */
class ListInvitations extends Command
{
    protected $signature = 'bills:invites';

    protected $description = 'List the 50 most recent invites and whether each is usable, used, revoked or expired';

    public function handle(): int
    {
        $invitations = Invitation::query()->latest('id')->limit(50)->get();

        if ($invitations->isEmpty()) {
            $this->info('No invites yet.');

            return self::SUCCESS;
        }

        $zone = config('app.timezone');

        $this->table(
            ['Email', 'Status', "Expires ({$zone})", "Used ({$zone})"],
            $invitations->map(fn (Invitation $invitation) => [
                $invitation->email,
                $invitation->status(),
                $invitation->expires_at->format('Y-m-d H:i'),
                $invitation->used_at?->format('Y-m-d H:i') ?? '',
            ])->all(),
        );

        return self::SUCCESS;
    }
}
