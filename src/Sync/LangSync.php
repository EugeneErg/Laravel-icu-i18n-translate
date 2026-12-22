<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Sync;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\SyncIcuI18nTranslator\CatalogFile;
use EugeneErg\SyncIcuI18nTranslator\CatalogSync;
use EugeneErg\SyncIcuI18nTranslator\FilePattern;
use EugeneErg\SyncIcuI18nTranslator\SyncException;
use EugeneErg\SyncIcuI18nTranslator\SyncResult;

use function in_array;

/**
 * lang/ for the sync of eugene-erg/sync-icu-i18n-translator: lang/{locale}/…/*.php and lang/{locale}.json,
 * kept by the translator under one name for every language ("lang/auth.php", "lang/*.json").
 *
 * The formatters are checked before anything is written: one named in config('icu-i18n.formats') that
 * the translator lacks is a mistake of the setup, told as such.
 */
final readonly class LangSync
{
    private const PACKAGES = [
        'php' => 'eugene-erg/php-array-formatter-icu-i18n-translator',
        'json' => 'eugene-erg/json-formatter-icu-i18n-translator',
    ];

    private CatalogSync $catalog;

    /**
     * @var array{php: FilePattern, json: FilePattern}
     */
    private array $patterns;

    /**
     * @param array{php?: string, json?: string} $formats formatter names by kind of file
     * @param list<string> $registered names of the formatters the translator has
     * @param array<array-key, string> $contexts what a message is about by its Laravel key, "*" for any part of it
     */
    public function __construct(
        Translator $translator,
        string $langPath,
        private array $formats,
        private array $registered,
        array $contexts = [],
    ) {
        $this->patterns = [
            'php' => new FilePattern('{locale}/{path}.php', $formats['php'] ?? 'php', 'lang/{path}.php', keys: '{path}.'),
            'json' => new FilePattern('{locale}.json', $formats['json'] ?? 'json', 'lang/*.json'),
        ];
        $this->catalog = new CatalogSync($translator, $langPath, [$this->patterns['php'], $this->patterns['json']], $contexts);
    }

    /**
     * The files of the source language, sorted by path.
     *
     * @return list<CatalogFile>
     */
    public function files(string $source): array
    {
        return $this->catalog->files($source);
    }

    /**
     * @param list<string> $locales
     * @param list<string> $retranslate words whose messages a provider translates again
     *
     * @return SyncResult what was done, or with $dryRun what would be
     *
     * @throws SyncException
     * @throws TranslatorExceptionInterface
     */
    public function sync(string $source, array $locales, bool $dryRun = false, array $retranslate = []): SyncResult
    {
        foreach ($this->files($source) as $file) {
            foreach ($this->patterns as $kind => $pattern) {
                if ($file->pattern === $pattern) {
                    $this->check($kind);
                }
            }
        }

        return $this->catalog->sync($source, $locales, $dryRun, $retranslate);
    }

    /**
     * @param 'json'|'php' $kind
     *
     * @throws SyncException
     */
    private function check(string $kind): void
    {
        $format = $this->formats[$kind] ?? null;

        if ($format === null || !in_array($format, $this->registered, true)) {
            throw new SyncException(
                "No formatter for the {$kind} files of lang/: register one (\"" . self::PACKAGES[$kind] . '", with the Laravel syntax) '
                . "under FormatterInterface::class . '[]' and name it in config('icu-i18n.formats.{$kind}').",
            );
        }
    }
}
