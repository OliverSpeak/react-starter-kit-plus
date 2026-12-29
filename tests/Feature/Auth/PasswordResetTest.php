<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::resetPasswords());
    }

    public function test_reset_password_link_screen_can_be_rendered()
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
    }

    public function test_reset_password_link_can_be_requested()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_link_requests_are_rate_limited_per_address()
    {
        Notification::fake();
        RateLimiter::increment(md5('password-reset-link127.0.0.1'), amount: 5);

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])->assertTooManyRequests();

        Notification::assertNothingSent();
    }

    public function test_password_resets_are_rate_limited_per_address()
    {
        RateLimiter::increment(md5('password-reset127.0.0.1'), amount: 10);

        $this->post(route('password.update'))->assertTooManyRequests();
    }

    public function test_requests_that_have_only_started_count_towards_a_limit()
    {
        RateLimiter::increment(md5('password-reset127.0.0.1').':started', amount: 10);

        $this->post(route('password.update'))->assertTooManyRequests();
    }

    public function test_reset_password_screen_can_be_rendered()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) {
            $response = $this->get(route('password.reset', $notification->token));

            $response->assertOk();

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $response = $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }

    public function test_password_cannot_be_reset_with_invalid_token(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);

        $response->assertSessionHasErrors('email');
    }

    public function test_untrusted_host_is_refused_outside_local()
    {
        $this->app['env'] = 'production';

        try {
            $response = $this->get('http://attacker.example'.route('password.request', absolute: false));
        } finally {
            $this->app['env'] = 'testing';
            Request::setTrustedHosts([]);
        }

        $response->assertBadRequest();
    }

    public function test_subdomains_of_the_app_url_are_refused_outside_local()
    {
        $this->app['env'] = 'production';

        try {
            $response = $this->get(str_replace('://', '://attacker.', route('password.request')));
        } finally {
            $this->app['env'] = 'testing';
            Request::setTrustedHosts([]);
        }

        $response->assertBadRequest();
    }

    public function test_app_url_host_is_served_outside_local()
    {
        $this->app['env'] = 'production';

        try {
            $response = $this->get(route('password.request'));
        } finally {
            $this->app['env'] = 'testing';
            Request::setTrustedHosts([]);
        }

        $response->assertOk();
    }
}
