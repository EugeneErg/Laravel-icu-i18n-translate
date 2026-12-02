<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Sync;

enum SyncAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Unchanged = 'unchanged';
}
