<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Sync;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Translate as TranslateView;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Exceptions\FormatCannotMergeException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\ImportMode;
use EugeneErg\IcuI18nTranslator\Translator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function array_filter;
use function array_map;
use function array_values;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function in_array;
use function is_dir;
use function is_file;
use function mkdir;
use function sort;
use function str_replace;
use function strlen;
use function substr;

/**
 * Keeps the translations of lang/ in step with the files of its source language.
 *
 * Every file of the source language is stored in the translator; for every language the
 * file is written: a new one from the translator, an existing one over itself, so what a
 * person wrote there is read in first and kept, and only what is missing is translated.
 */
final readonly class LangSync
{
    /**
     * @param array{php?: string, json?: string} $formats formatter names by kind of file
     * @param list<string> $registered names of the formatters the translator has
     */
    public function __construct(
        private Translator $translator,
        private string $langPath,
        private array $formats,
        private array $registered,
    ) {}

    /**
     * @throws SyncException
     */
    private static function read(string $path): string
    {
        $content = @file_get_contents($path);

        return $content === false ? throw new SyncException("Cannot read {$path}.") : $content;
    }

    /**
     * Files of the source language, sorted.
     *
     * @return list<LangFile>
     */
    public function files(string $source): array
    {
        $files = [];
        $directory = $this->langPath . '/' . $source;

        if (is_dir($directory)) {
            /** @var iterable<SplFileInfo> $iterator */
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));
                }
            }
        }

        sort($files);
        $result = array_map(static fn (string $relative): LangFile => new LangFile('php', $relative), $files);

        if (is_file($this->langPath . '/' . $source . '.json')) {
            $result[] = new LangFile('json', '');
        }

        return $result;
    }

    /**
     * @param list<string> $locales
     *
     * @return list<SyncedFile> what was done, or with $dryRun what would be
     *
     * @throws SyncException
     * @throws TranslatorExceptionInterface
     */
    public function sync(string $source, array $locales, bool $dryRun = false): array
    {
        $locales = array_values(array_filter($locales, static fn (string $locale): bool => $locale !== $source));
        $files = $this->files($source);

        if ($files === []) {
            throw new SyncException("No files of the source language: neither {$this->langPath}/{$source}/*.php nor {$this->langPath}/{$source}.json.");
        }

        $results = [];

        foreach ($files as $file) {
            $format = $this->format($file->kind);

            if (!$dryRun) {
                $this->translator->addFile($format, $file->name(), self::read($file->path($this->langPath, $source)), $source);
            }

            foreach ($locales as $locale) {
                $results[] = $dryRun ? $this->plan($file, $locale) : $this->write($file, $format, $locale);
            }
        }

        return $results;
    }

    private function plan(LangFile $file, string $locale): SyncedFile
    {
        $path = $file->path($this->langPath, $locale);

        return new SyncedFile($path, is_file($path) ? SyncAction::Updated : SyncAction::Created);
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function write(LangFile $file, string $format, string $locale): SyncedFile
    {
        $path = $file->path($this->langPath, $locale);

        if (is_file($path)) {
            $base = self::read($path);
            // what a person changed in the file becomes theirs and is not asked again; the texts the
            // translator wrote there keep who made them
            $this->translator->importTranslations($format, $file->name(), $base, $locale, mode: ImportMode::Changes);
            $content = $this->updated($format, $file->name(), $base, $locale);
            $action = $content === $base ? SyncAction::Unchanged : SyncAction::Updated;
        } else {
            $content = $this->translator->getFile($format, $file->name(), $locale);
            $action = SyncAction::Created;
        }

        if ($action !== SyncAction::Unchanged) {
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0o777, true);
            }

            file_put_contents($path, $content);
        }

        return new SyncedFile($path, $action, $this->machineKeys($file, $locale));
    }

    /**
     * The file written over itself; a format that cannot do it (JSON, PHP arrays) is written anew:
     * its texts are kept, since they were read in, its layout and comments are not.
     *
     * @throws TranslatorExceptionInterface
     */
    private function updated(string $format, string $name, string $base, string $locale): string
    {
        try {
            return $this->translator->updateFile($format, $name, $base, $locale);
        } catch (FormatCannotMergeException) {
            return $this->translator->getFile($format, $name, $locale);
        }
    }

    /**
     * Keys of the file whose text in $locale a provider made.
     *
     * @return list<string>
     */
    private function machineKeys(LangFile $file, string $locale): array
    {
        $root = $this->translator->findFile($file->name());

        return $root === null ? [] : $this->machineBranch($root, $locale, '', $file->kind === 'php' ? '.' : null);
    }

    /**
     * @return list<string>
     */
    private function machineBranch(Path $parent, string $locale, string $prefix, string|null $separator): array
    {
        $keys = [];

        foreach ($this->translator->getFileBranch($parent->id) as $path) {
            $key = $prefix === '' ? $path->value : $prefix . $separator . $path->value;

            if ($path->groupId === null) {
                $keys = [...$keys, ...$this->machineBranch($path, $locale, $key, $separator ?? '.')];
            } elseif (in_array(true, array_map(static fn (TranslateView $translate): bool|null => $translate->machine, $this->translator->getTranslates($path->groupId, $locale)), true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * @throws SyncException
     */
    private function format(string $kind): string
    {
        $format = $this->formats[$kind] ?? null;

        if ($format === null || !in_array($format, $this->registered, true)) {
            $package = $kind === 'php' ? 'eugene-erg/php-array-formatter-icu-i18n-translator' : 'eugene-erg/json-formatter-icu-i18n-translator';

            throw new SyncException(
                "No formatter for the {$kind} files of lang/: register one (\"{$package}\", with the Laravel syntax) "
                . "under FormatterInterface::class . '[]' and name it in config('icu-i18n.formats.{$kind}').",
            );
        }

        return $format;
    }
}
