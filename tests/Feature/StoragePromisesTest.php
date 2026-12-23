<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\IcuI18nTranslator\Testing\Storage;
use EugeneErg\IcuI18nTranslator\Testing\StoragePromises;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadGroupRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadPathRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadTranslateRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Transaction;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WriteGroupRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WriteGroupTranslateRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WritePathRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WriteTranslateRepository;

/**
 * What every storage of the translator promises.
 *
 * @internal
 */
final class StoragePromisesTest extends RepositoryTestCase
{
    use StoragePromises;

    protected function storage(): Storage
    {
        return new Storage(
            new ReadGroupRepository(),
            new WriteGroupRepository(),
            new ReadTranslateRepository(),
            new WriteTranslateRepository(),
            new WriteGroupTranslateRepository(),
            new ReadPathRepository(),
            new WritePathRepository(),
            new Transaction(),
        );
    }
}
