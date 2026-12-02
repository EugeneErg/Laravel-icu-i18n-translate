<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Sync;

/**
 * What i18n:sync did with one file of lang/.
 */
final readonly class SyncedFile
{
    /**
     * @param list<string> $machineKeys keys of the file whose text a provider translated, not a person
     */
    public function __construct(
        public string $path,
        public SyncAction $action,
        public array $machineKeys = [],
    ) {}
}
