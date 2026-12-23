<?php

namespace Tests\Feature;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Contracts\Http\Kernel;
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
        'locale.update' => 'The language switch, since guests choose a language too.',
        'up' => 'The health check, called by load balancers and uptime monitors.',
        /* @chisel-passkeys */
        'well-known.passkeys' => 'Passkey endpoint discovery, read by browsers and password managers.',
        /* @end-chisel-passkeys */
    ];

    public function test_every_route_requires_sign_in_unless_it_is_listed_as_public()
    {
        $this->assertSame([], $this->unlistedPublicRoutes(), 'These routes are reachable without signing in. Add the auth middleware, or, if a person has decided they are meant to be public, list them in RouteAccessTest::PUBLIC_ROUTES with the reason.');
    }

    public function test_a_route_that_opts_out_of_its_groups_auth_middleware_counts_as_public()
    {
        RouteFacade::middleware('auth')->group(function () {
            RouteFacade::get('/_route-access-test/protected', fn () => 'ok');
            RouteFacade::get('/_route-access-test/opted-out', fn () => 'ok')->withoutMiddleware('auth');
        });

        $public = $this->unlistedPublicRoutes();

        $this->assertContains('_route-access-test/opted-out', $public);
        $this->assertNotContains('_route-access-test/protected', $public);
    }

    public function test_every_listed_public_route_exists()
    {
        $routes = collect(RouteFacade::getRoutes()->getRoutes())->map($this->identify(...));

        $this->assertSame([], array_values(array_diff(array_keys(self::PUBLIC_ROUTES), $routes->all())), 'Remove routes that no longer exist from RouteAccessTest::PUBLIC_ROUTES.');
    }

    /**
     * @return array<int, string>
     */
    private function unlistedPublicRoutes(): array
    {
        // Resolving the HTTP kernel gives the router its middleware aliases and groups.
        $this->app->make(Kernel::class);

        return collect(RouteFacade::getRoutes()->getRoutes())
            ->reject(fn (Route $route): bool => $this->usesMiddleware($route, Authenticate::class)
                || $this->usesMiddleware($route, RedirectIfAuthenticated::class))
            ->map($this->identify(...))
            ->diff(array_keys(self::PUBLIC_ROUTES))
            ->values()
            ->all();
    }

    private function identify(Route $route): string
    {
        return $route->getName() ?? $route->uri();
    }

    /**
     * Whether the middleware runs for the route, with aliases and groups resolved and withoutMiddleware() applied.
     *
     * @param  class-string  $middleware
     */
    private function usesMiddleware(Route $route, string $middleware): bool
    {
        foreach (RouteFacade::gatherRouteMiddleware($route) as $name) {
            if (is_string($name) && is_a(explode(':', $name, 2)[0], $middleware, true)) {
                return true;
            }
        }

        return false;
    }
}
