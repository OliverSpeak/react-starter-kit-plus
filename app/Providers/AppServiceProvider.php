<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::shouldBeStrict();
        Model::automaticallyEagerLoadRelationships();

        URL::forceHttps(app()->isProduction());

        if (app()->isProduction()) {
            URL::useOrigin(config()->string('app.url'));
        }

        // Without this, a passkey name or other user text in an email can add links to it.
        Markdown::withSecuredEncoding();

        Vite::useAggressivePrefetching();

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Rules about which characters to use reject strong passphrases but accept "Password123!",
        // so ask for length and check known leaks instead, as NIST SP 800-63B does.
        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(15)->uncompromised()
            : null,
        );
    }
}
