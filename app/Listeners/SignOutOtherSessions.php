<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
/* @chisel-2fa */
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
/* @end-chisel-2fa */
/* @chisel-passkeys */
use Laravel\Passkeys\Events\PasskeyDeleted;

/* @end-chisel-passkeys */

/**
 * Signs the account out everywhere else when a passkey is removed or two-factor changes, since that alone only affects
 * new sign-ins.
 *
 * Sessions don't record how they were started, so this ends all but the current one. Only the database session driver
 * can look sessions up by user; with another driver, only "remember me" sign-ins end.
 */
class SignOutOtherSessions
{
    /* @chisel-passkeys */
    public function handlePasskeyDeleted(PasskeyDeleted $event): void
    {
        $this->signOut($event->user);
    }
    /* @end-chisel-passkeys */

    /* @chisel-2fa */
    public function handleTwoFactorAuthenticationConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->signOut($event->user);
    }

    public function handleTwoFactorAuthenticationEnabled(TwoFactorAuthenticationEnabled $event): void
    {
        if ($event->user->two_factor_confirmed_at !== null) {
            $this->signOut($event->user);
        }
    }

    public function handleTwoFactorAuthenticationDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        if ($event->user->wasChanged('two_factor_confirmed_at')) {
            $this->signOut($event->user);
        }
    }

    public function handleRecoveryCodesGenerated(RecoveryCodesGenerated $event): void
    {
        $this->signOut($event->user);
    }
    /* @end-chisel-2fa */

    private function signOut(mixed $user): void
    {
        if (! $user instanceof User) {
            return;
        }

        // Not saved through the model, which would clear the changes other listeners check for.
        User::query()->whereKey($user->getKey())->update(['remember_token' => Str::random(60)]);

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
