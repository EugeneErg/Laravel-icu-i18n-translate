<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Console;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\LaravelIcuI18nTranslate\Sync\LangSync;
use EugeneErg\SyncIcuI18nTranslator\SyncAction;
use EugeneErg\SyncIcuI18nTranslator\SyncedFile;
use EugeneErg\SyncIcuI18nTranslator\SyncException;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;

use function array_sum;
use function count;
use function implode;
use function is_string;
use function sprintf;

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

        try {
            $result = $sync->sync($source, $locales, (bool) $this->option('dry-run'));
        } catch (SyncException|TranslatorExceptionInterface $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $results = $result->files;

        foreach ($results as $file) {
            $machine = count($file->machineKeys);
            $this->line(sprintf(
                '%-9s %s%s',
                $dryRun ? 'would be ' . $file->action->value : $file->action->value,
                $file->path,
                $machine === 0 ? '' : " ({$machine} machine)",
            ));

            if ($machine > 0 && (bool) $this->option('show-machine')) {
                $this->line('          ' . implode(', ', $file->machineKeys));
            }

            foreach ($file->unwritten as $message) {
                $this->warn('          not written: ' . $message->key() . ' — ' . $message->reason->getMessage());
            }
        }

        foreach ($result->skipped as $path => $messages) {
            foreach ($messages as $key => $reason) {
                $this->warn("not read: {$key} of {$path} — {$reason}");
            }
        }

        if ($result->unusedContexts !== []) {
            $this->warn('No message has these keys of icu-i18n.contexts: ' . implode(', ', $result->unusedContexts) . '.');
        }

        if (!$dryRun) {
            $written = count(array_filter($results, static fn (SyncedFile $file): bool => $file->action !== SyncAction::Unchanged));
            $machine = array_sum(array_map(static fn (SyncedFile $file): int => count($file->machineKeys), $results));
            $this->info("{$written} file(s) written; {$machine} text(s) translated by a provider" . ($machine > 0 ? ': review them (--show-machine).' : '.'));
        }

        $unwritten = array_sum(array_map(static fn (SyncedFile $file): int => count($file->unwritten), $results));

        if ($unwritten > 0) {
            // left out as if not translated yet (Laravel shows the source language) and asked again next time;
            // the command fails, so CI sees them
            $this->error("{$unwritten} translation(s) cannot be written as Laravel lines and were left out: write them into the files by hand, the next sync keeps what you write.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
