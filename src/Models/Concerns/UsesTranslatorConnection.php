<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Models\Concerns;

use function config;
use function is_string;

/**
 * The tables of the translator live on config('icu-i18n.connection'), the default connection when it is null.
 */
trait UsesTranslatorConnection
{
    public function getConnectionName(): string|null
    {
        $connection = config('icu-i18n.connection');

        return is_string($connection) && $connection !== '' ? $connection : parent::getConnectionName();
    }
}
