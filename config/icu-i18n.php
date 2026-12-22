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
     * By default 'php' and 'json' are registered with the Laravel syntax, so `:name` placeholders and
     * `one|many` plurals stay as Laravel writes them.
     */
    'formats' => [
        'php' => 'php',
        'json' => 'json',
    ],

    /*
     * What messages are about, for texts that need more than one translation: "Open" of a menu and "Open" of an
     * order. By their Laravel keys, "*" is any part of one, and the first that fits counts:
     * 'orders.status.*' => 'state of an order'.
     */
    'contexts' => [],

    /*
     * The words of the project. 'keep': names no translation changes, whatever the provider: ['Acme Pay'].
     * 'terms': words with a translation of their own, given to the providers that can follow them:
     * ['checkout' => ['ru' => 'оформление заказа']]. After a change: php artisan i18n:sync --retranslate=checkout
     */
    'glossary' => [
        'keep' => [],
        'terms' => [],
    ],

    /*
     * The database connection of the translator's tables; null: the default connection.
     * Set it before running the migrations.
     */
    'connection' => env('ICU_I18N_DB_CONNECTION'),
];
