<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use PHPUnit\Framework\Attributes\Test;

/**
 * Without the application's own bindings the translator has no providers and no formats.
 *
 * @internal
 */
final class DefaultBindingsTest extends RepositoryTestCase
{
    #[Test]
    public function providersAndFormatsAreEmptyByDefault(): void
    {
        $this->assertSame([], $this->application()->make(TranslatorInterface::class . '[]'));
        $this->assertSame([], $this->application()->make(FormatterInterface::class . '[]'));
    }

    #[Test]
    public function theSyncConfigHasItsDefaults(): void
    {
        $this->assertSame(['source' => null, 'locales' => [], 'formats' => ['php' => 'php', 'json' => 'json']], $this->application()['config']->get('icu-i18n'));
    }
}
