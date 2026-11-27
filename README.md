# PHP 8.6 Breaks Checker (`php86bc.php`)

A CLI static analysis tool built with `nikic/php-parser` v5 to scan a single folder or multiple PHP files for **PHP 8.6-only** deprecations, removals, and backward-incompatible changes.

Clean files and valid constructs are intentionally ignored so the generated HTML report stays concise and free of junk.

## Requirements

- PHP 8.1 or higher (CLI)
- Composer (`nikic/php-parser` ^5.0)

## Installation

```bash
composer install
```

## Usage

```bash
php php86bc.php [OPTIONS] [TARGET ...]
```

- **No target specified:** scans the current working directory.
- **Single folder:** `php php86bc.php C:\path\to\project`
- **Multiple files (or mixed files and folders):** `php php86bc.php src/index.php src/helpers.php lib/`

### Options

| Option | Description |
| --- | --- |
| `-i`, `--ignore=<GLOB>` | Ignore folders or files matching a glob pattern (`*`, `**`, `?`, `[...]`). Repeatable and supports comma-separated lists. |
| `-o`, `--output=<PATH>` | Output file or directory for the single-file HTML report. Always suffixed with `-YYYY-MM-DD.html`. See [Report Output Naming](#report-output-naming) below. |
| `-e`, `--ext=<LIST>` | Comma-separated file extensions to scan. Default: `php`. |
| `-V`, `--version` | Display version information. |
| `-h`, `--help` | Display CLI help text. |

### Report Output Naming

The generated HTML report always ends with `-YYYY-MM-DD.html`:

- **When `--output` is omitted:** writes `./php86-report-YYYY-MM-DD.html` in the current working directory.
- **When `--output` is a file path:** uses the file name (without `.html`/`.htm`) as the report prefix, e.g. `--output=reports/myapp.html` writes `reports/myapp-YYYY-MM-DD.html`.
- **When `--output` is a directory path:** chooses the report prefix based on the scan target:
  1. **Single folder target** (or no target, scanning CWD): uses the folder name, e.g. `<dir>/<folder>-YYYY-MM-DD.html`.
  2. **Single file target:** uses `<folder>-<filename>`, e.g. `src/App.php` writes `<dir>/src-App.php-YYYY-MM-DD.html`.
  3. **Multiple targets:** uses the MD5 hash of all input targets, e.g. `<dir>/<md5>-YYYY-MM-DD.html`.

### Examples

```bash
# Scan the current working directory
php php86bc.php

# Scan a folder while ignoring vendor, cache, and test fixtures
php php86bc.php C:\projects\myapp --ignore="vendor/**,cache/**,tests/fixtures/*"

# Scan specific files and write the report to a custom folder
php php86bc.php src/App.php src/Legacy.php --output=reports/

# Show help
php php86bc.php --help
```

### Exit Codes

- `0`: No PHP 8.6 compatibility issues found (or `--help` / `--version`).
- `1`: One or more PHP 8.6 issues were detected.
- `2`: Invalid CLI arguments or I/O error.

## What Is Checked (PHP 8.6 Only)

### Core Language & Syntax Deprecations
- Using `namespace` as a class constant name.
- `return` statements directly inside a `finally` block.
- Nullable return type (`?array` / `array|null`) on `__debugInfo()`.
- Returning a value (`return $expr;`) or using `yield` / `yield from` inside `__construct()` or `__destruct()` (bare `return;` is allowed and ignored).
- Declaring a standalone function named `readonly`.
- Using `let` or `is` as a class, interface, trait, enum, function, constant (`const` / `define()`), `class_alias()` target, or `use` alias.
- Using `_` as a constant name (`const` / `define()`) or as a class/constant alias in `use`.
- Passing a 3rd argument (`$case_insensitive`) to `define()`.
- Calling `is_a()` or `is_subclass_of()` with a string first argument when `$allow_string` is `false`.

### Deprecated Functions, Constants & Methods
- All 16 `mbregex` (Oniguruma) functions: `mb_ereg`, `mb_ereg_match`, `mb_ereg_replace`, `mb_ereg_replace_callback`, `mb_ereg_search*`, `mb_eregi`, `mb_eregi_replace`, `mb_regex_encoding`, `mb_regex_set_options`, `mb_split`.
- Type-check/cast aliases: `is_double()`, `is_long()`, `is_integer()`, `doubleval()`.
- `metaphone()`, `strcoll()`, `SORT_LOCALE_STRING`.
- `spl_classes()`, `spl_object_hash()`.
- `mysqli_get_charset()`, `mysqli::get_charset()`, `mysqli_stmt_init()`, `mysqli::stmt_init()`, and `new mysqli_stmt($conn)` without `$query`.
- `php://filter/` URLs with more than 16 chained filters.
- `SessionHandlerInterface` implementations missing `create_sid()` or `validateId()`, and `SessionHandler::validateId()` overrides missing a return type.
- Deprecated `ArrayIterator` methods (`getFlags`, `setFlags`, `asort`, `ksort`, `uasort`, `uksort`, `natsort`, `natcasesort`, `serialize`, `unserialize`).
- Deprecated `SplFileObject` CSV methods (`fgetcsv`, `fputcsv`, `setCsvControl`, `getCsvControl`).
- Passing objects to `array_walk()`, `array_walk_recursive()`, `http_build_query()`, `mb_convert_variables()`, `deflate_init()`, or `inflate_init()`.
- Subclasses of `DateTime`, `DateTimeImmutable`, `DateTimeZone`, `DateInterval`, and `DatePeriod` overriding methods that gained tentative `static` return types.

### Backward Incompatible Changes & Global Conflicts
- Global (non-namespaced) function declarations conflicting with newly added PHP 8.6 functions (including `clamp()`, `grapheme_strrev()`, `mysqli_quote_string()`, `stream_last_errors()`, `stream_clear_errors()`, etc.).
- Global (non-namespaced) class/enum declarations conflicting with newly added PHP 8.6 global classes/enums (`SortDirection`, `StreamError`, `StreamException`, `StreamErrorStore`, `StreamErrorMode`, `StreamErrorCode`, `StreamPollHandle`, `IntlNumberRangeFormatter`, etc.).
- `unpack()` format strings with `<` or `>` immediately after a format code.
- `setlocale()` invalid array argument combinations.
- `linkinfo('')` with an empty string.
- `stream_context_set_default()` with `error_mode`, `error_store`, or `error_handler`.
- Invalid literal flags/ranges for `array_filter()`, `array_change_key_case()`, `scandir()`, `pcntl_alarm()`, and `pcntl_exec()`.
- `SoapClient` / `SoapServer` `"classmap"` option containing integer keys or non-array values.
- `serialize()` on `ZipArchive`, and `ZipArchive::extractTo()` with non-string entries in `$files`.
- `deflate_init()` / `inflate_init()` non-int literal values for `level`, `memory`, `window`, or `strategy`.
- `Phar::addEmptyDir('/.phar')`.
- `session_encode() === false` / `!== false` comparisons (now returns `""` for empty sessions).
- External writes to `DOMNode`/`DOMDocument`/`DOMEntity` `public private(set)` properties.
- `clone` on COM `variant` objects.
- `IntlBreakIterator::getPartsIterator()` passed a string literal argument.
- NUL bytes in string literals passed to functions that now throw `ValueError` (`getenv`, `putenv`, `dl`, `openlog`, `parse_str`, `setlocale`, `proc_open`, `session_module_name`, `SimpleXMLElement`, `file_exists`, `stat`, `lstat`, etc.).

## Reference Resources

All checks are derived strictly from official PHP 8.6 documentation and RFCs:

- [PHP 8.6 Official UPGRADING Guide (`php/php-src`)](https://github.com/php/php-src/blob/PHP-8.6/UPGRADING)
- [PHP Manual: Migrating from PHP 8.5.x to PHP 8.6.x](https://www.php.net/manual/en/migration86.php)
- [PHP Manual: Deprecated Features in PHP 8.6](https://www.php.net/manual/en/migration86.deprecated.php)
- [PHP Manual: Backward Incompatible Changes in PHP 8.6](https://www.php.net/manual/en/migration86.incompatible.php)
- [RFC: Deprecations for PHP 8.6](https://wiki.php.net/rfc/deprecations_php_8_6)
- [RFC: Deprecate mbregex (EOL Oniguruma)](https://wiki.php.net/rfc/eol-oniguruma)
- [RFC: Deprecate returning values / generators in `__construct()` and `__destruct()`](https://wiki.php.net/rfc/deprecate-return-value-from-construct)
- [RFC: Limit maximum number of `php://filter` chains](https://wiki.php.net/rfc/limit-maximum-number-of-filter-chains)
- [RFC: Secure Session Defaults](https://wiki.php.net/rfc/session_security_defaults)
- [RFC: `pack()` / `unpack()` endianness modifiers](https://wiki.php.net/rfc/pack-unpack-endianness-signed-integers-support)
- [RFC: Stream Errors API](https://wiki.php.net/rfc/stream_errors)
- [RFC: Add `clamp()` function](https://wiki.php.net/rfc/clamp_v2)
