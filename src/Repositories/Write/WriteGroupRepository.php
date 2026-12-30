<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Repositories\Write;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\GroupKey;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\LaravelIcuI18nTranslate\Models\GroupModel;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Batches;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadGroupRepository;

final readonly class WriteGroupRepository implements WriteGroupRepositoryInterface
{
    public function __construct(private ReadGroupRepository $read = new ReadGroupRepository())
    {
    }

    public function createMany(array $groups): array
    {
        // one that another process has created meanwhile stays as it is
        Batches::each($groups, static fn (array $part): int => GroupModel::query()->upsert(array_map(static fn (NewGroup $group): array => [
            'hash' => ReadGroupRepository::hash($group->originalPattern, $group->context),
            'pattern' => $group->pattern,
            'context' => $group->context,
            'locale' => $group->locale,
            'original_pattern' => $group->originalPattern,
        ], $part), ['hash', 'locale'], ['hash']));
        $created = [];

        foreach ($this->read->findByKeys(array_map(static fn (NewGroup $group): GroupKey => new GroupKey($group->originalPattern, $group->context), $groups)) as $group) {
            $created[$group->locale][ReadGroupRepository::hash($group->originalPattern, $group->context)] = $group;
        }

        return array_map(
            static fn (NewGroup $group): Group => $created[$group->locale][ReadGroupRepository::hash($group->originalPattern, $group->context)],
            $groups,
        );
    }

    public function delete(GroupId $id): void
    {
        GroupModel::query()->where('id', '=', $id->value)->delete();
    }
}
