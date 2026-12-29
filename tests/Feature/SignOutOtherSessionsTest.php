<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Tests\TestCase;

class SignOutOtherSessionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_removing_a_passkey_ends_the_accounts_other_sessions()
    {
        config(['session.driver' => 'database']);
        [$user, $someoneElse] = User::factory()->count(2)->create();
        $rememberToken = $user->remember_token;

        foreach ([session()->getId() => $user, 'other-device' => $user, 'someone-else' => $someoneElse] as $id => $owner) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
        }

        event(new PasskeyDeleted($user, $user->passkeys()->create(['name' => 'Laptop', 'credential_id' => 'cred-1', 'credential' => ['id' => 'cred-1']])));

        $this->assertEqualsCanonicalizing([session()->getId(), 'someone-else'], DB::table('sessions')->pluck('id')->all());
        $this->assertNotSame($rememberToken, $user->refresh()->remember_token);
    }
}
