<?php

declare(strict_types=1);

use EugeneErg\LaravelIcuI18nTranslate\Database\TranslatorMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends TranslatorMigration {
    public function up(): void
    {
        DB::statement(
            <<<'EOD'
                    CREATE UNIQUE INDEX icu_i18n_paths_parent_id_value_unique
                    ON icu_i18n_paths (COALESCE(parent_id, 0), value)
                EOD,
        );
    }

    public function down(): void
    {
        Schema::table('icu_i18n_paths', static function (Blueprint $table): void {
            $table->dropUnique(['parent_id', 'value']);
        });
    }
};
