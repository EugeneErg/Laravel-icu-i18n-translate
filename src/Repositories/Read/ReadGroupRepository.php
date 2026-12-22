<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Repositories\Read;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\GroupKey;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\LaravelIcuI18nTranslate\Models\GroupModel;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Batches;

final readonly class ReadGroupRepository implements ReadGroupRepositoryInterface
{
    /**
     * What a message is found by: its text and context, which may be longer than an index holds.
     */
    public static function hash(string $originalPattern, string|null $context): string
    {
        return md5((string) json_encode(['pattern' => $originalPattern, 'context' => $context]));
    }

    private static function group(GroupModel $model): Group
    {
        return new Group(
            id: new GroupId((string) $model->id),
            originalPattern: $model->original_pattern,
            pattern: $model->pattern,
            locale: $model->locale,
            context: $model->context,
        );
    }

    public function findMany(array $ids): array
    {
        return array_map(self::group(...), Batches::select(
            array_map(static fn (GroupId $id): string => $id->value, $ids),
            static fn (array $part) => GroupModel::query()->whereIn('id', $part),
        ));
    }

    public function findByKeys(array $keys, string|null $locale = null): array
    {
        $models = Batches::select(
            array_map(static fn (GroupKey $key): string => self::hash($key->originalPattern, $key->context), $keys),
            static function (array $part) use ($locale) {
                $query = GroupModel::query()->whereIn('hash', $part);

                return $locale === null ? $query : $query->where('locale', '=', $locale);
            },
        );
        usort($models, static fn (GroupModel $a, GroupModel $b): int => $a->id <=> $b->id);

        return array_map(self::group(...), $models);
    }

    public function list(int $offset, int $limit): array
    {
        return array_map(self::group(...), array_values(GroupModel::query()->orderBy('id')->limit($limit)->offset($offset)->get()->all()));
    }
}
