<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\GroupKey;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadGroupRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadPathRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Read\ReadTranslateRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WriteGroupRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WriteGroupTranslateRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WritePathRepository;
use EugeneErg\LaravelIcuI18nTranslate\Repositories\Write\WriteTranslateRepository;
use PHPUnit\Framework\Attributes\Test;

use function array_map;
use function str_repeat;

/**
 * The repositories against a real database.
 *
 * @internal
 */
final class RepositoriesTest extends RepositoryTestCase
{
    private ReadGroupRepository $readGroups;

    private WriteGroupRepository $writeGroups;

    private ReadTranslateRepository $readTranslates;

    private WriteTranslateRepository $writeTranslates;

    private WriteGroupTranslateRepository $links;

    private ReadPathRepository $readPaths;

    private WritePathRepository $writePaths;

    protected function setUp(): void
    {
        parent::setUp();
        $this->readGroups = new ReadGroupRepository();
        $this->writeGroups = new WriteGroupRepository();
        $this->readTranslates = new ReadTranslateRepository();
        $this->writeTranslates = new WriteTranslateRepository();
        $this->links = new WriteGroupTranslateRepository();
        $this->readPaths = new ReadPathRepository();
        $this->writePaths = new WritePathRepository();
    }

    #[Test]
    public function groupsAreFoundByTextContextAndLanguage(): void
    {
        $long = str_repeat('Long message. ', 100);
        [$menu, $status, $french, $plain] = $this->writeGroups->createMany([
            new NewGroup('Open', '{0}', 'en', 'menu'),
            new NewGroup('Open', '{0}', 'en', 'status'),
            new NewGroup('Open', '{0}', 'fr', 'menu'),
            new NewGroup($long, '{0}', 'en'),
        ]);

        $this->assertSame([$long, null, 'en', '{0}'], [$plain->originalPattern, $plain->context, $plain->locale, $plain->pattern]);
        $this->assertEquals([$menu, $plain], $this->readGroups->findByKeys([new GroupKey($long), new GroupKey('Open', 'menu'), new GroupKey('open', 'menu')], 'en'));
        $this->assertEquals([$menu, $french], $this->readGroups->findByKeys([new GroupKey('Open', 'menu')]), 'any language');
        $this->assertSame([], $this->readGroups->findByKeys([new GroupKey('Open')]));
        $this->assertEquals([$plain], $this->readGroups->findMany([$plain->id, new GroupId('999')]));
        $this->assertEquals([$status, $french], $this->readGroups->list(1, 2));
    }

    #[Test]
    public function whatAnotherProcessCreatedMeanwhileIsTaken(): void
    {
        $file = $this->writePaths->createMany([new NewPath('file')])[0];

        $create = fn (): array => [
            $this->writeGroups->createMany([new NewGroup('Hi', '{0}', 'en')]),
            $this->writeTranslates->createMany(['Привет'], 'ru'),
            $this->writePaths->createMany([new NewPath('hi', $file->id)]),
        ];

        $this->assertEquals($create(), $create());
        $this->assertCount(1, $this->readGroups->list(0, 10));
    }

    #[Test]
    public function translatesAndTheirLinks(): void
    {
        [$group, $other] = $this->writeGroups->createMany([new NewGroup('{n, plural, one {# file} other {# files}}', '{n, plural, one {0} other {1}}', 'en'), new NewGroup('file', '{0}', 'en')]);
        [$source] = $this->writeTranslates->createMany(['{n} files'], 'en');
        [$one, $few, $number] = $this->writeTranslates->createMany(['{n} файл', '{n} файла', '1'], 'ru');
        [$german] = $this->writeTranslates->createMany(['{n} Dateien'], 'de');
        $links = [
            new GroupTranslate($group->id, '1', $source),
            new GroupTranslate($group->id, '0', $one, $source->id),
            new GroupTranslate($group->id, '1@plural:n=few', $few),
            new GroupTranslate($group->id, '1', $german, $source->id),
            new GroupTranslate($other->id, '0', $one),
        ];
        $this->links->createMany($links);

        $this->assertSame(['1', 'ru'], [$number->pattern, $number->locale]);
        $this->assertEquals($one, $this->readTranslates->findByPattern('{n} файл'));
        $this->assertNull($this->readTranslates->findByPattern('{N} файл'));
        $this->assertEquals([$one, $few], $this->sorted($this->readTranslates->findMany(['{n} файла', '{n} файл', '{n} Dateien'], 'ru')));
        $this->assertEqualsCanonicalizing([$links[1], $links[2]], $this->readTranslates->links([$group->id], ['ru']));
        $this->assertEqualsCanonicalizing([$links[1], $links[4]], $this->readTranslates->linksTo([$one->id]));
        $this->assertCount(5, $this->readTranslates->links([$group->id, $other->id], ['en', 'de', 'ru', 'fr']));
    }

    #[Test]
    public function deletingATranslateRemovesItsLinksAndClearsItAsASource(): void
    {
        [$group] = $this->writeGroups->createMany([new NewGroup('Hi', '{0}', 'en')]);
        [$source] = $this->writeTranslates->createMany(['Hi'], 'en');
        [$russian] = $this->writeTranslates->createMany(['Привет'], 'ru');
        $this->links->createMany([new GroupTranslate($group->id, '0', $source), new GroupTranslate($group->id, '0', $russian, $source->id)]);

        $this->writeTranslates->delete($source->id);

        $this->assertNull($this->readTranslates->findByPattern('Hi'));
        $this->assertEquals([new GroupTranslate($group->id, '0', $russian)], $this->readTranslates->links([$group->id], ['en', 'ru']));
    }

    #[Test]
    public function linksAreDeleted(): void
    {
        [$group] = $this->writeGroups->createMany([new NewGroup('Hi', '{0}', 'en')]);
        [$first, $second] = $this->writeTranslates->createMany(['Привет', 'Здравствуй'], 'ru');
        $links = [
            new GroupTranslate($group->id, '0', $first),
            new GroupTranslate($group->id, '1', $first),
            new GroupTranslate($group->id, '0', $second),
            new GroupTranslate($group->id, '2', $second),
        ];
        $this->links->createMany($links);

        $this->links->deleteMany([$links[0], $links[3]]);
        $this->assertEqualsCanonicalizing([$links[1], $links[2]], $this->readTranslates->links([$group->id], ['ru']));

        $this->links->deleteMany([]);
        $this->assertCount(2, $this->readTranslates->links([$group->id], ['ru']));
    }

    #[Test]
    public function pathsAreTreesOfFiles(): void
    {
        [$group] = $this->writeGroups->createMany([new NewGroup('Hi', '{0}', 'en')]);
        $long = str_repeat('A whole sentence as a key. ', 30);
        [$file, $other] = $this->writePaths->createMany([new NewPath('lang/*.json'), new NewPath('lang/messages.php')]);
        [$key, $branch, $number] = $this->writePaths->createMany([
            new NewPath($long, $file->id, $group->id, 'a note'),
            new NewPath('admin', $other->id),
            new NewPath('1', $file->id, $group->id),
        ]);
        [$leaf] = $this->writePaths->createMany([new NewPath('title', $branch->id, $group->id)]);

        $this->assertEquals($file, $this->readPaths->findRoot('lang/*.json'));
        $this->assertNull($this->readPaths->findRoot($long), 'not a root');
        $this->assertEquals([$file, $other], $this->readPaths->listRoot(0, 10));
        $this->assertEquals([$other], $this->readPaths->listRoot(1, 10));
        $this->assertEquals([$key, $branch, $number], $this->readPaths->listByParentIds([$other->id, $file->id]));
        $this->assertEquals(new Path($key->id, $long, $file->id, $group->id, 'a note'), $this->readPaths->find($key->id));

        $this->writePaths->deleteMany([$leaf->id, $branch->id, $other->id]);

        $this->assertNull($this->readPaths->find($other->id));
        $this->assertNull($this->readPaths->find($leaf->id));
        $this->assertNotNull($this->readPaths->find($key->id));
    }

    #[Test]
    public function deletingAGroupRemovesItsLinksAndLeavesItsPathsWithoutAMessage(): void
    {
        [$group] = $this->writeGroups->createMany([new NewGroup('Hi', '{0}', 'en')]);
        [$translate] = $this->writeTranslates->createMany(['Hi'], 'en');
        $this->links->createMany([new GroupTranslate($group->id, '0', $translate)]);
        [$file] = $this->writePaths->createMany([new NewPath('file')]);
        [$key] = $this->writePaths->createMany([new NewPath('hi', $file->id, $group->id)]);

        $this->writeGroups->delete($group->id);

        $this->assertSame([], $this->readGroups->findMany([$group->id]));
        $this->assertSame([], $this->readTranslates->links([$group->id], ['en']));
        $this->assertNull($this->readPaths->find($key->id)?->groupId);
        $this->assertEquals($translate, $this->readTranslates->findByPattern('Hi'), 'translations are memory: they stay');
    }

    #[Test]
    public function listsLongerThanAStatementTakes(): void
    {
        $numbers = range(1, 2000);
        $groups = $this->writeGroups->createMany(array_map(static fn (int $number): NewGroup => new NewGroup('Text ' . $number, '{0}', 'en'), $numbers));
        $translates = $this->writeTranslates->createMany(array_map(static fn (int $number): string => 'Текст ' . $number, $numbers), 'ru');
        $links = array_map(static fn (Group $group, Translate $translate): GroupTranslate => new GroupTranslate($group->id, '0', $translate), $groups, $translates);
        $this->links->createMany($links);
        [$file] = $this->writePaths->createMany([new NewPath('file')]);
        $paths = $this->writePaths->createMany(array_map(static fn (Group $group): NewPath => new NewPath($group->originalPattern, $file->id, $group->id), $groups));

        $this->assertSame('Text 1234', $groups[1233]->originalPattern);
        $this->assertSame('Текст 1234', $translates[1233]->pattern);
        $this->assertEquals($paths, $this->readPaths->listByParentIds([$file->id]), 'in the order of the file');
        $ids = array_map(static fn (Group $group): GroupId => $group->id, $groups);
        $this->assertCount(2000, $this->readTranslates->links($ids, ['ru']));

        $this->links->deleteMany($links);
        $this->writePaths->deleteMany(array_map(static fn (Path $path): PathId => $path->id, $paths));
        $this->assertSame([], $this->readTranslates->links($ids, ['ru']));
        $this->assertSame([], $this->readPaths->listByParentIds([$file->id]));
    }

    /**
     * @param list<Translate> $translates
     *
     * @return list<Translate>
     */
    private function sorted(array $translates): array
    {
        usort($translates, static fn (Translate $a, Translate $b): int => (int) $a->id->value <=> (int) $b->id->value);

        return $translates;
    }
}
