<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

final class CsrfProtectionTest extends TestCase
{
    /**
     * State-changing web routes that may be called without a CSRF token, such as webhooks, with why each one is exempt.
     *
     * Add a route here (by name, or URI when unnamed) only together with its preventRequestForgery(except: ...) entry,
     * once a person has decided it should be exempt, and say why: the reason is what gets reviewed.
     *
     * @var array<string, string>
     */
    private static array $exemptRoutes = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Laravel skips the CSRF check while running tests; this keeps it on.
        $this->app->bind(PreventRequestForgery::class, fn (Application $app): PreventRequestForgery => new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
    }

    public function test_a_request_with_the_session_token_passes_the_check(): void
    {
        $this->withSession(['_token' => 'session-token'])
            ->post(route('logout'), ['_token' => 'session-token'])
            ->assertRedirect();
    }

    public function test_every_state_changing_web_route_rejects_a_request_without_a_token(): void
    {
        $unprotected = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => in_array('web', $route->gatherMiddleware(), true))
            ->reject(fn (Route $route): bool => array_key_exists($route->getName() ?? $route->uri(), self::$exemptRoutes))
            ->flatMap(fn (Route $route): array => collect($route->methods())
                ->diff(['GET', 'HEAD', 'OPTIONS'])
                ->map(fn (string $method): string => "{$method} /".preg_replace('/\{[^}]+\}/', '1', $route->uri()))
                ->all())
            ->reject(fn (string $request): bool => $this->call(...explode(' ', $request, 2))->getStatusCode() === 419)
            ->values()
            ->all();

        $this->assertSame([], $unprotected, 'These requests were accepted without a CSRF token. Remove them from preventRequestForgery(except: ...), or, if a person has decided they should be exempt, list them in CsrfProtectionTest::$exemptRoutes with the reason.');
    }
}
