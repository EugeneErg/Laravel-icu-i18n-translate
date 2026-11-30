<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\Exceptions\FileNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\FormatNotFoundException;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\Test;

/**
 * Integration tests: file-tree methods of Translator.
 *
 * Covers: addFile, getFile, findFile, getFiles, getFileBranch,
 *         createEmptyFile, addFilePath, deleteFileBranch, deleteTranslate.
 *
 * Uses a StubFormatter that stores the last formatted/parsed FilePathContainer
 * so tests can verify round-trip fidelity without a real JSON/YAML parser.
 *
 * @internal
 */
final class TranslatorFileServiceTest extends RepositoryTestCase
{
    // =========================================================================
    // addFile / getFile
    // =========================================================================

    #[Test]
    public function addFileParsesContentAndPersistsGroupsForEachKey(): void
    {
        $formatter = new StubFormatter();
        $formatter->nextParse = new FilePathContainer([
            'greeting' => 'Hello world',
            'farewell' => 'Goodbye',
        ]);

        $translator = $this->makeTranslator(formatter: $formatter);
        $translator->addFile('stub', 'messages', '{}', 'en');

        // Both keys must appear as root path → child nodes
        $root = $translator->findFile('messages');
        $this->assertNotNull($root);

        $children = $translator->getFileBranch($root->id);
        $keys = array_map(static fn ($p) => $p->value, $children);
        $this->assertContains('greeting', $keys);
        $this->assertContains('farewell', $keys);
    }

    #[Test]
    public function addFileHandlesNestedFilePathContainer(): void
    {
        $formatter = new StubFormatter();
        $formatter->nextParse = new FilePathContainer([
            'auth' => new FilePathContainer([
                'login' => 'Log in',
                'logout' => 'Log out',
            ]),
        ]);

        $translator = $this->makeTranslator(formatter: $formatter);
        $translator->addFile('stub', 'messages', '{}', 'en');

        $root = $translator->findFile('messages');
        $this->assertNotNull($root);
        $children = $translator->getFileBranch($root->id);
        $this->assertCount(1, $children);
        $this->assertSame('auth', $children[0]->value);

        $nested = $translator->getFileBranch($children[0]->id);
        $nestedKeys = array_map(static fn ($p) => $p->value, $nested);
        $this->assertContains('login', $nestedKeys);
        $this->assertContains('logout', $nestedKeys);
    }

    #[Test]
    public function addFileHandlesIcuPatternAsTypesObject(): void
    {
        $parser = $this->makeParser();
        $formatter = new StubFormatter();
        $formatter->nextParse = new FilePathContainer([
            'items' => $parser->parse('{count, plural, one {# item} other {# items}}'),
        ]);

        $translator = $this->makeTranslator(formatter: $formatter);
        $translator->addFile('stub', 'messages', '{}', 'en');

        $root = $translator->findFile('messages');
        $this->assertNotNull($root);
        $children = $translator->getFileBranch($root->id);
        $this->assertCount(1, $children);
        $this->assertSame('items', $children[0]->value);
        // The path must be linked to a group
        $this->assertNotNull($children[0]->groupId);
    }

    #[Test]
    public function getFileCallsFormatterWithTranslatedContent(): void
    {
        $formatter = new StubFormatter();
        $formatter->nextParse = new FilePathContainer(['greeting' => 'Hello']);

        $translator = $this->makeTranslator(
            dictionary: ['fr' => ['Hello' => 'Bonjour']],
            formatter: $formatter,
        );
        $translator->addFile('stub', 'messages', '{}', 'en');

        // Pre-translate so the FR variant is cached
        $translator->translateText('Hello', 'fr', 'en');

        $formatted = $translator->getFile('stub', 'messages', 'fr');

        // StubFormatter::format just JSON-encodes the container's leaf patterns
        $this->assertJson($formatted);
        $this->assertNotSame('[]', $formatted);
        $this->assertStringContainsString('Bonjour', $formatted);
    }

    #[Test]
    public function getFileThrowsFormatNotFoundWhenFormatUnknown(): void
    {
        $translator = $this->makeTranslator();

        $this->expectException(FormatNotFoundException::class);
        $translator->getFile('nonexistent_format', 'messages', 'en');
    }

    #[Test]
    public function addFileThrowsFormatNotFoundWhenFormatUnknown(): void
    {
        $translator = $this->makeTranslator();

        $this->expectException(FormatNotFoundException::class);
        $translator->addFile('nonexistent_format', 'messages', '{}', 'en');
    }

    #[Test]
    public function getFileThrowsFileNotFoundWhenFileDoesNotExist(): void
    {
        $translator = $this->makeTranslator();

        $this->expectException(FileNotFoundException::class);
        $translator->getFile('stub', 'nonexistent', 'en');
    }

    #[Test]
    public function addFileCalledTwiceForSameNameUpdatesExistingPaths(): void
    {
        $formatter = new StubFormatter();
        $formatter->nextParse = new FilePathContainer(['greeting' => 'Hello']);
        $translator = $this->makeTranslator(formatter: $formatter);
        $translator->addFile('stub', 'messages', '{}', 'en');

        // Call again with same file name — should not create a duplicate root
        $formatter->nextParse = new FilePathContainer(['greeting' => 'Hello', 'farewell' => 'Goodbye']);
        $translator->addFile('stub', 'messages', '{}', 'en');

        $files = $translator->getFiles(pageSize: 50);
        $roots = array_filter($files, static fn ($f) => $f->value === 'messages');
        $this->assertCount(1, $roots, 'Duplicate root path must not be created');
    }

    // =========================================================================
    // findFile
    // =========================================================================

    #[Test]
    public function findFileReturnsRootPathByName(): void
    {
        $formatter = new StubFormatter();
        $formatter->nextParse = new FilePathContainer(['k' => 'v']);
        $translator = $this->makeTranslator(formatter: $formatter);
        $translator->addFile('stub', 'validation', '{}', 'en');

        $path = $translator->findFile('validation');

        $this->assertNotNull($path);
        $this->assertSame('validation', $path->value);
        $this->assertNull($path->parentId);
    }

    #[Test]
    public function findFileReturnsNullWhenFileNotRegistered(): void
    {
        $translator = $this->makeTranslator();

        $this->assertNull($translator->findFile('does_not_exist'));
    }

    // =========================================================================
    // getFiles (pagination)
    // =========================================================================

    #[Test]
    public function getFilesReturnsPaginatedRootPaths(): void
    {
        $translator = $this->makeTranslator();
        $translator->createEmptyFile('a');
        $translator->createEmptyFile('b');
        $translator->createEmptyFile('c');

        $page1 = $translator->getFiles(pageSize: 2, page: 1);
        $page2 = $translator->getFiles(pageSize: 2, page: 2);

        $this->assertCount(2, $page1);
        $this->assertCount(1, $page2);
    }

    #[Test]
    public function getFilesReturnsEmptyArrayWhenNoFiles(): void
    {
        $translator = $this->makeTranslator();

        $this->assertSame([], $translator->getFiles(pageSize: 10));
    }

    // =========================================================================
    // createEmptyFile / addFilePath / getFileBranch
    // =========================================================================

    #[Test]
    public function createEmptyFileCreatesRootPathAndReturnsId(): void
    {
        $translator = $this->makeTranslator();

        $pathId = $translator->createEmptyFile('routes');

        $found = $translator->findFile('routes');
        $this->assertNotNull($found);
        $this->assertSame($pathId->value, $found->id->value);
    }

    #[Test]
    public function addFilePathCreatesChildUnderParent(): void
    {
        $translator = $this->makeTranslator();
        $parentId = $translator->createEmptyFile('lang');

        $childId = $translator->addFilePath($parentId, 'en');

        $children = $translator->getFileBranch($parentId);
        $this->assertCount(1, $children);
        $this->assertSame('en', $children[0]->value);
        $this->assertSame($childId->value, $children[0]->id->value);
    }

    #[Test]
    public function getFileBranchReturnsOnlyDirectChildren(): void
    {
        $translator = $this->makeTranslator();
        $root = $translator->createEmptyFile('lang');
        $child = $translator->addFilePath($root, 'en');
        $translator->addFilePath($child, 'deep'); // grandchild

        $branch = $translator->getFileBranch($root);

        $this->assertCount(1, $branch);
        $this->assertSame('en', $branch[0]->value);
    }

    #[Test]
    public function getFileBranchReturnsEmptyArrayForLeafNode(): void
    {
        $translator = $this->makeTranslator();
        $root = $translator->createEmptyFile('lang');
        $leaf = $translator->addFilePath($root, 'en');

        $this->assertSame([], $translator->getFileBranch($leaf));
    }

    // =========================================================================
    // deleteFileBranch
    // =========================================================================

    #[Test]
    public function deleteFileBranchRemovesRootAndAllDescendants(): void
    {
        $translator = $this->makeTranslator();
        $root = $translator->createEmptyFile('lang');
        $child = $translator->addFilePath($root, 'en');
        $translator->addFilePath($child, 'deep');

        $translator->deleteFileBranch($root);

        $this->assertNull($translator->findFile('lang'));
        $this->assertSame([], $translator->getFiles(pageSize: 50));
    }

    #[Test]
    public function deleteFileBranchIsNoOpForNonExistentPath(): void
    {
        $translator = $this->makeTranslator();
        $root = $translator->createEmptyFile('lang');
        $translator->deleteFileBranch($root); // delete once

        // delete again — should not throw
        $translator->deleteFileBranch($root);
        $this->assertNull($translator->findFile('lang'));
    }

    #[Test]
    public function deleteFileBranchOnlyRemovesTargetSubtree(): void
    {
        $translator = $this->makeTranslator();
        $rootA = $translator->createEmptyFile('fileA');
        $rootB = $translator->createEmptyFile('fileB');

        $translator->deleteFileBranch($rootA);

        $this->assertNull($translator->findFile('fileA'));
        $this->assertSame($rootB->value, $translator->findFile('fileB')?->id->value);
    }

    // =========================================================================
    // deleteTranslate
    // =========================================================================

    #[Test]
    public function deleteTranslateRemovesTranslateById(): void
    {
        $translator = $this->makeTranslator(['fr' => ['Hello' => 'Bonjour']]);
        $translator->translateText('Hello', 'fr', 'en');
        $groups = $translator->getGroups(pageSize: 10);
        $this->assertCount(1, $groups);
        $stored = $translator->setTranslate($groups[0]->id, '0', 'fr', 'Salut');

        $translator->deleteTranslate($stored->id);

        $this->assertNull($translator->getTranslates($groups[0]->id, 'fr')[0]->pattern, 'the link went with the translate');
        $this->assertSame('Bonjour', $translator->translateText('Hello', 'fr', 'en'), 'translated again');
    }
    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * @param array<string, array<string, string>> $dictionary
     */
    private function makeTranslator(
        array $dictionary = [],
        string $sourceLocale = 'en',
        StubFormatter|null $formatter = null,
    ): Translator {
        $stub = new StubTranslator($dictionary, $sourceLocale);
        $formatter ??= new StubFormatter();

        $this->application()->instance(TranslatorInterface::class . '[]', [$stub]);
        $this->application()->instance(FormatterInterface::class . '[]', ['stub' => $formatter]);
        $this->application()->forgetInstance(Translator::class);

        return $this->application()->make(Translator::class);
    }

    private function makeParser(): Parser
    {
        return $this->application()->make(Parser::class);
    }
}
