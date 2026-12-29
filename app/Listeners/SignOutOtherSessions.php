<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passkeys\Events\PasskeyDeleted;

/**
 * Signs the account out everywhere else when a passkey is removed, since removing it only stops new sign-ins.
 *
 * Sessions don't record how they were started, so this ends all but the current one. Only the database session driver
 * can look sessions up by user; with another driver, only "remember me" sign-ins end.
 */
class SignOutOtherSessions
{
    public function handle(PasskeyDeleted $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        $user->setRememberToken(Str::random(60));
        $user->save();

        if (config('session.driver') !== 'database') {
            return;
        }

        /** @var string|null $connection */
        $connection = config('session.connection');

        DB::connection($connection)
            ->table(config()->string('session.table'))
            ->where('user_id', $user->getKey())
            ->where('id', '!=', session()->getId())
            ->delete();
    }
}
