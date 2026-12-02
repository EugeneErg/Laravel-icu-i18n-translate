<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

/**
 * The translator's tables on a connection of their own (config icu-i18n.connection).
 *
 * @internal
 */
final class ConnectionTest extends RepositoryTestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        // the default connection kept only the migrations table: the next test migrates it again
        RefreshDatabaseState::$migrated = false;
    }

    #[Test]
    public function tablesAndRowsLiveOnTheConfiguredConnection(): void
    {
        $this->assertTrue(Schema::connection('translations')->hasTable('icu_i18n_groups'));
        $this->assertFalse(Schema::connection('testing')->hasTable('icu_i18n_groups'), 'the default connection has none');

        $translator = $this->application()->make(Translator::class);
        $this->assertSame('Привет', $translator->translateText('Hello', 'ru', 'en'));

        $this->assertSame(1, DB::connection('translations')->table('icu_i18n_groups')->count());
        $this->assertSame(2, DB::connection('translations')->table('icu_i18n_translates')->count());
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);
        $app['config']->set('database.connections.translations', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('icu-i18n.connection', 'translations');
        $app->singleton(TranslatorInterface::class . '[]', static fn (): array => [new DictionaryTranslator(['Hello' => 'Привет'])]);
    }
}
