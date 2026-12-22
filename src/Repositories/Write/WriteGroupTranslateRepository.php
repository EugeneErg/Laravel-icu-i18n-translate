<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Repositories\Write;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\LaravelIcuI18nTranslate\Models\GroupTranslateModel;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Batches;
use Illuminate\Database\Eloquent\Builder;

final readonly class WriteGroupTranslateRepository implements WriteGroupTranslateRepositoryInterface
{
    public function createMany(array $links): void
    {
        Batches::each($links, static fn (array $part): bool => GroupTranslateModel::query()->insert(array_map(static fn (GroupTranslate $link): array => [
            'group_id' => $link->groupId->value,
            'translate_id' => $link->translate->id->value,
            'key' => $link->key,
            'source_id' => $link->sourceId?->value,
        ], $part)));
    }

    public function deleteMany(array $links): void
    {
        Batches::each($links, static function (array $part): void {
            $query = GroupTranslateModel::query();

            foreach ($part as $link) {
                $query->orWhere(static function (Builder $query) use ($link): void {
                    $query->where('group_id', '=', $link->groupId->value)
                        ->where('translate_id', '=', $link->translate->id->value)
                        ->where('key', '=', $link->key);
                });
            }

            $query->delete();
        });
    }
}
