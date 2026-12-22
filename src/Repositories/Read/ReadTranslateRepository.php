<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Repositories\Read;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;
use EugeneErg\LaravelIcuI18nTranslate\Models\GroupTranslateModel;
use EugeneErg\LaravelIcuI18nTranslate\Models\TranslateModel;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Batches;
use Illuminate\Database\Eloquent\Builder;

final readonly class ReadTranslateRepository implements ReadTranslateRepositoryInterface
{
    private static function translate(TranslateModel $model): Translate
    {
        return new Translate(
            id: new TranslateId((string) $model->id),
            pattern: $model->pattern,
            locale: $model->locale,
        );
    }

    /**
     * Links with the text and the language of their translates.
     *
     * @return Builder<GroupTranslateModel>
     */
    private static function linked(): Builder
    {
        return GroupTranslateModel::query()
            ->join('icu_i18n_translates as it', 'it.id', '=', 'icu_i18n_group_translates.translate_id')
            ->select('icu_i18n_group_translates.*', 'it.pattern', 'it.locale');
    }

    private static function link(GroupTranslateModel $model): GroupTranslate
    {
        return new GroupTranslate(
            groupId: new GroupId((string) $model->group_id),
            key: $model->key,
            translate: new Translate(new TranslateId((string) $model->translate_id), $model->pattern, $model->locale),
            sourceId: $model->source_id === null ? null : new TranslateId((string) $model->source_id),
        );
    }

    public function findByPattern(string $pattern): Translate|null
    {
        $result = TranslateModel::query()->where('hash', '=', md5($pattern))->orderBy('id')->first();

        return $result === null ? null : self::translate($result);
    }

    public function findMany(array $patterns, string $locale): array
    {
        return array_map(self::translate(...), Batches::select(
            array_map(md5(...), $patterns),
            static fn (array $part) => TranslateModel::query()->whereIn('hash', $part)->where('locale', '=', $locale),
        ));
    }

    public function links(array $groupIds, array $locales): array
    {
        return array_map(self::link(...), Batches::select(
            array_map(static fn (GroupId $id): string => $id->value, $groupIds),
            static fn (array $part) => self::linked()->whereIn('icu_i18n_group_translates.group_id', $part)->whereIn('it.locale', $locales),
        ));
    }

    public function linksTo(array $translateIds): array
    {
        return array_map(self::link(...), Batches::select(
            array_map(static fn (TranslateId $id): string => $id->value, $translateIds),
            static fn (array $part) => self::linked()->whereIn('icu_i18n_group_translates.translate_id', $part),
        ));
    }
}
