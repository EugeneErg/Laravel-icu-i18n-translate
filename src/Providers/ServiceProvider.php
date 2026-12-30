<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Providers;

use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\MessageTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\JsonFormatterIcuI18nTranslator\JsonFormatter;
use EugeneErg\LaravelIcuI18nTranslate\Console\SyncCommand;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadGroupRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadPathRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadTranslateRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Transaction;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WriteGroupRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WriteGroupTranslateRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WritePathRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WriteTranslateRepository;
use EugeneErg\LaravelIcuI18nTranslate\Sync\LangSync;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\LaravelSyntax;
use EugeneErg\PhpArrayFormatterIcuI18nTranslator\PhpArrayFormatter;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;
use Psr\Log\LoggerInterface;

final class ServiceProvider extends BaseServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/Migrations');
        $this->publishes([__DIR__ . '/../../config/icu-i18n.php' => $this->app->configPath('icu-i18n.php')], 'icu-i18n-config');

        if ($this->app->runningInConsole()) {
            $this->commands([SyncCommand::class]);
        }
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/icu-i18n.php', 'icu-i18n');
        $this->app->bind(LangSync::class, static function (Container $app): LangSync {
            $config = $app->make(Repository::class);

            /** @var array{php?: string, json?: string} $formats */
            $formats = $config->get('icu-i18n.formats', []);

            /** @var array<string, FormatterInterface> $registered */
            $registered = $app->make(FormatterInterface::class . '[]');

            /** @var array<array-key, string> $contexts */
            $contexts = $config->get('icu-i18n.contexts', []);

            return new LangSync($app->make(Translator::class), $app->langPath(), $formats, array_map('strval', array_keys($registered)), $contexts);
        });
        // providers, tried in order: TranslatorInterface (texts) and MessageTranslatorInterface (whole
        // messages, language models) alike; the key keeps its name
        $this->app->singleton(TranslatorInterface::class . '[]', static function () {
            return [];
        });
        // the files of lang/, as Laravel writes them; bind your own list to change or add formats
        $this->app->singleton(FormatterInterface::class . '[]', static function (): array {
            return [
                'php' => new PhpArrayFormatter(new LaravelSyntax()),
                'json' => new JsonFormatter(new LaravelSyntax()),
            ];
        });
        $this->app->singleton(Translator::class, static function (Container $app) {
            /** @var array<MessageTranslatorInterface|TranslatorInterface> $translators */
            $translators = $app->make(TranslatorInterface::class . '[]');

            /** @var array<FormatterInterface> $formatters */
            $formatters = $app->make(FormatterInterface::class . '[]');

            /** @var array{keep?: list<string>, terms?: array<array-key, array<string, string>>} $glossary */
            $glossary = $app->make(Repository::class)->get('icu-i18n.glossary', []);

            return new Translator(
                readGroupRepository: $app->make(ReadGroupRepository::class),
                writeGroupRepository: $app->make(WriteGroupRepository::class),
                readTranslateRepository: $app->make(ReadTranslateRepository::class),
                writeTranslateRepository: $app->make(WriteTranslateRepository::class),
                writeGroupTranslateRepository: $app->make(WriteGroupTranslateRepository::class),
                readPathRepository: $app->make(ReadPathRepository::class),
                writePathRepository: $app->make(WritePathRepository::class),
                parser: $app->make(Parser::class),
                translators: $translators,
                formatters: $formatters,
                glossary: new Glossary($glossary['keep'] ?? [], $glossary['terms'] ?? []),
                transaction: $app->make(Transaction::class),
                logger: $app->make(LoggerInterface::class),
            );
        });
    }
}
