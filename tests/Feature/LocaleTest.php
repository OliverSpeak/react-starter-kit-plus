<?php

declare(strict_types=1);

namespace Tests\Feature;

use Inertia\Support\Header;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class LocaleTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['APP_LOCALES']);

        parent::tearDown();
    }

    public function test_app_locales_limits_the_supported_locales_and_always_keeps_the_default(): void
    {
        $this->assertSame(['en', 'ja'], $this->supportedLocales());

        $_SERVER['APP_LOCALES'] = 'en';
        $this->assertSame(['en'], $this->supportedLocales());

        $_SERVER['APP_LOCALES'] = 'ja';
        $this->assertSame(['en', 'ja'], $this->supportedLocales());
    }

    public function test_the_browser_language_is_used_when_it_is_supported(): void
    {
        $this->withHeaders(['Accept-Language' => 'ja'])
            ->get(route('home'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('currentLocale', 'ja')
                ->has('supportedLocales', 2));
    }

    public function test_a_single_supported_locale_ignores_the_browser_cookie_and_switch_request(): void
    {
        config(['locale.supported' => ['en' => ['name' => 'English', 'native' => 'English']]]);

        $this->withHeaders(['Accept-Language' => 'ja'])
            ->withUnencryptedCookie('locale', 'ja')
            ->get(route('home'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('currentLocale', 'en')
                ->has('supportedLocales', 1));

        $this->put(route('locale.update'), ['locale' => 'ja'])
            ->assertSessionHasErrors('locale');
    }

    public function test_translations_are_sent_once_and_again_when_the_language_changes(): void
    {
        $page = $this->withUnencryptedCookie('locale', 'en')
            ->get(route('home'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('translations.common.save', 'Save'))
            ->inertiaPage();

        $visit = array_filter([
            Header::INERTIA => 'true',
            Header::VERSION => $page['version'],
            Header::EXCEPT_ONCE_PROPS => 'translations:en',
        ]);

        $this->get(route('home'), $visit)
            ->assertOk()
            ->assertJsonMissingPath('props.translations')
            ->assertJsonPath('onceProps.translations:en.prop', 'translations');

        $this->withUnencryptedCookie('locale', 'ja')
            ->get(route('home'), $visit)
            ->assertOk()
            ->assertJsonPath('props.translations.common.save', '保存')
            ->assertJsonPath('onceProps.translations:ja.prop', 'translations');
    }

    /**
     * Read config/locale.php afresh, so it sees the current APP_LOCALES.
     *
     * @return list<int|string>
     */
    private function supportedLocales(): array
    {
        $config = require config_path('locale.php');
        $this->assertIsArray($config);

        $supported = $config['supported'] ?? null;
        $this->assertIsArray($supported);

        return array_keys($supported);
    }
}
