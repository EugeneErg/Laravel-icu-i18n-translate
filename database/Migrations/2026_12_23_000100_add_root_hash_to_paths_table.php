<?php

declare(strict_types=1);

use EugeneErg\LaravelIcuI18nTranslate\Database\TranslatorMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The hash of a file, null for its keys: a unique index takes NULL, the parent of a file, for different values, so the
 * index of parent_id and value_hash does not keep two files of one name apart. Those stored before stay without it: they
 * are found by name before a file is created.
 */
return new class() extends TranslatorMigration {
    public function up(): void
    {
        Schema::table('icu_i18n_paths', static function (Blueprint $table): void {
            $table->char('root_hash', 32)->nullable();
            $table->unique('root_hash', 'icu_i18n_paths_root_hash_unique');
        });
    }

    public function down(): void
    {
        Schema::table('icu_i18n_paths', static function (Blueprint $table): void {
            $table->dropUnique('icu_i18n_paths_root_hash_unique');
            $table->dropColumn('root_hash');
        });
    }
};
