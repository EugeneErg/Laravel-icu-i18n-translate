<?php

declare(strict_types=1);

use EugeneErg\LaravelIcuI18nTranslate\Database\TranslatorMigration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keys are unique under their parent, roots (parent_id null) too where the database can index an
 * expression. MySQL and MariaDB get a plain unique index: their expression indexes take double
 * parentheses, and roots stay unique by the code. Replaced by a hash in 2026_12_03.
 */
return new class() extends TranslatorMigration {
    public function up(): void
    {
        if ($this->mysql()) {
            Schema::table('icu_i18n_paths', static function (Blueprint $table): void {
                $table->unique(['parent_id', 'value'], 'icu_i18n_paths_parent_id_value_unique');
            });

            return;
        }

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
            // a plain index everywhere: an expression index is no constraint
            $table->dropIndex('icu_i18n_paths_parent_id_value_unique');
        });
    }

    private function mysql(): bool
    {
        return in_array(DB::connection($this->getConnection())->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
