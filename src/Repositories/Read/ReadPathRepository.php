<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Repositories\Read;

use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use EugeneErg\LaravelIcuI18nTranslate\Models\PathModel;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Batches;

final readonly class ReadPathRepository implements ReadPathRepositoryInterface
{
    private static function path(PathModel $model): Path
    {
        return new Path(
            id: new PathId((string) $model->id),
            value: $model->value,
            parentId: $model->parent_id === null ? null : new PathId((string) $model->parent_id),
            groupId: $model->group_id === null ? null : new GroupId((string) $model->group_id),
            note: $model->note,
        );
    }

    public function findRoot(string $value): Path|null
    {
        $result = PathModel::query()
            ->where('value_hash', '=', md5($value))
            ->whereNull('parent_id')
            ->orderBy('id')
            ->first();

        return $result === null ? null : self::path($result);
    }

    public function listRoot(int $offset, int $limit): array
    {
        return array_map(self::path(...), array_values(PathModel::query()->whereNull('parent_id')->orderBy('id')->limit($limit)->offset($offset)->get()->all()));
    }

    public function listByParentIds(array $parentIds): array
    {
        return array_map(self::path(...), Batches::select(
            array_map(static fn (PathId $id): string => $id->value, $parentIds),
            // the order of the file; an index would give its own
            static fn (array $part) => PathModel::query()->whereIn('parent_id', $part)->orderBy('id'),
        ));
    }

    public function find(PathId $id): Path|null
    {
        $result = PathModel::query()->where('id', '=', $id->value)->first();

        return $result === null ? null : self::path($result);
    }
}
