<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Console;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\LaravelIcuI18nTranslate\Sync\LangSync;
use EugeneErg\SyncIcuI18nTranslator\SyncException;
use EugeneErg\SyncIcuI18nTranslator\SyncReport;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;

use function is_string;

/**
 * php artisan i18n:sync — writes the translations of lang/ from its source language.
 */
final class SyncCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = <<<'EOD'
        i18n:sync
                {--source= : the language lang/ is written in (default: icu-i18n.source, then app.fallback_locale)}
                {--locale=* : the languages to write (default: icu-i18n.locales)}
                {--dry-run : list the files that would be written, translate nothing}
                {--show-machine : list the keys a provider translated}
                {--retranslate=* : translate the messages with this word again, but for what people wrote}
        EOD;

    /**
     * @var string
     */
    protected $description = 'Translate lang/ into the configured languages, keeping what people wrote';

    public function handle(LangSync $sync, Repository $config): int
    {
        $source = $this->option('source');
        $source = is_string($source) && $source !== '' ? $source : $config->get('icu-i18n.source') ?? $config->get('app.fallback_locale');

        /** @var list<string> $given */
        $given = $this->option('locale');

        /** @var list<string> $locales */
        $locales = $given !== [] ? $given : $config->get('icu-i18n.locales', []);

        if (!is_string($source) || $locales === []) {
            $this->error('Nothing to do: set icu-i18n.locales (or pass --locale) and the source language.');

            return self::FAILURE;
        }

        /** @var list<string> $retranslate */
        $retranslate = $this->option('retranslate');
        $dryRun = (bool) $this->option('dry-run');

        try {
            $result = $sync->sync($source, $locales, $dryRun, $retranslate);
        } catch (SyncException|TranslatorExceptionInterface $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $report = SyncReport::of($result, $dryRun, (bool) $this->option('show-machine'));

        foreach ($report->lines as $line) {
            $this->line($line);
        }

        foreach ($report->warnings as $warning) {
            $this->warn($warning);
        }

        if ($report->summary !== null) {
            $this->info($report->summary);
        }

        if ($report->error !== null) {
            // left out as if not translated yet: Laravel shows the source language for them
            $this->error($report->error);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
