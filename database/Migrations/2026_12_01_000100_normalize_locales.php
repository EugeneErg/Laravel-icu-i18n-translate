<?php

declare(strict_types=1);

use EugeneErg\LaravelIcuI18nTranslate\Database\TranslatorMigration;
use Illuminate\Support\Facades\DB;

/**
 * The translator now uses one spelling per locale (php-intl canonical form: "en-US" → "en_US").
 * Stored locales are rewritten to it. Rows that become duplicates are merged into the oldest one:
 * - translates with the same text and locale: links are moved to the kept translate;
 * - groups with the same message, context and locale: paths and links are moved to the kept
 *   group, a link is dropped when the kept group already has one for the same key and locale.
 * Duplicates are removed before the kept rows are renamed, so unique indexes never collide.
 */
return new class() extends TranslatorMigration {
    public function up(): void
    {
        DB::transaction(function (): void {
            $translates = $this->plan('icu_i18n_translates');
            $groups = $this->plan('icu_i18n_groups');

            foreach ($translates['merge'] as $duplicate => $keep) {
                DB::table('icu_i18n_group_translates')->where('translate_id', $duplicate)->update(['translate_id' => $keep]);
                DB::table('icu_i18n_group_translates')->where('source_id', $duplicate)->update(['source_id' => $keep]);
                DB::table('icu_i18n_translates')->where('id', $duplicate)->delete();
            }

            $this->rename('icu_i18n_translates', $translates['rename']);

            foreach ($groups['merge'] as $duplicate => $keep) {
                $this->mergeGroup($duplicate, $keep);
            }

            $this->rename('icu_i18n_groups', $groups['rename']);
        });
    }

    public function down(): void
    {
        // the previous spellings are not recorded; the canonical ones stay valid
    }

    /**
     * @return array{merge: array<int, int>, rename: array<int, string>} duplicate id => kept id, id => canonical locale
     */
    private function plan(string $table): array
    {
        $kept = [];
        $merge = [];
        $rename = [];

        foreach (DB::table($table)->orderBy('id')->get(['id', 'hash', 'locale']) as $row) {
            $id = (int) $row->id;
            $locale = (string) $row->locale;
            $canonical = Locale::canonicalize($locale) ?? $locale;
            $identity = $row->hash . "\0" . $canonical;

            if (isset($kept[$identity])) {
                $merge[$id] = $kept[$identity];

                continue;
            }

            $kept[$identity] = $id;

            if ($canonical !== $locale) {
                $rename[$id] = $canonical;
            }
        }

        return ['merge' => $merge, 'rename' => $rename];
    }

    /**
     * @param array<int, string> $rename
     */
    private function rename(string $table, array $rename): void
    {
        foreach ($rename as $id => $locale) {
            DB::table($table)->where('id', $id)->update(['locale' => $locale]);
        }
    }

    private function mergeGroup(int $duplicate, int $keep): void
    {
        DB::table('icu_i18n_paths')->where('group_id', $duplicate)->update(['group_id' => $keep]);

        $links = DB::table('icu_i18n_group_translates as gt')
            ->join('icu_i18n_translates as t', 't.id', '=', 'gt.translate_id')
            ->where('gt.group_id', $duplicate)
            ->get(['gt.translate_id', 'gt.key', 't.locale']);

        foreach ($links as $link) {
            $taken = DB::table('icu_i18n_group_translates as gt')
                ->join('icu_i18n_translates as t', 't.id', '=', 'gt.translate_id')
                ->where('gt.group_id', $keep)
                ->where('gt.key', $link->key)
                ->where('t.locale', $link->locale)
                ->exists();
            $query = DB::table('icu_i18n_group_translates')
                ->where('group_id', $duplicate)
                ->where('translate_id', $link->translate_id)
                ->where('key', $link->key);

            if ($taken) {
                $query->delete();
            } else {
                $query->update(['group_id' => $keep]);
            }
        }

        DB::table('icu_i18n_groups')->where('id', $duplicate)->delete();
    }
};
