<?php

namespace App\Providers;

/* @chisel-registration */

use App\Actions\Fortify\CreateNewUser;
/* @end-chisel-registration */
use App\Actions\Fortify\ResetUserPassword;
/* @chisel-2fa */
use App\Http\Middleware\RejectOutdatedTwoFactorLogin;
/* @end-chisel-2fa */
use App\Http\Responses\LogoutResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
/* @chisel-2fa */
use Illuminate\Support\Facades\Event;
/* @end-chisel-2fa */
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
/* @chisel-2fa */
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
/* @end-chisel-2fa */
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        /* @chisel-2fa */
        Event::listen(TwoFactorAuthenticationChallenged::class, RejectOutdatedTwoFactorLogin::remember(...));
        /* @end-chisel-2fa */
        $this->app->booted(fn () => $this->protectFortifyRoutes());
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        /* @chisel-registration */
        Fortify::createUsersUsing(CreateNewUser::class);
        /* @end-chisel-registration */
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(function (Request $request) {
            // A session can also end without a logout, when it expires or the password changes elsewhere.
            Inertia::clearHistory();

            return Inertia::render('auth/login', [
                'canResetPassword' => Features::enabled(Features::resetPasswords()),
                'status' => $request->session()->get('status'),
            ]);
        });

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        /* @chisel-email-verification */
        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));
        /* @end-chisel-email-verification */

        /* @chisel-registration */
        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));
        /* @end-chisel-registration */

        /* @chisel-2fa */
        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));
        /* @end-chisel-2fa */

        /* @chisel-password-confirmation */
        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
        /* @end-chisel-password-confirmation */
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        /* @chisel-2fa */
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
        /* @end-chisel-2fa */

        RateLimiter::for('login', function (Request $request) {
            return [
                // Keyed by the account, not the text typed: some databases match an email spelled in several ways.
                // Adding the address stops anyone locking the owner out.
                Limit::perMinute(5)->by(app(LoginRateLimiter::class)->throttleKeyFor($request)),
                Limit::perMinute(20)->by('ip|'.$request->ip()),
            ];
        });

        /* @chisel-registration */
        RateLimiter::for('register', function (Request $request) {
            return [
                Limit::perMinute(10)->by('attempts|'.$request->ip()),
                // Registering signs the visitor in, so this counts accounts created and not mistakes on the form.
                Limit::perHour(10)->by($request->ip())->after(fn () => Auth::check()),
            ];
        });
        /* @end-chisel-registration */

        // Shared by every form that checks the signed-in user's password, so guesses can't be spread across them.
        RateLimiter::for('current-password', function (Request $request) {
            return $request->anyFilled(['current_password', 'password'])
                ? Limit::perMinute(6)->by($request->user()?->getAuthIdentifier())
                : Limit::none();
        });

        RateLimiter::for('password-reset-link', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        /* @chisel-passkeys */
        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->string('credential.id')->value() ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
        /* @end-chisel-passkeys */
    }

    /**
     * Add the middleware Fortify's own routes lack. Fortify names its routes after adding them, so the name lookups
     * are refreshed first.
     */
    private function protectFortifyRoutes(): void
    {
        $routes = Route::getRoutes();
        $routes->refreshNameLookups();

        /* @chisel-registration */
        $routes->getByName('register.store')?->middleware('throttle:register');
        /* @end-chisel-registration */
        $routes->getByName('password.email')?->middleware('throttle:password-reset-link');
        $routes->getByName('password.update')?->middleware('throttle:password-reset');

        /* @chisel-2fa */
        $routes->getByName('two-factor.login.store')?->middleware(RejectOutdatedTwoFactorLogin::class);
        /* @end-chisel-2fa */

        /* @chisel-email-verification */
        // Otherwise someone could register with another person's address and leave themselves a way in for when its
        // owner claims the account.
        foreach (['passkey.registration-options', 'passkey.store', 'two-factor.enable', 'two-factor.confirm'] as $name) {
            $routes->getByName($name)?->middleware('verified');
        }
        /* @end-chisel-email-verification */
    }
}
