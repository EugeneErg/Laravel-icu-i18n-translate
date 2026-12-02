<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\RepositoryTestCase;

/**
 * i18n:sync with nothing registered but a provider: the default formats read Laravel's syntax.
 *
 * @internal
 */
final class DefaultFormatsSyncTest extends RepositoryTestCase
{
    private string $lang = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->lang = sys_get_temp_dir() . '/i18n-defaults-' . uniqid();
        File::makeDirectory($this->lang . '/en', 0o777, true);
        File::put($this->lang . '/en/messages.php', "<?php\n\nreturn ['hello' => 'Hello, :name'];\n");
        File::put($this->lang . '/en.json', '{"Bye, :name": "Bye, :name"}');
        $this->application()->useLangPath($this->lang);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->lang);
        parent::tearDown();
    }

    #[Test]
    public function placeholdersStayLaravelOnes(): void
    {
        $this->artisan('i18n:sync', ['--source' => 'en', '--locale' => ['ru']]);

        $this->assertSame(['hello' => 'Привет, :name'], require $this->lang . '/ru/messages.php');
        $this->assertSame(['Bye, :name' => 'Пока, :name'], json_decode(File::get($this->lang . '/ru.json'), true));
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);
        $app->singleton(TranslatorInterface::class . '[]', static fn (): array => [new DictionaryTranslator(['Hello, ' => 'Привет, ', 'Bye, ' => 'Пока, '])]);
    }
}
