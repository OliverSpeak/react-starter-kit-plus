<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Event;
/* @chisel-passkeys */
use Illuminate\Support\Facades\Password;
/* @end-chisel-passkeys */
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Features;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::emailVerification());
    }

    public function test_email_verification_screen_can_be_rendered()
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get(route('verification.notice'));

        $response->assertOk();
    }

    public function test_unverified_users_are_redirected_to_the_email_verification_prompt(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get(route('appearance.edit'));

        $response->assertRedirect(route('verification.notice'));
    }

    public function test_email_can_be_verified()
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);

        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    }

    public function test_email_is_not_verified_with_invalid_hash()
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')],
        );

        $this->actingAs($user)->get($verificationUrl);

        Event::assertNotDispatched(Verified::class);
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_email_is_not_verified_with_invalid_user_id(): void
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => 123, 'hash' => sha1($user->email)],
        );

        $this->actingAs($user)->get($verificationUrl);

        Event::assertNotDispatched(Verified::class);
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_verified_user_is_redirected_to_dashboard_from_verification_prompt(): void
    {
        $user = User::factory()->create();

        Event::fake();

        $response = $this->actingAs($user)->get(route('verification.notice'));

        Event::assertNotDispatched(Verified::class);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_already_verified_user_visiting_verification_link_is_redirected_without_firing_event_again(): void
    {
        $user = User::factory()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );

        $this->actingAs($user)->get($verificationUrl)
            ->assertRedirect(route('dashboard', absolute: false).'?verified=1');

        Event::assertNotDispatched(Verified::class);
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_a_link_for_the_old_email_does_not_verify_a_new_one()
    {
        $user = User::factory()->unverified()->create();
        User::query()->whereKey($user->id)->update(['email' => 'new@example.com']);

        $this->assertFalse($user->markEmailAsVerified());
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_changing_the_email_discards_a_verification_that_finished_meanwhile()
    {
        $user = User::factory()->unverified()->create();
        User::query()->whereKey($user->id)->update(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => $user->name, 'email' => 'new@example.com', 'current_password' => 'password'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_sign_in_methods_cannot_be_added_until_the_email_is_verified()
    {
        $this->actingAs(User::factory()->unverified()->create())->withSession(['auth.password_confirmed_at' => time()]);

        $allowed = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => $route->named('passkey.registration-options', 'passkey.store', 'two-factor.enable', 'two-factor.confirm'))
            ->reject(fn (RoutingRoute $route): bool => $this->call($route->methods()[0], $route->uri())->isRedirect(route('verification.notice')))
            ->map(fn (RoutingRoute $route): string => $route->uri());

        $this->assertSame([], $allowed->values()->all());
    }

    /* @chisel-passkeys */
    public function test_a_password_reset_removes_passkeys_only_from_an_unverified_account()
    {
        foreach ([[User::factory()->unverified()->create(), 0], [User::factory()->create(), 1]] as [$user, $remaining]) {
            $user->passkeys()->create(['name' => 'Laptop', 'credential_id' => "cred-{$user->id}", 'credential' => ['id' => "cred-{$user->id}"]]);

            $this->post(route('password.update'), [
                'token' => Password::createToken($user),
                'email' => $user->email,
                'password' => 'a-new-password',
                'password_confirmation' => 'a-new-password',
            ])->assertSessionHasNoErrors();

            $this->assertSame($remaining, $user->passkeys()->count());
        }
    }
    /* @end-chisel-passkeys */
}
