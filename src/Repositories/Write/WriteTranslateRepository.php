<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Repositories\Write;

use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;
use EugeneErg\LaravelIcuI18nTranslate\Models\TranslateModel;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Batches;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadTranslateRepository;

final readonly class WriteTranslateRepository implements WriteTranslateRepositoryInterface
{
    public function __construct(private ReadTranslateRepository $read = new ReadTranslateRepository())
    {
    }

    public function createMany(array $patterns, string $locale): array
    {
        // one that another process has created meanwhile stays as it is
        Batches::each($patterns, static fn (array $part): int => TranslateModel::query()->upsert(
            array_map(static fn (string $pattern): array => ['locale' => $locale, 'pattern' => $pattern, 'hash' => md5($pattern)], $part),
            ['hash', 'locale'],
            ['hash'],
        ));
        $created = [];

        foreach ($this->read->findMany($patterns, $locale) as $translate) {
            $created[md5($translate->pattern)] = $translate;
        }

        return array_map(static fn (string $pattern): Translate => $created[md5($pattern)], $patterns);
    }

    public function delete(TranslateId $translateId): void
    {
        TranslateModel::query()->where('id', '=', $translateId->value)->delete();
    }
}
