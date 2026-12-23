<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Transaction;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/**
 * @internal
 */
final class TransactionTest extends RepositoryTestCase
{
    #[Test]
    public function theMessagesAndTheFilesAreLockedFirstInTheOrderOfTheirIds(): void
    {
        $locks = [];
        DB::listen(static function (QueryExecuted $query) use (&$locks): void {
            $locks[] = [str_contains($query->sql, 'icu_i18n_groups') ? 'groups' : 'paths', array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, $query->bindings)];
        });

        (new Transaction())->run([new PathId('3'), new GroupId('10'), new GroupId('9')], static fn (): null => null);

        $this->assertSame([['groups', [9, 10]], ['paths', [3]]], $locks);
    }

    #[Test]
    public function theTranslatorOfTheApplicationWritesInTransactions(): void
    {
        $this->application()->singleton(TranslatorInterface::class . '[]', static fn (): array => [new DictionaryTranslator(['Hello' => 'Привет'])]);
        $outside = DB::transactionLevel();
        $levels = [];
        DB::listen(static function (QueryExecuted $query) use (&$levels): void {
            if (str_starts_with($query->sql, 'insert') && str_contains($query->sql, 'icu_i18n_group_translates')) {
                $levels[] = DB::transactionLevel();
            }
        });

        $this->application()->make(Translator::class)->translateText('Hello', 'ru', 'en');

        $this->assertSame([$outside + 1], $levels);
    }
}
