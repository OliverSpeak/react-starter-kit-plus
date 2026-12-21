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
     * Routes anyone can reach without signing in, by name (or URI when unnamed).
     *
     * Every other route must use the auth middleware, or guest for sign-in pages.
     * Add a route here only once you have decided it should be public.
     */
    private const array PUBLIC_ROUTES = [
        'home',
        // Guests choose a language too.
        'locale.update',
        'up',
        /* @chisel-passkeys */
        'well-known.passkeys',
        /* @end-chisel-passkeys */
    ];

    public function test_every_route_requires_sign_in_unless_it_is_listed_as_public()
    {
        $unprotected = collect(RouteFacade::getRoutes()->getRoutes())
            ->reject(fn (Route $route): bool => $this->usesMiddleware($route, Authenticate::class)
                || $this->usesMiddleware($route, RedirectIfAuthenticated::class))
            ->map($this->identify(...))
            ->diff(self::PUBLIC_ROUTES)
            ->values()
            ->all();

        $this->assertSame([], $unprotected, 'These routes are reachable without signing in. Add the auth middleware, or list them in RouteAccessTest::PUBLIC_ROUTES if they are meant to be public.');
    }

    public function test_every_listed_public_route_exists()
    {
        $routes = collect(RouteFacade::getRoutes()->getRoutes())->map($this->identify(...));

        $this->assertSame([], array_values(array_diff(self::PUBLIC_ROUTES, $routes->all())), 'Remove routes that no longer exist from RouteAccessTest::PUBLIC_ROUTES.');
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
