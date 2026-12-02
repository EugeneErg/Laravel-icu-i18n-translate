<?php

declare(strict_types=1);

return [
    /*
     * The language the lang/ files are written in; null: config('app.fallback_locale').
     */
    'source' => null,

    /*
     * The languages `php artisan i18n:sync` writes: lang/{locale}/*.php and lang/{locale}.json.
     */
    'locales' => [],

    /*
     * The registered formatters (FormatterInterface::class . '[]') that read and write the files of lang/.
     * Register them with the Laravel syntax (eugene-erg/laravel-syntax-icu-i18n-translator) to keep
     * `:name` placeholders and `one|many` plurals as Laravel writes them.
     */
    'formats' => [
        'php' => 'php',
        'json' => 'json',
    ],
];
