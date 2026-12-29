<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes a login that is waiting for its two-factor code start again if the password has changed since.
 *
 * Fortify remembers only whose login it is, so one started with an old password could otherwise still be finished.
 */
class RejectOutdatedTwoFactorLogin
{
    private const SESSION_KEY = 'login.password_fingerprint';

    public static function remember(TwoFactorAuthenticationChallenged $event): void
    {
        session()->put(self::SESSION_KEY, self::fingerprint($event->user));
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = User::query()->whereKey($request->session()->get('login.id'))->first();

        if ($user === null || $request->session()->get(self::SESSION_KEY) !== self::fingerprint($user)) {
            $request->session()->forget('login');
        }

        return $next($request);
    }

    private static function fingerprint(User $user): string
    {
        return hash('sha256', $user->getAuthPassword());
    }
}
