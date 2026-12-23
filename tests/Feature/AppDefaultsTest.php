<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

final class AppDefaultsTest extends TestCase
{
    public function test_models_are_strict(): void
    {
        $this->assertTrue(Model::preventsLazyLoading());
        $this->assertTrue(Model::preventsAccessingMissingAttributes());
        $this->assertTrue(Model::preventsSilentlyDiscardingAttributes());
    }

    public function test_relationships_are_eager_loaded_automatically(): void
    {
        $this->assertTrue(Model::isAutomaticallyEagerLoadingRelationships());
    }

    public function test_links_use_https_only_in_production(): void
    {
        $this->assertStringStartsWith('http://', route('login'));

        $this->app->detectEnvironment(fn (): string => 'production');
        new AppServiceProvider($this->app)->boot();

        $this->assertStringStartsWith('https://', route('login'));
    }

    public function test_production_passwords_need_length_but_no_particular_characters(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        Http::fake(['api.pwnedpasswords.com/*' => Http::response()]);

        $this->assertTrue($this->acceptsPassword('cleft unstable marbled gown refinery dweller'));
        $this->assertTrue($this->acceptsPassword('fifteen letters'));
        $this->assertFalse($this->acceptsPassword('fourteen chars'));
    }

    public function test_production_passwords_cannot_be_in_a_known_leak(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        $leaked = 'passwordpassword';
        Http::fake(['api.pwnedpasswords.com/*' => Http::response(mb_strtoupper(mb_substr(sha1($leaked), 5)).':50572')]);

        $this->assertFalse($this->acceptsPassword($leaked));
        $this->assertTrue($this->acceptsPassword('cleft unstable marbled gown refinery dweller'));
    }

    public function test_pages_prefetch_the_other_pages_assets(): void
    {
        $this->get(route('login'))->assertSeeHtml('fragment.append(makeLink(asset))');
    }

    private function acceptsPassword(string $password): bool
    {
        return Validator::make(['password' => $password], ['password' => Password::default()])->passes();
    }
}
