<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\LaravelIcuI18nTranslate\Providers\ServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Orchestra\Testbench\TestCase;

/**
 * @internal
 */
abstract class RepositoryTestCase extends TestCase
{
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
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/Migrations');

        // The last migration uses a raw SQL UNIQUE INDEX that is SQLite-compatible.
    }
}
