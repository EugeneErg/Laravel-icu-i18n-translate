<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Sync;

/**
 * A file of the source language in lang/ and where its translations go.
 */
final readonly class LangFile
{
    /**
     * @param 'json'|'php' $kind
     * @param string $relative path under lang/{locale}/ for PHP files, '' for lang/{locale}.json
     */
    public function __construct(
        public string $kind,
        public string $relative,
    ) {}

    /**
     * The name the translator keeps the file under: one per file whatever the language.
     */
    public function name(): string
    {
        return $this->kind === 'json' ? 'lang/*.json' : 'lang/' . $this->relative;
    }

    public function path(string $langPath, string $locale): string
    {
        return $this->kind === 'json'
            ? $langPath . '/' . $locale . '.json'
            : $langPath . '/' . $locale . '/' . $this->relative;
    }
}
