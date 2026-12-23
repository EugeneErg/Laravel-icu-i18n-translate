<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadPathRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WritePathRepository;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

/**
 * @internal
 */
final class FilesAtOnceTest extends RepositoryTestCase
{
    /**
     * The other process adds the file after this one has not found it and before it inserts its own.
     */
    #[Test]
    public function twoProcessesThatAddTheSameFileMakeOne(): void
    {
        $other = null;
        $waiting = true;
        DB::listen(static function (QueryExecuted $query) use (&$other, &$waiting): void {
            if ($waiting && str_starts_with($query->sql, 'select')) {
                $waiting = false;
                $other = (new WritePathRepository())->createMany([new NewPath('messages')])[0];
            }
        });

        $created = (new WritePathRepository())->createMany([new NewPath('messages')]);

        $this->assertEquals([$other], $created);
        $this->assertEquals($created, (new ReadPathRepository())->listRoot(0, 10));
    }

    #[Test]
    public function aFileOfAnOlderVersionIsTaken(): void
    {
        $file = (new WritePathRepository())->createMany([new NewPath('messages')]);
        DB::table('icu_i18n_paths')->update(['root_hash' => null]);

        $this->assertEquals($file, (new WritePathRepository())->createMany([new NewPath('messages')]));
        $this->assertCount(1, (new ReadPathRepository())->listRoot(0, 10));
    }

    #[Test]
    public function theMigrationGoesBack(): void
    {
        $migration = require __DIR__ . '/../../database/Migrations/2026_12_23_000100_add_root_hash_to_paths_table.php';
        $down = [$migration, 'down'];
        $up = [$migration, 'up'];
        $this->assertIsCallable($down);
        $this->assertIsCallable($up);

        $down();
        $this->assertFalse(Schema::hasColumn('icu_i18n_paths', 'root_hash'));

        $up();
        $this->assertTrue(Schema::hasColumn('icu_i18n_paths', 'root_hash'));
    }
}
