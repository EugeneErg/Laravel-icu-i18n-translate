<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;

// =============================================================================
// Test doubles
// =============================================================================

/**
 * A deterministic translator that looks up translations in a fixed dictionary.
 * Handles Variable pass-through so ICU placeholder slots are preserved.
 */
final class StubTranslator implements TranslatorInterface
{
    /**
     * @param array<string, array<string, string>> $dictionary
     */
    public function __construct(
        private readonly array $dictionary,
        private readonly string $sourceLocale = 'en',
    ) {
    }

    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        return isset($this->dictionary[$toLocale]);
    }

    public function translate(TranslationRequest $request): TranslationResult
    {
        $dictionary = $this->dictionary[$request->toLocale] ?? [];

        return new TranslationResult(array_map(fn (SourceText $text): Translated => new Translated(
            array_map(static fn (string|Variable $part): string|Variable => $part instanceof Variable ? $part : $dictionary[$part] ?? $part, $text->pattern),
            $this->sourceLocale,
        ), $request->texts));
    }
}
