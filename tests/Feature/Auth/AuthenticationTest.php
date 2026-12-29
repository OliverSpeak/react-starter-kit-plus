<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get(route('login'));

        $response->assertOk();
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    /* @chisel-2fa */
    public function test_users_with_two_factor_enabled_are_redirected_to_two_factor_challenge()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }
    /* @end-chisel-2fa */

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5("loginuser:{$user->id}|127.0.0.1"), amount: 5);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertTooManyRequests();
    }

    public function test_an_email_sent_as_a_list_is_rejected()
    {
        $response = $this->post(route('login.store'), [
            'email' => ['test@example.com'],
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_one_address_is_rate_limited_across_accounts()
    {
        foreach (range(1, 20) as $attempt) {
            $this->post(route('login.store'), [
                'email' => "sprayed-{$attempt}@example.com",
                'password' => 'wrong-password',
            ])->assertRedirect();
        }

        $response = $this->post(route('login.store'), [
            'email' => 'sprayed-21@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertTooManyRequests();
    }

    public function test_session_is_signed_out_after_the_password_changes_elsewhere()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();

        $user->forceFill(['password' => 'changed-elsewhere'])->save();
        $response = $this->get(route('profile.edit'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_session_cookie_is_secure_outside_local()
    {
        $response = $this->get(route('login'));

        $this->assertTrue($response->getCookie(config()->string('session.cookie'), decrypt: false)?->isSecure());
    }

    public function test_pages_ask_the_browser_to_encrypt_history()
    {
        $response = $this->actingAs(User::factory()->create())->get(route('profile.edit'));

        $response->assertInertia(function (Assert $page) {
            $this->assertTrue($page->toArray()['encryptHistory'] ?? false);

            return $page;
        });
    }

    public function test_the_page_after_logout_clears_browser_history()
    {
        $this->actingAs(User::factory()->create());

        $response = $this->followingRedirects()->post(route('logout'));

        $this->assertGuest();
        $response->assertInertia(function (Assert $page) {
            $this->assertTrue($page->toArray()['clearHistory'] ?? false);

            return $page;
        });
    }

    public function test_the_login_page_clears_browser_history()
    {
        $this->get(route('login'))->assertInertia(function (Assert $page) {
            $this->assertTrue($page->toArray()['clearHistory'] ?? false);

            return $page;
        });
    }
}
