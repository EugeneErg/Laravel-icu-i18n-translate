<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Database;

use Illuminate\Database\Migrations\Migration;

use function config;
use function is_string;

/**
 * A migration of the translator's tables: it runs on config('icu-i18n.connection'), the default
 * connection when that is null, so the Schema and DB facades inside it use that connection.
 */
abstract class TranslatorMigration extends Migration
{
    public function getConnection(): string|null
    {
        $connection = config('icu-i18n.connection');

        return is_string($connection) && $connection !== '' ? $connection : null;
    }
}
