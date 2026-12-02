<?php

declare(strict_types=1);

use EugeneErg\LaravelIcuI18nTranslate\Database\TranslatorMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Locales are stored in the ICU spelling ("zh_Hant_TW", "sr_Latn_RS"), longer than 8 characters.
 * - One message (text + context) may exist in several source languages, so a group is unique
 *   per text, context and locale, not per text and context only.
 */
return new class() extends TranslatorMigration {
    public function up(): void
    {
        Schema::table('icu_i18n_groups', static function (Blueprint $table): void {
            $table->string('locale', 35)->change();
            $table->dropUnique(['hash']);
            $table->index('hash');
            $table->unique(['hash', 'locale']);
        });

        Schema::table('icu_i18n_translates', static function (Blueprint $table): void {
            $table->string('locale', 35)->change();
        });
    }

    public function down(): void
    {
        Schema::table('icu_i18n_groups', static function (Blueprint $table): void {
            $table->dropUnique(['hash', 'locale']);
            $table->dropIndex(['hash']);
            $table->unique('hash');
            $table->string('locale', 8)->change();
        });

        Schema::table('icu_i18n_translates', static function (Blueprint $table): void {
            $table->string('locale', 8)->change();
        });
    }
};
