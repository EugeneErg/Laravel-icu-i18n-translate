<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\JsonFormatterIcuI18nTranslator\JsonFormatter;
use EugeneErg\PhpArrayFormatterIcuI18nTranslator\PhpArrayFormatter;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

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

    /**
     * The next provider hides the failure of the one before it.
     */
    #[Test]
    public function aProviderThatFailsIsInTheLogOfTheApplication(): void
    {
        $failing = $this->createStub(TranslatorInterface::class);
        $failing->method('canTranslate')->willThrowException(new RuntimeException('wrong key'));
        $this->application()->instance(TranslatorInterface::class . '[]', [$failing, new DictionaryTranslator(['Hello' => 'Привет'])]);
        $log = Log::spy();

        $this->assertSame('Привет', $this->application()->make(Translator::class)->translateText('Hello', 'ru', 'en'));

        $log->shouldHaveReceived('warning')->withArgs(static fn (string $message, array $context): bool => str_contains($message, 'failed') && $context['message'] === 'wrong key')->once();
    }

    #[Test]
    public function theSyncConfigHasItsDefaults(): void
    {
        $this->assertSame(['source' => null, 'locales' => [], 'formats' => ['php' => 'php', 'json' => 'json'], 'contexts' => [], 'glossary' => ['keep' => [], 'terms' => []], 'connection' => null], $this->application()['config']->get('icu-i18n'));
    }
}
