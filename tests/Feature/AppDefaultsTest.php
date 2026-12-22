<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

class AppDefaultsTest extends TestCase
{
    public function test_models_are_strict()
    {
        $this->assertTrue(Model::preventsLazyLoading());
        $this->assertTrue(Model::preventsAccessingMissingAttributes());
        $this->assertTrue(Model::preventsSilentlyDiscardingAttributes());
    }

    public function test_relationships_are_eager_loaded_automatically()
    {
        $this->assertTrue(Model::isAutomaticallyEagerLoadingRelationships());
    }

    public function test_links_use_https_only_in_production()
    {
        $this->assertStringStartsWith('http://', route('login'));

        $this->app->detectEnvironment(fn () => 'production');
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('https://', route('login'));
    }

    public function test_pages_prefetch_the_other_pages_assets()
    {
        $this->get(route('login'))->assertSeeHtml('fragment.append(makeLink(asset))');
    }
}
