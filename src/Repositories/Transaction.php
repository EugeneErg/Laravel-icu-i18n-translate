<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Repositories;

use Closure;
use EugeneErg\IcuI18nTranslator\Repositories\TransactionInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\LaravelIcuI18nTranslate\Models\GroupModel;
use EugeneErg\LaravelIcuI18nTranslate\Models\PathModel;
use Illuminate\Database\Eloquent\Model;

use const SORT_NUMERIC;

/**
 * A transaction of the connection the models are on (config icu-i18n.connection). After a deadlock the work is run
 * again, but not within a transaction of the application, where it is a savepoint.
 */
final readonly class Transaction implements TransactionInterface
{
    private const ATTEMPTS = 3;

    /**
     * Always in the order of the ids, so that two processes do not wait for each other.
     *
     * @param list<string> $ids
     */
    private static function lock(Model $model, array $ids): void
    {
        sort($ids, SORT_NUMERIC);
        // SQLite has no FOR UPDATE and locks the whole database, by the first write: begun with a read, two processes
        // would refuse each other
        $sqlite = $model->getConnection()->getDriverName() === 'sqlite';

        Batches::each($ids, static fn (array $part): mixed => $sqlite
            ? $model->newQuery()->whereIn('id', $part)->update(['id' => $model->getConnection()->raw('id')])
            : $model->newQuery()->whereIn('id', $part)->orderBy('id')->lockForUpdate()->pluck('id'));
    }

    public function run(array $locked, Closure $work): mixed
    {
        $groups = [];
        $paths = [];

        foreach ($locked as $id) {
            if ($id instanceof GroupId) {
                $groups[] = $id->value;
            } else {
                $paths[] = $id->value;
            }
        }

        return (new GroupModel())->getConnection()->transaction(static function () use ($groups, $paths, $work): mixed {
            self::lock(new GroupModel(), $groups);
            self::lock(new PathModel(), $paths);

            return $work();
        }, self::ATTEMPTS);
    }
}
