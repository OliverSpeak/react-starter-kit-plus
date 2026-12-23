<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\LogoutResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

final class FortifyServiceProvider extends ServiceProvider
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
        $this->app->booted(fn () => $this->throttleGuestAccountForms());
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by($request->session()->get('login.id')));

        RateLimiter::for('login', fn (Request $request): array => [
            // Keyed by the account, not the text typed: some databases match an email spelled in several ways.
            Limit::perMinute(5)->by(resolve(LoginRateLimiter::class)->throttleKeyFor($request)),
            Limit::perMinute(20)->by('ip|'.$request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request): array => [
            Limit::perMinute(10)->by('attempts|'.$request->ip()),
            // Registering signs the visitor in, so this counts accounts created and not mistakes on the form.
            Limit::perHour(10)->by($request->ip())->after(fn () => Auth::check()),
        ]);

        // Shared by every form that checks the signed-in user's password, so guesses can't be spread across them.
        RateLimiter::for('current-password', fn (Request $request) => $request->anyFilled(['current_password', 'password'])
            ? Limit::perMinute(6)->by($request->user()?->getAuthIdentifier())
            : Limit::none());

        RateLimiter::for('password-reset-link', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('passkeys', fn (Request $request) => Limit::perMinute(10)->by(
            ($request->string('credential.id')->value() ?: $request->session()->getId()).'|'.$request->ip(),
        ));
    }

    /**
     * Throttle the guest forms Fortify registers without a limiter, so bots cannot create accounts or send reset
     * mail in bulk. Fortify names its routes after adding them, so the name lookups are refreshed first.
     */
    private function throttleGuestAccountForms(): void
    {
        $routes = Route::getRoutes();
        $routes->refreshNameLookups();

        $routes->getByName('register.store')?->middleware('throttle:register');
        $routes->getByName('password.email')?->middleware('throttle:password-reset-link');
    }
}
