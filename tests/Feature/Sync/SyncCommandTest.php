<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\MarkupFormatterInterface;
use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\JsonFormatterIcuI18nTranslator\JsonFormatter;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\LaravelSyntax;
use EugeneErg\PhpArrayFormatterIcuI18nTranslator\PhpArrayFormatter;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\RepositoryTestCase;

/**
 * php artisan i18n:sync on a lang/ folder of its own.
 *
 * @internal
 */
final class SyncCommandTest extends RepositoryTestCase
{
    private string $lang = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->lang = sys_get_temp_dir() . '/i18n-sync-' . uniqid();
        File::makeDirectory($this->lang . '/en/admin', 0o777, true);
        File::put($this->lang . '/en/messages.php', "<?php\n\nreturn ['hello' => 'Hello', 'bye' => 'Bye', 'nested' => ['save' => 'Save']];\n");
        File::put($this->lang . '/en/admin/users.php', "<?php\n\nreturn ['title' => 'Users'];\n");
        File::put($this->lang . '/en.json', '{"Open": "Open"}');
        $this->application()->useLangPath($this->lang);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->lang);
        parent::tearDown();
    }

    #[Test]
    public function createsTheFilesOfEveryLanguage(): void
    {
        $this->command('i18n:sync')
            ->expectsOutputToContain('created   ' . $this->lang . '/ru/messages.php (3 machine)')
            ->expectsOutputToContain('3 file(s) written; 5 text(s) by a provider to review (--show-machine).')
            ->assertSuccessful();

        $this->assertSame(['hello' => 'Привет', 'bye' => 'Пока', 'nested' => ['save' => 'Сохранить']], $this->php('ru/messages.php'));
        $this->assertSame(['title' => 'Пользователи'], $this->php('ru/admin/users.php'));
        $this->assertSame(['Open' => 'Открыть'], json_decode(File::get($this->lang . '/ru.json'), true));
        $this->assertFileDoesNotExist($this->lang . '/en/en.json');
    }

    #[Test]
    public function aTranslationThatCannotBeALaravelLineIsLeftOutAndTheCommandFails(): void
    {
        // "|" splits a Laravel line: the translation of "Save" has no form there
        $this->app?->singleton(FormatterInterface::class . '[]', static fn (): array => ['php' => new PhpArrayFormatter(new LaravelSyntax()), 'json' => new JsonFormatter(new LaravelSyntax())]);
        $this->app?->singleton(TranslatorInterface::class . '[]', static fn (): array => [new DictionaryTranslator([
            'Hello' => 'Привет', 'Bye' => 'Пока', 'Save' => 'Сохранить | Записать', 'Users' => 'Пользователи', 'Open' => 'Открыть',
        ])]);

        $this->command('i18n:sync', ['--locale' => ['ru']])
            ->expectsOutputToContain('Not written: nested.save of ')
            ->expectsOutputToContain('1 translation(s) were left out')
            ->assertFailed();

        $this->assertSame(['hello' => 'Привет', 'bye' => 'Пока', 'nested' => []], $this->php('ru/messages.php'));
        $this->assertSame(['title' => 'Пользователи'], $this->php('ru/admin/users.php'), 'the other files are written');
    }

    #[Test]
    public function keepsWhatAPersonWroteAndTranslatesOnlyWhatIsMissing(): void
    {
        File::makeDirectory($this->lang . '/ru');
        File::put($this->lang . '/ru/messages.php', "<?php\n\nreturn ['hello' => 'Здравствуйте'];\n");

        $this->command('i18n:sync', ['--show-machine' => true])
            ->expectsOutputToContain('updated   ' . $this->lang . '/ru/messages.php (2 machine)')
            ->expectsOutputToContain('bye, nested.save')
            ->assertSuccessful();

        $this->assertSame(['hello' => 'Здравствуйте', 'bye' => 'Пока', 'nested' => ['save' => 'Сохранить']], $this->php('ru/messages.php'));
    }

    #[Test]
    public function anExistingFileKeepsItsCommentsAndOrder(): void
    {
        File::makeDirectory($this->lang . '/ru');
        File::put($this->lang . '/ru/messages.php', "<?php\n\n// Проверено\nreturn [\n    'bye' => 'До встречи', // согласовано\n    'old' => 'Старое',\n    'hello' => 'Здравствуйте',\n];\n");

        $this->command('i18n:sync', ['--locale' => ['ru']])->assertSuccessful();

        $this->assertSame(
            "<?php\n\n// Проверено\nreturn [\n    'bye' => 'До встречи', // согласовано\n    'hello' => 'Здравствуйте',\n    'nested' => [\n        'save' => 'Сохранить',\n    ],\n];\n",
            File::get($this->lang . '/ru/messages.php'),
        );
    }

    #[Test]
    public function aFormatThatCannotWriteOverAFileWritesItAnew(): void
    {
        $plain = new class() implements FormatterInterface {
            public function languages(): FileLanguages
            {
                return FileLanguages::One;
            }

            public function parse(string $content, string $locale): TranslationFile
            {
                return (new JsonFormatter())->parse($content, $locale);
            }

            public function format(TranslationFile $file): string
            {
                return (new JsonFormatter())->format($file);
            }
        };
        $this->application()->singleton(FormatterInterface::class . '[]', static fn (): array => ['php' => new PhpArrayFormatter(), 'json' => $plain]);
        File::put($this->lang . '/ru.json', '{"Old": "Старое", "Open": "Открой"}');

        $this->command('i18n:sync', ['--locale' => ['ru']])->assertSuccessful();

        $this->assertSame("{\n    \"Open\": \"Открой\"\n}\n", File::get($this->lang . '/ru.json'));
    }

    #[Test]
    public function aSecondRunChangesNothingAndStillKnowsTheMachineTexts(): void
    {
        $this->command('i18n:sync')->assertSuccessful();

        $this->command('i18n:sync', ['--locale' => ['ru']])
            ->expectsOutputToContain('unchanged ' . $this->lang . '/ru/messages.php (3 machine)')
            ->expectsOutputToContain('0 file(s) written; 5 text(s) by a provider')
            ->assertSuccessful();
    }

    #[Test]
    public function theGlossaryIsKeptAndItsWordsAreTranslatedAgain(): void
    {
        $this->command('i18n:sync')->assertSuccessful();
        $this->application()['config']->set('icu-i18n.glossary', ['keep' => ['Save']]);
        $this->application()->forgetInstance(Translator::class);

        $this->command('i18n:sync')->assertSuccessful();
        $this->assertSame(['save' => 'Сохранить'], $this->php('ru/messages.php')['nested'] ?? null, 'what is translated stays');

        $this->command('i18n:sync', ['--retranslate' => ['save']])
            ->expectsOutputToContain('Translated again: 1.')
            ->assertSuccessful();
        $this->assertSame(['save' => 'Save'], $this->php('ru/messages.php')['nested'] ?? null);
    }

    #[Test]
    public function aContextIsGivenByTheKeysOfLaravel(): void
    {
        File::put($this->lang . '/en/admin/orders.php', "<?php\n\nreturn ['open' => 'Open', 'status' => ['open' => 'Open']];\n");
        $this->application()['config']->set('icu-i18n.contexts', ['admin/orders.status.*' => 'state of an order', 'orders.*' => 'a typo']);

        $this->command('i18n:sync')
            ->expectsOutputToContain('No message has these keys of the contexts: orders.*.')
            ->assertSuccessful();

        $this->assertDatabaseHas('icu_i18n_groups', ['original_pattern' => 'Open', 'context' => 'state of an order']);
        $this->assertDatabaseHas('icu_i18n_groups', ['original_pattern' => 'Open', 'context' => null]);
    }

    #[Test]
    public function aMessageOfTheSourceThatCannotBeReadIsReported(): void
    {
        $markup = new class() implements MarkupFormatterInterface {
            public function markup(): Markup
            {
                return new Markup();
            }

            public function languages(): FileLanguages
            {
                return FileLanguages::One;
            }

            public function parse(string $content, string $locale): TranslationFile
            {
                return (new JsonFormatter())->parse($content, $locale);
            }

            public function format(TranslationFile $file): string
            {
                return (new JsonFormatter())->format($file);
            }
        };
        $this->application()->singleton(FormatterInterface::class . '[]', static fn (): array => ['php' => new PhpArrayFormatter(), 'json' => $markup]);
        File::put($this->lang . '/en.json', '{"Open": "<b>Open"}');

        $this->command('i18n:sync')->expectsOutputToContain('Not read: Open of ' . $this->lang . '/en.json — ')->assertSuccessful();
    }

    #[Test]
    public function dryRunWritesNothing(): void
    {
        $this->command('i18n:sync', ['--dry-run' => true, '--locale' => ['de']])
            ->expectsOutputToContain('would be created ' . $this->lang . '/de/messages.php')
            ->assertSuccessful();

        $this->assertDirectoryDoesNotExist($this->lang . '/de');
    }

    #[Test]
    public function withoutLanguagesThereIsNothingToDo(): void
    {
        $this->application()['config']->set('icu-i18n.locales', []);

        $this->command('i18n:sync')
            ->expectsOutputToContain('Nothing to do')
            ->assertFailed();
    }

    #[Test]
    public function aMissingSourceLanguageIsReported(): void
    {
        $this->command('i18n:sync', ['--source' => 'fr'])
            ->expectsOutputToContain('No files of the source language')
            ->assertFailed();
    }

    #[Test]
    public function aMissingFormatterIsReported(): void
    {
        $this->application()['config']->set('icu-i18n.formats.json', 'missing');

        $this->command('i18n:sync', ['--source' => 'en'])
            ->expectsOutputToContain('No formatter for the json files of lang/')
            ->assertFailed();
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);
        $app['config']->set('app.fallback_locale', 'en');
        $app['config']->set('icu-i18n.locales', ['en', 'ru']);
        $app->singleton(FormatterInterface::class . '[]', static fn (): array => ['php' => new PhpArrayFormatter(), 'json' => new JsonFormatter()]);
        $app->singleton(TranslatorInterface::class . '[]', static fn (): array => [new DictionaryTranslator([
            'Hello' => 'Привет', 'Bye' => 'Пока', 'Save' => 'Сохранить', 'Users' => 'Пользователи', 'Open' => 'Открыть',
        ])]);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function command(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }

    /**
     * @return array<string, mixed>
     */
    private function php(string $path): array
    {
        /** @var array<string, mixed> $data */
        $data = require $this->lang . '/' . $path;

        return $data;
    }
}
