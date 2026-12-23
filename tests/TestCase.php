<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Illuminate\Testing\PendingCommand;
use Laravel\Fortify\Features;
use RuntimeException;

/**
 * Laravel says artisan() may return an exit code instead, so PHPStan would reject every chained expectation.
 *
 * @method PendingCommand artisan(string $command, array<string, mixed> $parameters = [])
 */
abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Process::preventStrayProcesses();
        Sleep::fake();
    }

    final public function createApplication(): Application
    {
        $app = parent::createApplication();

        $this->ensureTheDatabaseIsDisposable($app);

        return $app;
    }

    /**
     * "test" has to stand alone in the name, so app_test and testing pass but latest and contest don't.
     */
    protected static function isDisposableDatabase(string $database): bool
    {
        return $database === ':memory:'
            || preg_match('/(?<![a-z])test(s|ing)?(?![a-z])/i', pathinfo($database, PATHINFO_FILENAME)) === 1;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (Features::enabled($feature)) {
            return;
        }

        // Once Chisel has run, it has deleted the tests for every feature that wasn't chosen.
        // A test that is still here but disabled would stop guarding the feature without anyone noticing.
        if (! file_exists(base_path('chisel.php'))) {
            $this->fail("Fortify feature [{$feature}] is disabled, so this test can't run. Enable it in config/fortify.php, or delete this test if the feature was removed on purpose.");
        }

        $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
    }

    /**
     * RefreshDatabase wipes whichever database the tests connect to. A cached config
     * (php artisan config:cache) or an exported DB_* variable overrides phpunit.xml, so
     * refuse to start unless the database is in memory or named as a test database.
     */
    private function ensureTheDatabaseIsDisposable(Application $app): void
    {
        $connection = $app['config']->string('database.default');
        /** @var array<string, mixed> $config */
        $config = $app['config']->array("database.connections.{$connection}");

        if (filled($config['url'] ?? null)) {
            $config = (new ConfigurationUrlParser)->parseConfiguration($config);
        }

        $database = is_string($config['database'] ?? null) ? $config['database'] : '';

        if (self::isDisposableDatabase($database)) {
            return;
        }

        throw new RuntimeException("Tests refuse to run against the [{$connection}] database [{$database}], because RefreshDatabase would wipe it. Use an in-memory SQLite database or one with \"test\" as a separate word in its name, such as app_test. If you ran php artisan config:cache, run php artisan config:clear.");
    }
}
