<?php

namespace Tests\Feature;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
/* @chisel-2fa */
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
/* @end-chisel-2fa */
/* @chisel-passkeys */
use Laravel\Passkeys\Events\PasskeyDeleted;
/* @end-chisel-passkeys */
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SignOutOtherSessionsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: Closure(User): object}>
     */
    public static function changes(): array
    {
        return [
            /* @chisel-passkeys */
            'passkey removed' => [fn (User $user): object => new PasskeyDeleted($user, $user->passkeys()->create(['name' => 'Laptop', 'credential_id' => 'cred-1', 'credential' => ['id' => 'cred-1']]))],
            /* @end-chisel-passkeys */
            /* @chisel-2fa */
            'two-factor turned on' => [fn (User $user): object => new TwoFactorAuthenticationConfirmed($user)],
            'two-factor replaced' => [fn (User $user): object => new TwoFactorAuthenticationEnabled($user->forceFill(['two_factor_confirmed_at' => now()]))],
            'two-factor turned off' => [function (User $user): object {
                $user->forceFill(['two_factor_confirmed_at' => now()])->save();
                $user->forceFill(['two_factor_confirmed_at' => null])->save();

                return new TwoFactorAuthenticationDisabled($user);
            }],
            'recovery codes regenerated' => [fn (User $user): object => new RecoveryCodesGenerated($user)],
            /* @end-chisel-2fa */
        ];
    }

    /**
     * @param  Closure(User): object  $makeEvent
     */
    #[DataProvider('changes')]
    public function test_changing_a_sign_in_method_ends_the_accounts_other_sessions(Closure $makeEvent)
    {
        [$user, $someoneElse] = $this->usersWithSessions();
        $rememberToken = $user->remember_token;

        event($makeEvent($user));

        $this->assertEqualsCanonicalizing([session()->getId(), 'someone-else'], DB::table('sessions')->pluck('id')->all());
        $this->assertNotSame($rememberToken, $user->refresh()->remember_token);
    }

    /* @chisel-2fa */
    public function test_starting_or_abandoning_two_factor_setup_keeps_other_sessions()
    {
        [$user] = $this->usersWithSessions();
        $user->refresh();

        event(new TwoFactorAuthenticationEnabled($user));
        event(new TwoFactorAuthenticationDisabled($user));

        $this->assertDatabaseHas('sessions', ['id' => 'other-device']);
    }
    /* @end-chisel-2fa */

    /**
     * @return array{0: User, 1: User}
     */
    private function usersWithSessions(): array
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $someoneElse = User::factory()->create();

        foreach ([session()->getId() => $user, 'other-device' => $user, 'someone-else' => $someoneElse] as $id => $owner) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
        }

        return [$user, $someoneElse];
    }
}
