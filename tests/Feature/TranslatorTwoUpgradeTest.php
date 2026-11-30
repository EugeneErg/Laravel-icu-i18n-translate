<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadTranslateRepository;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/**
 * Behaviour that depends on eugene-erg/icu-i18n-translator 2 and the schema changes for it.
 *
 * @internal
 */
final class TranslatorTwoUpgradeTest extends RepositoryTestCase
{
    private StubFormatter $formatter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->formatter = new StubFormatter();
    }

    private static function intOf(mixed $value): int
    {
        self::assertIsNumeric($value);

        return (int) $value;
    }

    #[Test]
    public function machineAndManualTranslationsAreTold(): void
    {
        $translator = $this->translator(['fr' => ['Hello' => 'Bonjour', 'Bye' => 'Au revoir']]);
        $translator->translateText('Hello', 'fr', 'en');
        $translator->translateText('Bye', 'fr', 'en');
        $hello = $this->groupId('Hello');
        $translator->setTranslate($hello, '0', 'fr', 'Salut');

        $this->assertFalse($translator->getTranslates($hello, 'fr')[0]->machine);
        $this->assertTrue($translator->getTranslates($this->groupId('Bye'), 'fr')[0]->machine);

        $this->assertSame(1, $translator->deleteMachineTranslations(null, 'fr'));
        $this->assertSame('Salut', $translator->translateText('Hello', 'fr', 'en'));
        $this->assertNull($translator->getTranslates($this->groupId('Bye'), 'fr')[0]->pattern);
    }

    #[Test]
    public function groupLinksByKeyReturnsLinksOfTheLocale(): void
    {
        $translator = $this->translator(['fr' => ['Hello' => 'Bonjour']]);
        $translator->translateText('Hello', 'fr', 'en');
        $links = (new ReadTranslateRepository())->groupLinksByKey($this->groupId('Hello'), 'fr');

        $this->assertCount(1, $links);
        $link = reset($links);
        $this->assertSame('0', $link->key);
        $this->assertNotNull($link->sourceId);
        $this->assertSame([], (new ReadTranslateRepository())->groupLinksByKey($this->groupId('Hello'), 'de'));
    }

    #[Test]
    public function sameTextMayExistInSeveralSourceLanguages(): void
    {
        $translator = $this->translator([]);
        $parser = new Parser();
        $translator->addFile('stub', 'en', '', 'en');
        $this->formatter->nextParse = new FilePathContainer(['ok' => $parser->parse('OK')]);
        $translator->addFile('stub', 'en', '', 'en');
        $translator->addFile('stub', 'fr', '', 'fr');

        $this->assertSame(2, DB::table('icu_i18n_groups')->where('original_pattern', 'OK')->count());
    }

    #[Test]
    public function longLocalesAreStored(): void
    {
        $translator = $this->translator(['sr_Latn_RS' => ['Hello' => 'Zdravo']]);

        $this->assertSame('Zdravo', $translator->translateText('Hello', 'sr-latn-rs', 'en'));
        $this->assertSame(1, DB::table('icu_i18n_translates')->where('locale', 'sr_Latn_RS')->count());
    }

    #[Test]
    public function listRootReturnsOnlyFiles(): void
    {
        $translator = $this->translator([]);
        $root = $translator->createEmptyFile('messages');
        $translator->addFilePath($root, 'auth');
        $translator->createEmptyFile('errors');

        $this->assertSame(['messages', 'errors'], array_map(static fn ($path): string => $path->value, $translator->getFiles(10)));
    }

    #[Test]
    public function storedLocalesAreNormalizedAndDuplicatesMerged(): void
    {
        $hash = md5((string) json_encode(['pattern' => 'Hello', 'context' => null]));
        $legacy = DB::table('icu_i18n_groups')->insertGetId(['hash' => $hash, 'pattern' => '0', 'locale' => 'en-US', 'original_pattern' => 'Hello']);
        $canonical = DB::table('icu_i18n_groups')->insertGetId(['hash' => $hash, 'pattern' => '0', 'locale' => 'en_US', 'original_pattern' => 'Hello']);
        $translate = static fn (string $pattern, string $locale): int => DB::table('icu_i18n_translates')->insertGetId([
            'hash' => md5($pattern), 'pattern' => $pattern, 'locale' => $locale,
        ]);
        $source = $translate('Hello', 'en-US');
        $sourceDuplicate = $translate('Hello', 'EN_us');
        $frLegacy = $translate('Bonjour', 'fr-FR');
        $frCanonical = $translate('Salut', 'fr_FR');
        DB::table('icu_i18n_group_translates')->insert([
            ['group_id' => $legacy, 'translate_id' => $source, 'key' => '0', 'source_id' => null],
            ['group_id' => $legacy, 'translate_id' => $frLegacy, 'key' => '0', 'source_id' => $sourceDuplicate],
            ['group_id' => $canonical, 'translate_id' => $frCanonical, 'key' => '0', 'source_id' => null],
        ]);
        $path = DB::table('icu_i18n_paths')->insertGetId(['value' => 'greeting', 'group_id' => $canonical]);

        $up = [require __DIR__ . '/../../database/Migrations/2026_12_01_000100_normalize_locales.php', 'up'];
        $this->assertIsCallable($up);
        $up();

        $this->assertSame([[$legacy, 'en_US']], DB::table('icu_i18n_groups')->get(['id', 'locale'])->map(static fn (object $g): array => [self::intOf($g->id ?? null), $g->locale ?? null])->all());
        $this->assertSame(['en_US', 'fr_FR', 'fr_FR'], DB::table('icu_i18n_translates')->orderBy('id')->pluck('locale')->all());
        $this->assertSame($legacy, self::intOf(DB::table('icu_i18n_paths')->where('id', $path)->value('group_id')), 'paths follow the kept group');
        $links = DB::table('icu_i18n_group_translates')->orderBy('translate_id')->get(['group_id', 'translate_id', 'source_id'])
            ->map(static fn (object $l): array => [
                self::intOf($l->group_id ?? null),
                self::intOf($l->translate_id ?? null),
                ($l->source_id ?? null) === null ? null : self::intOf($l->source_id),
            ])->all();
        // the French link of the merged group is dropped: the kept group already has one for key 0
        $this->assertSame([[$legacy, $source, null], [$legacy, $frLegacy, $source]], $links);
    }

    /**
     * @param array<string, array<string, string>> $dictionary
     */
    private function translator(array $dictionary): Translator
    {
        $this->application()->instance(TranslatorInterface::class . '[]', [new StubTranslator($dictionary)]);
        $this->application()->instance(FormatterInterface::class . '[]', ['stub' => $this->formatter]);
        $this->application()->forgetInstance(Translator::class);

        return $this->application()->make(Translator::class);
    }

    private function groupId(string $pattern): GroupId
    {
        return new GroupId((string) self::intOf(DB::table('icu_i18n_groups')->where('original_pattern', $pattern)->value('id')));
    }
}
