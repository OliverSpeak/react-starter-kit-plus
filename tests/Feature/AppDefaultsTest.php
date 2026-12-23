<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Database\Eloquent\Model;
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

    public function test_pages_prefetch_the_other_pages_assets(): void
    {
        $this->get(route('login'))->assertSeeHtml('fragment.append(makeLink(asset))');
    }
}
