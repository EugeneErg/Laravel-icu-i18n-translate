<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Repositories\Write;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use EugeneErg\LaravelIcuI18nTranslate\Models\PathModel;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Batches;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadPathRepository;

final readonly class WritePathRepository implements WritePathRepositoryInterface
{
    public function __construct(private ReadPathRepository $read = new ReadPathRepository())
    {
    }

    /**
     * @return array<string, string|null>
     */
    private static function row(NewPath $path): array
    {
        return [
            'value' => $path->value,
            'value_hash' => md5($path->value),
            'parent_id' => $path->parentId?->value,
            'group_id' => $path->groupId?->value,
            'note' => $path->note,
        ];
    }

    public function createMany(array $paths): array
    {
        $keys = array_values(array_filter($paths, static fn (NewPath $path): bool => $path->parentId !== null));
        // files of older versions have no root_hash
        $files = array_values(array_filter($paths, fn (NewPath $path): bool => $path->parentId === null && $this->read->findRoot($path->value) === null));
        // one that another process has created meanwhile stays as it is
        Batches::each($keys, static fn (array $part): int => PathModel::query()->upsert(array_map(self::row(...), $part), ['parent_id', 'value_hash'], ['value_hash']));
        Batches::each($files, static fn (array $part): int => PathModel::query()->upsert(
            array_map(static fn (NewPath $path): array => [...self::row($path), 'root_hash' => md5($path->value)], $part),
            ['root_hash'],
            ['value_hash'],
        ));

        $parents = [];
        $created = [];

        foreach ($paths as $path) {
            if ($path->parentId !== null) {
                $parents[$path->parentId->value] = $path->parentId;

                continue;
            }

            $root = $this->read->findRoot($path->value);

            if ($root !== null) {
                $created[''][md5($path->value)] = $root;
            }
        }

        foreach ($this->read->listByParentIds(array_values($parents)) as $path) {
            $created[(string) $path->parentId?->value][md5($path->value)] = $path;
        }

        return array_map(static fn (NewPath $path): Path => $created[(string) $path->parentId?->value][md5($path->value)], $paths);
    }

    public function deleteMany(array $ids): void
    {
        Batches::each($ids, static fn (array $part): mixed => PathModel::query()
            ->whereIn('id', array_map(static fn (PathId $id): string => $id->value, $part))
            ->delete());
    }
}
