<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\LaravelIcuI18nTranslate\Providers\ServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Orchestra\Testbench\TestCase;

use function is_string;

use const PHP_URL_SCHEME;

/**
 * @internal
 */
abstract class RepositoryTestCase extends TestCase
{
    // the service provider loads the migrations; RefreshDatabase runs them once and wraps each test in a transaction
    use RefreshDatabase;

    /**
     * The application of the running test (never null inside a test).
     */
    protected function application(): Application
    {
        return $this->app ?? throw new LogicException('The application is not booted.');
    }

    protected function getPackageProviders($app): array
    {
        return [ServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('database.default', 'testing');
        // SQLite in memory, or a server: DB_TEST_URL=pgsql://user:password@127.0.0.1/db
        $url = getenv('DB_TEST_URL');
        $app['config']->set('database.connections.testing', is_string($url) && $url !== '' ? ['driver' => (string) parse_url($url, PHP_URL_SCHEME), 'url' => $url, 'prefix' => ''] : [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
    }
}
