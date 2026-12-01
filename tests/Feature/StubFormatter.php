<?php

declare(strict_types=1);

namespace Tests\Feature;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Parser;

use function is_array;
use function is_string;

use const JSON_UNESCAPED_UNICODE;

/**
 * Formatter stub for testing.
 *
 * parse()  → $nextParse (set by the test before calling addFile): nested arrays of ICU
 *            messages, given as strings, Types or Message.
 * format() → JSON of the flattened messages, so getFile() assertions can check for
 *            translated strings.
 */
final class StubFormatter implements FormatterInterface
{
    /**
     * @var array<array-key, mixed>|null
     */
    public array|null $nextParse = null;

    public FilePathContainer|null $lastFormatted = null;

    /**
     * @param array<array-key, mixed> $data
     */
    private static function tree(array $data): FilePathContainer
    {
        $children = [];

        foreach ($data as $key => $value) {
            $children[$key] = match (true) {
                is_array($value) => self::tree($value),
                $value instanceof Message => $value,
                $value instanceof Types => new Message($value),
                default => new Message((new Parser())->parse(is_string($value) ? $value : '')),
            };
        }

        return new FilePathContainer($children);
    }

    public function languages(): FileLanguages
    {
        return FileLanguages::One;
    }

    public function parse(string $content, string $locale): TranslationFile
    {
        return TranslationFile::single($locale, self::tree($this->nextParse ?? []));
    }

    public function format(TranslationFile $file): string
    {
        $this->lastFormatted = $file->first();

        return (string) json_encode($this->flatten($file->first()), JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, string>
     */
    private function flatten(FilePathContainer $container, string $prefix = ''): array
    {
        $result = [];

        foreach ($container->children as $key => $child) {
            $fullKey = $prefix !== '' ? "{$prefix}.{$key}" : (string) $key;

            if ($child instanceof FilePathContainer) {
                $result += $this->flatten($child, $fullKey);
            } else {
                $result[$fullKey] = (string) $child->types;
            }
        }

        return $result;
    }
}
