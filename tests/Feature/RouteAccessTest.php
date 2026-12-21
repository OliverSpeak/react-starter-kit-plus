<?php

namespace Tests\Feature;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

class RouteAccessTest extends TestCase
{
    /**
     * Routes anyone can reach without signing in, by name (or URI when unnamed), with why each one is public.
     *
     * Every other route must use the auth middleware, or guest for sign-in pages.
     * Add a route here only once a person has decided it should be public, and say why: the reason is what gets reviewed.
     */
    private const array PUBLIC_ROUTES = [
        'home' => 'The welcome page, shown before signing in.',
        'up' => 'The health check, called by load balancers and uptime monitors.',
        /* @chisel-passkeys */
        'well-known.passkeys' => 'Passkey endpoint discovery, read by browsers and password managers.',
        /* @end-chisel-passkeys */
    ];

    public function test_every_route_requires_sign_in_unless_it_is_listed_as_public()
    {
        $unprotected = collect(RouteFacade::getRoutes()->getRoutes())
            ->reject(fn (Route $route): bool => $this->usesMiddleware($route, Authenticate::class)
                || $this->usesMiddleware($route, RedirectIfAuthenticated::class))
            ->map($this->identify(...))
            ->diff(array_keys(self::PUBLIC_ROUTES))
            ->values()
            ->all();

        $this->assertSame([], $unprotected, 'These routes are reachable without signing in. Add the auth middleware, or, if a person has decided they are meant to be public, list them in RouteAccessTest::PUBLIC_ROUTES with the reason.');
    }

    public function test_every_listed_public_route_exists()
    {
        $routes = collect(RouteFacade::getRoutes()->getRoutes())->map($this->identify(...));

        $this->assertSame([], array_values(array_diff(array_keys(self::PUBLIC_ROUTES), $routes->all())), 'Remove routes that no longer exist from RouteAccessTest::PUBLIC_ROUTES.');
    }

    private function identify(Route $route): string
    {
        return $route->getName() ?? $route->uri();
    }

    /**
     * @param  class-string  $middleware
     */
    private function usesMiddleware(Route $route, string $middleware): bool
    {
        $aliases = $this->app->make(Kernel::class)->getMiddlewareAliases();

        foreach ($route->gatherMiddleware() as $name) {
            if (! is_string($name)) {
                continue;
            }

            $name = explode(':', $name, 2)[0];
            $class = $aliases[$name] ?? $name;

            if (is_string($class) && is_a($class, $middleware, true)) {
                return true;
            }
        }

        return false;
    }
}
