# PHP 8.6 Breaks Checker (`php86bc.php`) - Implementation Plan

This plan tracks the progress of building the PHP 8.6 compatibility & deprecation checker CLI tool so work can be resumed seamlessly if interrupted.

## Requirements
- [x] Read and follow `AGENTS.md` (PSR-1/PSR-12, no alternative control syntax, no whitespace alignment, no git/DB mutations, do not run `phpcs` automatically).
- [x] Research official PHP 8.6 `UPGRADING` notes from `php/php-src` (`PHP-8.6` branch).
- [x] Create `PLAN.md` and `composer.json` with `nikic/php-parser` ^5.0.
- [x] Install Composer dependencies (`nikic/php-parser`).
- [x] Implement CLI argument parser, `--help`, and `php86bc.php` entry point:
  - Accepts a single folder OR multiple files/folders at once.
  - Defaults to current working directory when no target is provided.
  - Supports `--ignore=<glob>` (repeatable / comma-separated) for ignoring folders/files via glob patterns.
  - Supports `--output=<path>` (defaults to `php86-report-YYYY-MM-DD.html` in CWD; ensures `YYYY-MM-DD` suffix).
- [x] Implement `FileCollector` and `GlobMatcher` (supports `*`, `**`, `?`, Windows/Unix path normalization).
- [x] Implement `RuleRegistry` and `Php86NodeVisitor` covering PHP 8.6-only deprecations, removals, and backward-incompatible changes with high-signal AST checks (zero junk / ignore valid code):
  - Core deprecations: `namespace` class constant, `return` in `finally`, `?array`/`array|null` on `__debugInfo()`, return value / generator in `__construct()` / `__destruct()`, `function readonly()`, `let`/`is` identifiers & aliases, `_` constant & use alias, 3rd arg to `define()`, `is_a()`/`is_subclass_of()` with string when `$allow_string` is false.
  - Deprecated functions & constants: all 16 `mbregex` (`mb_ereg*`, `mb_split`, `mb_regex_*`), `is_double()`, `is_long()`, `is_integer()`, `doubleval()`, `metaphone()`, `strcoll()`, `SORT_LOCALE_STRING`, `spl_classes()`, `spl_object_hash()`, `mysqli_get_charset()`, `mysqli_stmt_init()`, `new mysqli_stmt($conn)` without `$query`, `php://filter` chains with >16 filters.
  - Deprecated methods & interfaces: `SessionHandlerInterface` missing `create_sid()`/`validateId()`, `SessionHandler::validateId()` missing return type, `ArrayIterator` deprecated methods, `SplFileObject` CSV methods, object args to `array_walk`/`array_walk_recursive`/`http_build_query`/`mb_convert_variables`/`deflate_init`/`inflate_init`.
  - Backward-incompatible changes & conflicts: global `clamp()` and new PHP 8.6 global classes/functions conflicts, `unpack()` `<`/`>` endianness modifier conflict, `setlocale()` invalid array args, `linkinfo('')`, `stream_context_set_default()` with error options, invalid literal flags/ranges (`array_filter`, `array_change_key_case`, `scandir`, `pcntl_alarm`, `pcntl_exec`), `SoapClient`/`SoapServer` integer-keyed `classmap`, `serialize(ZipArchive)`, `ZipArchive::extractTo()` non-string, `deflate_init()`/`inflate_init()` non-int options, `Phar::addEmptyDir('/.phar')`, `session_encode() === false`, `DateTime*` tentative `static` return types, `DOM*` `private(set)` property writes, `clone variant`, `IntlBreakIterator::getPartsIterator()` string arg, NUL bytes in string literals for strict functions.
- [x] Implement `HtmlReportGenerator`:
  - Single self-contained HTML file with `YYYY-MM-DD` suffix.
  - Only shows files with issues (ignores clean files to avoid junk), plus summary statistics, filter by severity/category, code snippets with highlighted line, remediation guidance, and reference resource links.
- [x] Write `README.md` with usage instructions, options, and full list of reference resources.
- [x] Create test fixtures (`breaks_sample.php`, `clean_sample.php`, `ignored_dir/ignored_break.php`) and run automated test script to verify:
  - All PHP 8.6 breaks are detected accurately.
  - Clean PHP code produces 0 findings.
  - Ignore glob patterns exclude matching folders.
  - Single folder, multiple files, default CWD, and `--help` all work.
  - Generated HTML report has `YYYY-MM-DD` suffix and valid structure.
