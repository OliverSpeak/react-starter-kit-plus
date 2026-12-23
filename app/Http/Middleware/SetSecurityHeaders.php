<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Send the browser hardening headers for web pages.
 *
 * Scripts run only from this origin or with the per-request nonce that Vite and the layout put on their tags, so
 * injected markup cannot execute. Styles still allow inline because React sets style attributes. Referrers never
 * leave the site, so outbound links do not reveal which page a user came from. HSTS and upgrade-insecure-requests are
 * sent on HTTPS outside local; over plain HTTP the upgrade would point every asset at an HTTPS server that isn't there.
 * While Vite's dev server is running, its origin is allowed too. Laravel's debug error page uses inline scripts, so a
 * rendered exception keeps only frame-ancestors while debug is on.
 *
 * Appended after PreventFraming, so it runs first on the way out and its policy, which keeps frame-ancestors 'self',
 * is the one sent. A Content-Security-Policy that something earlier already set is left alone.
 */
final class SetSecurityHeaders
{
    private const string STRICT_TRANSPORT_SECURITY = 'max-age=63072000; includeSubDomains';

    private const string PERMISSIONS_POLICY = 'accelerometer=(), camera=(), display-capture=(), geolocation=(), gyroscope=(), '
        .'hid=(), magnetometer=(), microphone=(), payment=(), serial=(), usb=()';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $enforceHttps = $request->isSecure() && ! app()->environment('local');

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', self::PERMISSIONS_POLICY);
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($enforceHttps) {
            $response->headers->set('Strict-Transport-Security', self::STRICT_TRANSPORT_SECURITY);
        }

        if (! $response->headers->has('Content-Security-Policy')) {
            $isDebugErrorPage = config('app.debug') === true
                && property_exists($response, 'exception')
                && $response->exception !== null;

            $response->headers->set(
                'Content-Security-Policy',
                $isDebugErrorPage ? "frame-ancestors 'self'" : $this->contentSecurityPolicy($nonce, $enforceHttps),
            );
        }

        return $response;
    }

    /**
     * Build the Content-Security-Policy for a page rendered with the given nonce.
     */
    private function contentSecurityPolicy(string $nonce, bool $upgradeInsecureRequests): string
    {
        $devServer = $this->viteDevServerSources();

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", ...$devServer],
            'style-src' => ["'self'", "'unsafe-inline'", ...$devServer],
            'img-src' => ["'self'", 'data:', 'blob:', ...$devServer],
            'font-src' => ["'self'", 'data:', ...$devServer],
            'connect-src' => ["'self'", ...$devServer, ...$this->webSocketSources($devServer)],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'self'"],
        ];

        $policy = implode('; ', array_map(
            fn (string $directive, array $sources): string => $directive.' '.implode(' ', $sources),
            array_keys($directives),
            $directives,
        ));

        return $upgradeInsecureRequests ? $policy.'; upgrade-insecure-requests' : $policy;
    }

    /**
     * The Vite dev server's origin while it is running.
     *
     * @return list<string>
     */
    private function viteDevServerSources(): array
    {
        if (! Vite::isRunningHot()) {
            return [];
        }

        $origin = mb_trim((string) file_get_contents(Vite::hotFile()));

        return $origin === '' ? [] : [$origin];
    }

    /**
     * The WebSocket origins for Vite's hot reload, from its HTTP origins.
     *
     * @param  list<string>  $httpSources
     * @return list<string>
     */
    private function webSocketSources(array $httpSources): array
    {
        return array_map(
            fn (string $source) => Str::replaceStart('http', 'ws', $source),
            $httpSources,
        );
    }
}
