<?php

declare(strict_types=1);

use EugeneErg\LaravelIcuI18nTranslate\Database\TranslatorMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a file explains about a message to a translator (core 4.0): kept with its key, not with the translation.
 */
return new class() extends TranslatorMigration {
    public function up(): void
    {
        Schema::table('icu_i18n_paths', static function (Blueprint $table): void {
            $table->text('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('icu_i18n_paths', static function (Blueprint $table): void {
            $table->dropColumn('note');
        });
    }
};
