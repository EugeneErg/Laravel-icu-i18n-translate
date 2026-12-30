# Laravel ICU i18n Translate

Your `lang/` folder in other languages, with one command:

```bash
composer require eugene-erg/laravel-icu-i18n-translate eugene-erg/laravel-google-informal-icu-i18n-translate
php artisan migrate                             # the translation memory
php artisan lang:publish                        # a new app has no lang/ yet: Laravel's own files, in English
php artisan i18n:sync --locale=de --locale=ru   # writes lang/de and lang/ru
```

The second package is Google Translate without a key: good for a first look. For production take
[DeepL, a language model or another provider](#adding-an-external-aineural-translator).

- **Plurals of every language.** `:count apple|:count apples` becomes three forms in Russian: 1 яблоко, 2 яблока, 5 яблок.
- **What people wrote is kept.** Correct a text in the file: the next run knows it is yours and never asks for it again.
  Only what is missing is translated, so you pay for each text once.
- **Your files stay your files.** `:name`, `a|b`, comments, the order of keys: as you wrote them.
- **Your words.** Names that no translation changes and terms with a translation of their own: the [glossary](#glossary).
- **CI knows.** A text that could not be translated or written is listed, and the command fails.

Laravel 12 and 13, PHP 8.2+. SQLite, MySQL, MariaDB, PostgreSQL. [Documentation](https://eugeneerg.github.io/docs/icu-i18n/laravel).

It is the Laravel part of [eugene-erg/icu-i18n-translator](https://github.com/EugeneErg/ICU-i18n-translator): Eloquent
storage, the container binding and the command.

## Requirements

- PHP 8.2+
- Laravel 12 or 13
- `php-intl` extension (for `MessageFormatter` and ICU support)
- `php-mbstring` extension

## Installation

```bash
composer require eugene-erg/laravel-icu-i18n-translate
```

Laravel's package auto-discovery registers the `ServiceProvider` automatically. No entry in `config/app.php` is needed.

## Database Setup

Run the included migrations to create the four tables:

```bash
php artisan migrate
```

The package loads its own migrations via `$this->loadMigrationsFrom(...)` in the service provider, so the migration files don't need to be published to your `database/migrations` folder.

To keep the translator's tables in a database of their own, name its connection before migrating:

```dotenv
ICU_I18N_DB_CONNECTION=translations   # config('icu-i18n.connection'); the default connection when empty
```

The migrations and the models use that connection.

What belongs together is written in one transaction of it, with the message or the file locked: a translation that a
person saves while a provider is still answering is not lost, nor are the old ones when a process stops half-way.

## Configuration

The service provider binds `Translator` into the container, with two lists you can override in your own service
provider:

```php
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;

// providers, tried in order — empty by default. Text translators (TranslatorInterface) and providers of
// whole messages (MessageTranslatorInterface: language models) go in the same list
$this->app->singleton(TranslatorInterface::class . '[]', fn () => [
    app(MyLlmTranslator::class),   // whole messages first
    app(MyDeepLTranslator::class),
]);

// file formats — by default 'php' (lang/en/*.php) and 'json' (lang/en.json) with the Laravel syntax,
// so `:name` and `apple|apples` stay as Laravel writes them
$this->app->singleton(FormatterInterface::class . '[]', fn () => [
    'php' => new PhpArrayFormatter(new LaravelSyntax()),
    'json' => new JsonFormatter(new LaravelSyntax()),
    'xlf' => new XliffFormatter(),   // eugene-erg/xliff-formatter-icu-i18n-translator
]);
```

A provider that fails (an expired key, a service that is down) is in the log of the application as a warning, though the
next one translates.

`config/icu-i18n.php` (`php artisan vendor:publish --tag=icu-i18n-config`) holds the settings of `i18n:sync` and
the database connection.

## Usage

### Translating lang/ with i18n:sync

`php artisan i18n:sync` writes `lang/` in every configured language from its source language:

```bash
php artisan vendor:publish --tag=icu-i18n-config   # config/icu-i18n.php: source, locales, formats
php artisan i18n:sync                              # every language of icu-i18n.locales
php artisan i18n:sync --locale=de --locale=fr      # only these
php artisan i18n:sync --dry-run                    # which files would be written; translates nothing
php artisan i18n:sync --show-machine               # list the keys a provider translated
```

- The source files are `lang/{source}/**/*.php` and `lang/{source}.json`; `lang/vendor/` is left alone.
- A missing file is created. An existing one is read first: what a person wrote there is kept and never sent to a
  provider again; only missing texts are translated. The file is written over itself: comments, key order and
  layout stay, keys the source no longer has are removed (php-array and json formatters 1.2+; an older formatter
  writes the file anew, keeping its texts but not its comments and layout).
- Every file says how many of its texts a provider made: PHP arrays have no place for a "needs review" mark, so
  review them before you commit. A text you correct in the file becomes manual on the next run; to approve texts as
  they are, import the file yourself: `importTranslations('php', 'lang/messages.php', $content, 'ru')`.
- A translation that cannot be a Laravel line (a provider put `|` into it, say) does not stop the sync: it is left
  out of its file, so Laravel shows the source language for it, the rest is written, and the command lists it
  (`Not written: key of file — reason`) and exits with 1, so CI sees it. Write it into the file by hand: the next run keeps it.
- The command uses the formatters named in `icu-i18n.formats` (`php` and `json`), which are registered by default
  with the Laravel syntax. If you bind your own list, keep them in it:

```php
use EugeneErg\JsonFormatterIcuI18nTranslator\JsonFormatter;
use EugeneErg\LaravelSyntaxIcuI18nTranslator\LaravelSyntax;
use EugeneErg\PhpArrayFormatterIcuI18nTranslator\PhpArrayFormatter;

$this->app->singleton(FormatterInterface::class . '[]', fn () => [
    'php' => new PhpArrayFormatter(new LaravelSyntax()),
    'json' => new JsonFormatter(new LaravelSyntax()),
]);
```

`--retranslate=checkout` has the machine translations of the messages with that word made again, see
[Glossary](#glossary).

One text may need two translations: "Open" of a menu and "Open" of an order. Say what a message is about by its Laravel
key in `config/icu-i18n.php`:

```php
'contexts' => [
    'orders.status.*' => 'state of an order',   // lang/en/orders.php
    'admin/*.button' => 'command on a button',  // lang/en/admin/…
],
```

`*` is any part of a key, dots included, and the first pattern that fits counts. The messages that got a new context
are translated again on the next run; those a person wrote stay. The command names the patterns no message has: a typo,
perhaps.

The command is a thin wrapper for scripts and CI; the work is done by `LangSync`, which code can call itself. It is
[`eugene-erg/sync-icu-i18n-translator`](https://github.com/EugeneErg/sync-icu-i18n-translator) set up for `lang/`:

```php
use EugeneErg\LaravelIcuI18nTranslate\Sync\LangSync;

foreach (app(LangSync::class)->sync('en', ['ru', 'de'])->files as $file) {   // dryRun: true to only plan
    // $file->path, $file->action (SyncAction::Created|Updated|Unchanged), $file->machineKeys, $file->unwritten
}
```

`SyncedFile`, `SyncAction` and `SyncException` are the sync package's (`EugeneErg\SyncIcuI18nTranslator\…`).

Machine translations a person checked are approved in code, with the core's
`$translator->approveMachineTranslations($groupId, 'ru')` (translator 4.2).

### Glossary

Names no translation changes, and words with a translation of their own:

```php
// config/icu-i18n.php
'glossary' => [
    'keep' => ['Acme Pay', 'GitHub'],
    'terms' => ['checkout' => ['ru' => 'оформление заказа', 'de' => 'Kasse']],
],
```

- Names are guaranteed with every provider: they go as placeholders and come back as they were.
- Terms are given to the providers that can follow them: language models, in the case and the number the sentence needs.
  DeepL, Google Cloud Advanced and Amazon take a glossary you made in their service, see their packages.
- What is translated already does not change by itself. Have the messages of a word translated again, but for what people
  wrote:

```bash
php artisan i18n:sync --retranslate=checkout --retranslate="Acme Pay"
```

See [Glossary](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/providers.md#glossary) of the translator.

### Adding an external AI/neural translator

Take a ready one ([deepl](https://github.com/EugeneErg/deepl-icu-i18n-translator),
[google-cloud](https://github.com/EugeneErg/google-cloud-icu-i18n-translator),
[azure](https://github.com/EugeneErg/azure-icu-i18n-translator),
[amazon](https://github.com/EugeneErg/amazon-icu-i18n-translator),
[libretranslate](https://github.com/EugeneErg/libretranslate-icu-i18n-translator)) or implement `TranslatorInterface`:

```php
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;

class MyTranslator implements TranslatorInterface
{
    public function canTranslate(string $toLocale, ?string $fromLocale = null): bool
    {
        return in_array($toLocale, ['fr', 'de', 'es', 'ja'], true);
    }

    /**
     * All the texts to translate at once. $text->pattern is strings and Variable placeholders ({count}): give every
     * placeholder back as it is. A text you leave out goes to the next provider.
     */
    public function translate(TranslationRequest $request): TranslationResult
    {
        $translated = [];

        foreach ($request->texts as $index => $text) {
            $translated[$index] = new Translated(array_map(
                fn (string|Variable $part) => $part instanceof Variable ? $part : MyApi::translate($part, $request->toLocale),
                $text->pattern,
            ), 'en');   // the language of the text: asked for when $request->fromLocale is null
        }

        return new TranslationResult($translated);
    }
}
```

Then register it:

```php
$this->app->singleton(TranslatorInterface::class . '[]', fn() => [
    app(MyTranslator::class),
]);
```

Language models translate whole ICU messages (`MessageTranslatorInterface`): take
[eugene-erg/llm-icu-i18n-translator](https://github.com/EugeneErg/llm-icu-i18n-translator) or
[eugene-erg/claude-icu-i18n-translator](https://github.com/EugeneErg/claude-icu-i18n-translator) and put the
`LlmTranslator` in the same list, before the text translators.

The rest works in code. Resolve the `Translator` from the container wherever you need it:

```php
use EugeneErg\IcuI18nTranslator\Translator;

$translator = app(Translator::class);
```

### Translating plain text

```php
// Translate "Hello world" from English to French.
// The external translator is called on the first request; the result is cached.
$result = $translator->translateText(
    text: 'Hello world',
    toLocale: 'fr',
    fromLocale: 'en',
);
// → "Bonjour le monde"

// Auto-detect the source language (requires a TranslatorInterface that supports detection)
$result = $translator->translateText(
    text: 'Hello world',
    toLocale: 'de',
);
```

### Translating ICU messages

ICU Message Format lets you embed pluralisation, date formatting, and conditional logic directly in your strings:

```php
$pattern = '{count, plural, one {# unread message} other {# unread messages}}';

$result = $translator->translateMessage(
    pattern: $pattern,
    values: ['count' => 3],
    toLocale: 'fr',
    fromLocale: 'en',
);
// → "3 messages non lus"
```

The translator understands which "case" applies for the given values, looks up or creates only the necessary database entries, and returns the formatted string.

### Working with files and formatters

The `Translator` can import and export translation files in any format you provide a formatter for:

```php
// Import the source file
$translator->addFile(
    format: 'json',
    name: 'messages',
    content: file_get_contents(lang_path('en.json')),
    locale: 'en',
);

// Import translations you already have
$translator->importTranslations('json', 'messages', file_get_contents(lang_path('fr.json')), 'fr');

// Export the file in another language (missing translations are made by the providers)
file_put_contents(lang_path('de.json'), $translator->getFile('json', 'messages', 'de'));
```

Ready formats are packages: JSON, PHP arrays (`lang/*/*.php`, parsed, never executed), YAML, Android `strings.xml`.
See [the core README](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/formats.md) for the list and
for writing your own `FormatterInterface`.

### Managing translations manually

You can read, update, or delete translations without going through the external API:

```php
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;

// List groups (paginated, page 1, 20 per page)
$groups = $translator->getGroups(pageSize: 20, page: 1);

// Read all translation variants for a group in a given locale
$variants = $translator->getTranslates(new GroupId('42'), 'fr');
// Returns array<string, DataTransferObjects\Translate> keyed by variant key ('0', '1', etc.)

// Manually set a translation variant
$translator->setTranslate(new GroupId('42'), key: '0', locale: 'fr', pattern: 'Bonjour');

// Remove a variant from a group
$translator->deleteTranslateFromGroup(new GroupId('42'), key: '0', locale: 'fr');
```

## With Laravel's own localisation, not instead of it

Your application keeps reading `lang/` with `__()` and `trans_choice()`; this package writes those files, and needs its
database only when it translates. You can also translate in code, at run time, messages that are in no file.

Do without it when people translate everything by hand, or when a team of translators needs an editor with roles and
discussion: then a platform such as Crowdin, Lokalise or Weblate fits better.

## Architecture

```
Your Application
       │
       ▼
  Translator (core: eugene-erg/icu-i18n-translator)
  ├── ICU Message Format Parser
  ├── TranslatorInterface[]       ← you implement these (DeepL, GPT, etc.)
  ├── FormatterInterface[]        ← you implement these (JSON, YAML, etc.)
  └── Repository interfaces
            │
            ▼
  This Package (laravel-icu-i18n-translate)
  ├── Eloquent Models
  │   ├── GroupModel        (icu_i18n_groups)
  │   ├── TranslateModel    (icu_i18n_translates)
  │   ├── GroupTranslateModel (icu_i18n_group_translates)
  │   └── PathModel         (icu_i18n_paths)
  └── Repositories (Read/Write) implementing the core interfaces
```

### Database schema

| Table | Purpose |
|---|---|
| `icu_i18n_groups` | One row per unique ICU pattern + context + source locale combination (unique `hash` + `locale`) |
| `icu_i18n_translates` | One row per unique translated pattern per locale |
| `icu_i18n_group_translates` | Pivot: maps a group variant key to a translated pattern |
| `icu_i18n_paths` | Hierarchical key tree for file-based translation organisation; `note` keeps what a file explains about a message to a translator |

## Upgrading to 6.3

Run the migrations: `icu_i18n_paths` gets a column with a unique index, so that two processes that add the same new file
at once make one. Nothing stored is changed.

```bash
php artisan migrate
```

## Upgrading to 6.x

For `eugene-erg/icu-i18n-translator` 5: a sync of 400 keys makes tens of queries instead of thousands. No migrations.

- Update the providers and formats together with this package: `composer update "eugene-erg/*" -W`.
- A provider of your own has one method for texts, `translate(TranslationRequest $request): TranslationResult`, see
  [Upgrading to 5.x](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/upgrading.md#upgrading-to-5x) of the translator.
- `LangSync::sync()` returns a `SyncResult`: what it returned is in its `files`.
- `icu-i18n.contexts` is new; a published config without it works.

## Upgrading to 5.x

Version 5 lets a key be longer than 255 characters (a key of `lang/*.json` is a whole sentence) and runs on
PostgreSQL, MySQL and MariaDB as on SQLite. Run the migrations:

```bash
php artisan migrate
```

- `icu_i18n_paths.value` becomes `TEXT`; keys are found by a new `value_hash` column (md5 of the key), unique per
  parent. Rolling the migration back fails while a key is longer than 255 characters.
- `i18n:sync` runs on [`eugene-erg/sync-icu-i18n-translator`](https://github.com/EugeneErg/sync-icu-i18n-translator):
  `SyncedFile`, `SyncAction` and `SyncException` moved from `EugeneErg\LaravelIcuI18nTranslate\Sync` to
  `EugeneErg\SyncIcuI18nTranslator`, and `LangSync::files()` returns its `CatalogFile`s; `LangFile` is gone.
  The files, their names in the translator and the output of the command stay the same.
- Fixed: a fresh install on MySQL or MariaDB failed on the paths index (an expression index MySQL does not take in
  that form), and storing a translation link on PostgreSQL asked for an `id` column the links table does not have.

## Upgrading to 4.x

Version 4 uses the translator 4: a file can say more about a message than its text. A context (PO `msgctxt`)
tells apart the same text, and a note for translators (PO `#.`, XLIFF `<note>`, a String Catalog comment) is kept
with the key and given to language-model providers. Run the migrations:

```bash
php artisan migrate
```

- `icu_i18n_paths` gets a nullable `note` column.
- Your own formatters wrap their messages in `Message`; see the core's
  [Upgrading to 4.x](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/upgrading.md#upgrading-to-4x).
- Update the formatter packages together with this one: their versions for the translator 4 are json, php-array,
  yaml 1.1, xliff and xcstrings 1.2, po 1.1, android 2.2.

## Upgrading to 3.x

Version 3 uses the translator 3: formats get a `TranslationFile` (a file can hold several languages, as XLIFF and PO
do) and parse messages with a `MessageSyntaxInterface`. There are no new migrations.

- `addFile(..., asTranslation: true)` is now `importTranslations($format, $name, $content, $locale)`.
- `getFile($format, $name, ...$locales)`: the locale is positional, `locale:` is no longer a named argument.
- Your own formatters implement the new `FormatterInterface`; see the core's
  [Upgrading to 3.x](https://github.com/EugeneErg/ICU-i18n-translator/blob/main/docs/upgrading.md#upgrading-to-3x).

## Upgrading to 2.x

Version 2 uses [`eugene-erg/icu-i18n-translator` 2](https://github.com/EugeneErg/ICU-i18n-translator) (plural form slots, translation import, machine/manual translations, batch translation, locale normalization). Run the migrations:

```bash
php artisan migrate
```

- `locale` columns grow to 35 characters: ICU spellings such as `zh_Hant_TW` or `sr_Latn_RS` did not fit into 8.
- A group is unique per text, context **and locale**: the same text may be a message in several source languages (before, the second one failed on the unique index).
- Stored locales are rewritten to the spelling the translator uses now (`en-US` → `en_US`, `EN` → `en`). Rows that become duplicates are merged into the oldest one; when both merged groups have a translation for the same key and language, the one of the oldest group is kept.

No code changes are needed in your application unless you implemented the translator interfaces yourself:
`ReadTranslateRepositoryInterface` has a new method `groupLinksByKey()` (implemented here), and `Translator::addFile()` now returns an `ImportResult`.

Also fixed in this version: `getFiles()` listed every path instead of the files only, and `getGroups()`/`getFiles()` pages had no stable order.

## Testing

The package ships with a feature test suite that covers the repositories, the migrations and `i18n:sync` against
an SQLite in-memory database using Orchestra Testbench; CI runs it on PostgreSQL, MySQL and MariaDB too.

```bash
composer install
composer check      # pint --test + phpstan (level max, larastan, strict rules) + phpunit
DB_TEST_URL=pgsql://user:password@127.0.0.1:5432/db vendor/bin/phpunit   # on a server (mysql://, mariadb://)
```

The database a server URL names is wiped by the tests. To add your own tests, extend `Tests\Feature\RepositoryTestCase`,
which configures the database and runs the package migrations.

## Contributing

1. Fork the repository.
2. Create a feature branch.
3. Fix a bug or add a feature.
4. Add tests that cover the change.
5. Run `./vendor/bin/phpunit` and `./vendor/bin/phpstan analyse` — both must pass.
6. Open a pull request.

## Supported versions

| Version | Since | Bug fixes | Security fixes |
|---|---|---|---|
| 6.x — LTS | 2026-12-22 | until 7.0 | until 2028-12-22 |
| 5.x | 2026-12-02 | — | until 2027-12-02 |
| 4.x | 2026-12-01 | — | until 2027-06-02 |

What the rows promise, and how to report a vulnerability: the [support policy](https://github.com/EugeneErg/.github/blob/main/SUPPORT.md) and the [security policy](https://github.com/EugeneErg/.github/blob/main/SECURITY.md).

What changed in each version: [releases](https://github.com/EugeneErg/Laravel-icu-i18n-translate/releases).

## License

MIT, see [LICENSE](LICENSE).
