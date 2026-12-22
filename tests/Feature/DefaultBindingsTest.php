<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\JsonFormatterIcuI18nTranslator\JsonFormatter;
use EugeneErg\PhpArrayFormatterIcuI18nTranslator\PhpArrayFormatter;
use PHPUnit\Framework\Attributes\Test;

/**
 * Without the application's own bindings the translator has no providers and the formats of lang/.
 *
 * @internal
 */
final class DefaultBindingsTest extends RepositoryTestCase
{
    #[Test]
    public function noProviderButTheFormatsOfLangByDefault(): void
    {
        $this->assertSame([], $this->application()->make(TranslatorInterface::class . '[]'));

        /** @var array<string, FormatterInterface> $formatters */
        $formatters = $this->application()->make(FormatterInterface::class . '[]');
        $this->assertSame(['php', 'json'], array_keys($formatters));
        $this->assertInstanceOf(PhpArrayFormatter::class, $formatters['php']);
        $this->assertInstanceOf(JsonFormatter::class, $formatters['json']);
        // with the Laravel syntax: ":name" is a placeholder, not text
        $message = $formatters['json']->parse('{"a": "Hi :name"}', 'en')->trees['en']->children['a'] ?? null;
        $this->assertInstanceOf(Message::class, $message);
        $this->assertSame('Hi {name}', (string) $message->types);
    }

    #[Test]
    public function theSyncConfigHasItsDefaults(): void
    {
        $this->assertSame(['source' => null, 'locales' => [], 'formats' => ['php' => 'php', 'json' => 'json'], 'contexts' => [], 'glossary' => ['keep' => [], 'terms' => []], 'connection' => null], $this->application()['config']->get('icu-i18n'));
    }
}
