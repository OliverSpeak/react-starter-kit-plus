<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use Tests\TestCase;

final class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_accounts_created_are_rate_limited_per_address(): void
    {
        RateLimiter::increment(md5('register127.0.0.1'), amount: 10);

        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertTooManyRequests();
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }

    public function test_only_created_accounts_count_towards_the_hourly_limit(): void
    {
        $details = ['name' => 'Test User', 'email' => 'test@example.com', 'password' => 'password'];

        $this->post(route('register.store'), [...$details, 'password_confirmation' => 'typo'])
            ->assertSessionHasErrors('password');
        $this->assertSame(0, RateLimiter::attempts(md5('register127.0.0.1')));

        $this->post(route('register.store'), [...$details, 'password_confirmation' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticated();
        $this->assertSame(1, RateLimiter::attempts(md5('register127.0.0.1')));
    }

    public function test_registration_attempts_are_rate_limited_for_a_minute(): void
    {
        foreach (range(1, 10) as $attempt) {
            $this->post(route('register.store'))->assertSessionHasErrors('email');
        }

        $this->post(route('register.store'))->assertTooManyRequests();

        $this->travel(61)->seconds();

        $this->post(route('register.store'))->assertSessionHasErrors('email');
    }
}
