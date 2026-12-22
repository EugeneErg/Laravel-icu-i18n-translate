<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Long lists in several statements: every database limits the parameters of one (999 in an old SQLite).
 *
 * @internal
 */
final class Batches
{
    private const VALUES = 900;

    private const ROWS = 150;

    /**
     * @template T of Model
     *
     * @param list<string> $values
     * @param callable(list<string>): Builder<T> $query for a part of the values
     *
     * @return list<T>
     */
    public static function select(array $values, callable $query): array
    {
        $result = [];

        foreach (array_chunk($values, self::VALUES) as $part) {
            $result = [...$result, ...array_values($query($part)->get()->all())];
        }

        return $result;
    }

    /**
     * @template T
     *
     * @param list<T> $rows of at most six values
     * @param callable(list<T>): mixed $statement for a part of the rows
     */
    public static function each(array $rows, callable $statement): void
    {
        foreach (array_chunk($rows, self::ROWS) as $part) {
            $statement($part);
        }
    }
}
