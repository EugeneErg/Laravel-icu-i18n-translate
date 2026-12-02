<?php

declare(strict_types=1);

use EugeneErg\LaravelIcuI18nTranslate\Database\TranslatorMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A key of a file can be a whole sentence (Laravel's lang/*.json), longer than an indexed 255-character
 * column holds: the value becomes text, and keys are found by its md5 hash.
 */
return new class() extends TranslatorMigration {
    public function up(): void
    {
        Schema::table('icu_i18n_paths', static function (Blueprint $table): void {
            $table->char('value_hash', 32)->nullable()->after('value');
        });

        DB::table('icu_i18n_paths')->orderBy('id')->select(['id', 'value'])->chunkById(1000, static function ($rows): void {
            foreach ($rows as $row) {
                DB::table('icu_i18n_paths')->where('id', $row->id)->update(['value_hash' => md5((string) $row->value)]);
            }
        });

        // the new unique index first: MySQL keeps the parent_id foreign key on an index starting with it
        Schema::table('icu_i18n_paths', static function (Blueprint $table): void {
            $table->char('value_hash', 32)->nullable(false)->change();
            $table->unique(['parent_id', 'value_hash'], 'icu_i18n_paths_parent_id_value_hash_unique');
            $table->index('value_hash', 'icu_i18n_paths_value_hash_index');
        });

        Schema::table('icu_i18n_paths', static function (Blueprint $table): void {
            $table->dropIndex('icu_i18n_paths_parent_id_value_unique'); // an index, not a constraint, where it is an expression
        });

        Schema::table('icu_i18n_paths', static function (Blueprint $table): void {
            $table->text('value')->change();
        });
    }

    /**
     * Fails while a key is longer than 255 characters: such a key has nowhere to go back to.
     */
    public function down(): void
    {
        Schema::table('icu_i18n_paths', static function (Blueprint $table): void {
            $table->string('value')->change();
        });

        // the index of 2026_04_09, as it made it, before the hashed one goes (the foreign key of MySQL)
        $migration = require __DIR__ . '/2026_04_09_090430_add_index_to_paths_table.php';
        $migration->up();

        Schema::table('icu_i18n_paths', static function (Blueprint $table): void {
            $table->dropUnique('icu_i18n_paths_parent_id_value_hash_unique');
            $table->dropIndex('icu_i18n_paths_value_hash_index');
            $table->dropColumn('value_hash');
        });
    }
};
