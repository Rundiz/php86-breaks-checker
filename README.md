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
- The `MB_ONIGURUMA_VERSION` constant (direct access and `constant()`), plus the `mbstring.regex_retry_limit` and `mbstring.regex_stack_limit` INI directives when passed to `ini_set()`, `ini_alter()`, `ini_get()`, `ini_restore()`, or `get_cfg_var()`.
- Type-check/cast aliases: `is_double()`, `is_long()`, `is_integer()`, `doubleval()`.
- `metaphone()`, `strcoll()`, `SORT_LOCALE_STRING`.
- `spl_classes()`, `spl_object_hash()`.
- `mysqli_get_charset()`, `mysqli::get_charset()`, `mysqli_stmt_init()`, `mysqli::stmt_init()`, and `new mysqli_stmt($conn)` without `$query`.
- `php://filter/` URLs with more than 16 chained filters.
- `SessionHandlerInterface` implementations missing `create_sid()` or `validateId()`, passing same-file or inline anonymous handler objects missing `create_sid()` or `validateId()` to `session_set_save_handler()`, and `SessionHandler::validateId()` overrides missing a return type.
- Deprecated `ArrayIterator` methods (`getFlags`, `setFlags`, `asort`, `ksort`, `uasort`, `uksort`, `natsort`, `natcasesort`, `serialize`, `unserialize`).
- Deprecated `SplFileObject` CSV methods (`fgetcsv`, `fputcsv`, `setCsvControl`, `getCsvControl`).
- Passing objects to `array_walk()`, `array_walk_recursive()`, `http_build_query()` (including nested objects inside array literals), `mb_convert_variables()`, `deflate_init()`, `inflate_init()`, or as `$params` in `stream_filter_append()` / `stream_filter_prepend()` for the `bzip2.compress`, `bzip2.decompress`, `zlib.deflate`, and `zlib.inflate` stream filters.
- Using lossy float right operands with GMP shift (`<<`, `>>`, `<<=`, `>>=`) and exponentiation (`**`, `**=`) operators.
- Subclasses of `DateTime`, `DateTimeImmutable`, `DateTimeZone`, `DateInterval`, and `DatePeriod` overriding methods that gained tentative `static` return types.

### Backward Incompatible Changes & Global Conflicts
- Global (non-namespaced) function declarations conflicting with newly added PHP 8.6 functions (including `clamp()`, `grapheme_strrev()`, `mysqli_quote_string()`, `stream_last_errors()`, `stream_clear_errors()`, the 42 new `sodium_*` functions, etc.), plus built-in namespaced function conflicts (`Uri\WhatWg\url_percent_encode()`).
- Global and built-in namespaced class/interface/enum declarations conflicting with newly added PHP 8.6 symbols (`SortDirection`, `StreamError`, `StreamException`, `StreamErrorStore`, `StreamErrorMode`, `StreamErrorCode`, `StreamPollHandle`, `IntlNumberRangeFormatter`, `Time\*`, `Openssl\*`, `Snmp\*`, `Io\Poll\*`, `Uri\Rfc3986\UriBuilder`, `Uri\WhatWg\UrlBuilder`, `Uri\WhatWg\UrlPercentEncodingMode`, etc.).
- Unguarded global constant declarations (`const` or `define()` without an enclosing `defined()` guard) conflicting with newly added PHP 8.6 global constants (`ARRAY_FILTER_USE_VALUE`, `AF_UNSPEC`, `EAI_*`, `MYSQLI_OPT_COMPRESS`, `CURLINFO_SIZE_DELIVERED`, `CURLOPT_SEEKFUNCTION`, `CURL_SEEKFUNC_*`, `CURL_READFUNC_ABORT`, `OPENSSL_RSA_PSS_SALTLEN_*`, `STREAM_CRYPTO_STATUS_*`, `TCP_USER_TIMEOUT`, `SO_DETACH_REUSEPORT_BPF`, `SODIUM_CRYPTO_*`).
- `unpack()` format strings with `<` or `>` immediately after a format code.
- `setlocale()` invalid array argument combinations.
- `linkinfo('')` with an empty string.
- `stream_context_set_default()` with `error_mode`, `error_store`, or `error_handler`.
- Invalid literal flags/ranges for `array_filter()`, `array_change_key_case()`, `pathinfo()`, `scandir()`, `sleep()`, `usleep()`, `number_format()`, `shmop_open()`, `shm_attach()`, `pcntl_alarm()` (negative or `> UINT_MAX`), `pcntl_exec()`, and `IntlBreakIterator::getLocale()`.
- `SoapClient` / `SoapServer` `"classmap"` option containing integer keys or non-array values.
- `serialize()` on `ZipArchive`, `ZipArchive::extractTo()` with non-string entries in `$files`, and `ZipArchive::addGlob()` / `ZipArchive::addPattern()` invalid `$options` types (`remove_all_path`, `comp_method`, `comp_flags`, `enc_method`).
- `deflate_init()` / `inflate_init()` non-int literal values for `level`, `memory`, `window`, or `strategy`.
- `Phar::addEmptyDir('/.phar')` and `Phar::mungServer()` with invalid server variable names.
- `session_encode() === false` / `!== false` comparisons (now returns `""` for empty sessions), NUL bytes in `ini_set()`/`ini_alter()` for `session.cookie_path`/`session.cookie_domain`/`session.cache_limiter`, and `SessionHandler` subclasses overriding `open()` without calling `parent::open()`.
- `ini_set()` / `ini_alter()` setting `mysqli.default_port` outside `0..65535`.
- External writes to legacy `DOM*` `public private(set)` properties (`DOMNode`, `DOMDocument`, `DOMElement`, `DOMAttr`, `DOMCharacterData`, `DOMText`, `DOMCdataSection`, `DOMComment`, `DOMDocumentType`, `DOMEntity`, `DOMEntityReference`, `DOMNotation`, `DOMProcessingInstruction`, `DOMDocumentFragment`, `DOMNodeList`, `DOMNamedNodeMap`, `DOMXPath`) and negative / `> INT_MAX` integer literal indexes on `Dom\DtdNamedNodeMap`.
- Writing to or unsetting `readonly` `$name` / `$class` properties on `ReflectionProperty` and other built-in `Reflection*` classes (`ReflectionClass`, `ReflectionClassConstant`, `ReflectionMethod`, `ReflectionFunctionAbstract`, `ReflectionParameter`, `ReflectionExtension`, `ReflectionZendExtension`, `ReflectionAttribute`, `ReflectionConstant`, and their subclasses).
- `clone` on COM `variant` objects.
- `IntlBreakIterator::getPartsIterator()` passed a string literal argument, and `UConverter::transcode()` with `from_subst` / `to_subst` option strings longer than 127 bytes.
- `socket_set_option()` / `socket_setopt()` with `SO_ATTACH_REUSEPORT_CBPF` using a non-`SOL_SOCKET` level or non-int `$value`.
- GD argument literal type validation for `imagesetstyle()`, `imagefilter()` (`IMG_FILTER_CONVOLUTION`), `imagecrop()`, and `imageaffinematrixget()`.
- `curl_setopt()` / `curl_setopt_array()` with inline `CURLOPT_READFUNCTION` closures returning invalid integer literals (anything other than `0`, `CURL_READFUNC_ABORT`, or `CURL_READFUNC_PAUSE`).
- Negative integer literals for GMP unsigned long arguments (`gmp_fact()`, `gmp_pow()`, `gmp_binomial()`, `gmp_root()`, `gmp_rootrem()`, and GMP `<<`, `>>`, `**` operators), plus NUL bytes in string literals passed to `new GMP()` and GMP integer-parsing functions (excluding binary `gmp_import()`).
- NUL bytes in string literals passed to functions that now throw `ValueError` (`getenv`, `putenv`, `dl`, `openlog`, `parse_str`, `setlocale` including array/variadic arguments, `proc_open`, `session_module_name`, `SimpleXMLElement`, `file_exists`, `is_writable`/`is_writeable`, `stat`, `lstat`, etc.).

## What Is Not Checked

To keep reports concise and free of false-positive noise, PHP 8.6 changes that depend on runtime values, INI configuration, external data, or cross-file type/inheritance graphs are intentionally not flagged:

- **`trim()`, `ltrim()`, and `rtrim()` form-feed (`\f`) trimming:** PHP 8.6 strips `\f` by default when no custom `$characters` list is provided. Flagging every `trim()` call on dynamic strings would flood reports with noise.
- **`ReflectionProperty::setValue()` and `ReflectionProperty::setRawValue()` with unrelated objects:** Verifying whether the passed object is an instance or subclass of the property's declaring class requires runtime types or a full cross-file inheritance resolver.
- **`ReflectionMethod::invoke()` and `ReflectionMethod::invokeArgs()` passing an object for static methods:** Determining whether a reflected method is static and whether the object argument is non-null generally requires runtime state or cross-file class analysis.
- **Session INI defaults & runtime behavior:** `session.use_strict_mode`, `session.cookie_httponly`, and `session.cookie_samesite` default value changes are runtime/`php.ini` configuration changes, and `session.lazy_write` calling `updateTimestamp()` instead of `write()` for empty sessions depends on runtime session state.
- **Core, Standard & PCRE runtime behavioral changes:** `foreach` by-reference compaction order, `??`/`empty()` on magic properties materialized by `__isset()`, `array_intersect()` string conversion order/timing and stateful `__toString()` side effects, `base_convert()`/`bindec()`/`hexdec()`/`octdec()` imprecise-conversion notices, `preg_grep()` returning `false` on PCRE errors, `fclose()`/`file_put_contents()`/`copy()` flush/close `false` returns, `ReflectionClassConstant::__toString()`/`ReflectionConstant::__toString()` boolean formatting (`true`/`false`), narrowed built-in return types (`filter_var_array`, `ldap_free_result`, `readline_completion_function`, `socket_cmsg_space`, `header_register_callback`, `register_tick_function`, `zip_entry_close`), and hard OOM `abort()` (exit code `134`).
- **Extension runtime behavior & exception changes:**
  - **SPL:** `SplFileObject` line-caching and EOF changes (`next()`, `fgets()`, `current()`, `seek()`, `key()`), `SplObjectStorage::getHash()` mutation errors, and `DirectoryIterator::key()`/`current()` return type updates.
  - **Intl:** Non-stringable timezone `TypeError` (vs `Error`), `IntlIterator::current()` returning `null`, `MessageFormatter::parse()`/`parseMessage()` returning `PHP_INT_MIN` as `int`, `IntlDateFormatter::parse()`/`localtime()` by-reference `$offset` `TypeError`, and `Collator::sort()`/`asort()` UTF-8/UTF-16 conversion error reporting.
  - **Other extensions:** `ftp_nb_*()` throwing `Error` when already transferring; `sodium_crypto_pwhash*()` throwing `ValueError` instead of `SodiumException` on out-of-range arguments; `PDO_PGSQL` persistent connection session-state reset and `pg_fetch_object()` error ordering; `Uri\WhatWg\Url` error ordering and `$softErrors` reset; Phar auto-interpretation requiring `.phar` in the filename extension; `SO_ATTACH_REUSEPORT_CBPF` detach behavior when `$value` is `0`; and error message text changes (`ResourceBundle::get()`, `gmp_powm()`, SOAP encoding errors).
- **External data, INI & platform-specific changes:** Fileinfo detecting TrueType fonts as `font/ttf` instead of `font/sfnt` and `file 5.48` magic database rebuilds; external WSDL/XML Schema integer/occurrence validation in SOAP; Mbstring Unicode 18.0 tables and `mbstring.detect_order` runtime `ini_set()` behavior; Windows `DOMDocument::$documentURI` native path format (libxml2 2.15.3); and `PHP_OS_FAMILY` adding `'AIX'`.
- **Dynamic / cross-file arguments to static checks:** Runtime NUL bytes, dynamically built `php://filter/` URLs or `unpack()` format strings, dynamic flags/ranges, untyped or cross-file variables passed to object-parameter checks (`array_walk*()`, `http_build_query()`, `mb_convert_variables()`, `deflate_init()`, `inflate_init()`, `stream_filter_*()`, `session_set_save_handler()`), and non-inline callbacks passed to `CURLOPT_READFUNCTION`.
- **Pre-PHP 8.6 deprecations and removals:** Features deprecated in PHP 8.5 or earlier (such as `ReflectionProperty::setAccessible()`, deprecated in PHP 8.5) are intentionally out of scope.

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
