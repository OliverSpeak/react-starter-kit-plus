<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CurrentPasswordLimitTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Each form that checks the current password: method, route, other fields and the field holding the password.
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, string>, 3: string}>
     */
    public static function formsThatCheckThePassword(): array
    {
        return [
            'password confirmation' => ['POST', 'password.confirm.store', [], 'password'],
            'password change' => ['PUT', 'user-password.update', ['password' => 'new-password', 'password_confirmation' => 'new-password'], 'current_password'],
            'email change' => ['PATCH', 'profile.update', ['name' => 'Test User', 'email' => 'new@example.com'], 'current_password'],
            'account deletion' => ['DELETE', 'profile.destroy', [], 'password'],
        ];
    }

    /**
     * @param  array<string, string>  $fields
     */
    #[DataProvider('formsThatCheckThePassword')]
    public function test_password_guesses_are_limited(string $method, string $route, array $fields, string $passwordField): void
    {
        $this->actingAs(User::factory()->create());

        foreach (range(1, 6) as $guess) {
            $this->call($method, route($route), [...$fields, $passwordField => "wrong-{$guess}"])
                ->assertSessionHasErrors($passwordField);
        }

        $this->call($method, route($route), [...$fields, $passwordField => 'password'])->assertTooManyRequests();
    }

    public function test_the_forms_share_one_limit(): void
    {
        $this->actingAs(User::factory()->create());
        $forms = array_values(self::formsThatCheckThePassword());

        foreach (range(0, 5) as $guess) {
            [$method, $route, $fields, $passwordField] = $forms[$guess % count($forms)];

            $this->call($method, route($route), [...$fields, $passwordField => 'wrong-password'])
                ->assertSessionHasErrors($passwordField);
        }

        foreach ($forms as [$method, $route, $fields, $passwordField]) {
            $this->call($method, route($route), [...$fields, $passwordField => 'password'])->assertTooManyRequests();
        }
    }

    public function test_changing_only_the_name_is_not_limited(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (range(1, 10) as $change) {
            $this->patch(route('profile.update'), ['name' => "Name {$change}", 'email' => $user->email])
                ->assertRedirect(route('profile.edit'));
        }

        $this->assertSame('Name 10', $user->refresh()->name);
    }
}
