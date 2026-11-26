<?php

declare(strict_types=1);

namespace Php86BreaksCheck\Scanner;

/**
 * Central registry of PHP 8.6 compatibility rules and official reference links.
 */
class RuleRegistry
{
    public const URL_UPGRADING = 'https://github.com/php/php-src/blob/PHP-8.6/UPGRADING';
    public const URL_MIGRATION = 'https://www.php.net/manual/en/migration86.php';
    public const URL_DEPRECATED = 'https://www.php.net/manual/en/migration86.deprecated.php';
    public const URL_INCOMPATIBLE = 'https://www.php.net/manual/en/migration86.incompatible.php';
    public const URL_RFC_DEPRECATIONS = 'https://wiki.php.net/rfc/deprecations_php_8_6';
    public const URL_RFC_ONIGURUMA = 'https://wiki.php.net/rfc/eol-oniguruma';
    public const URL_RFC_CONSTRUCT_RETURN = 'https://wiki.php.net/rfc/deprecate-return-value-from-construct';
    public const URL_RFC_FILTER_LIMIT = 'https://wiki.php.net/rfc/limit-maximum-number-of-filter-chains';
    public const URL_RFC_SESSION_DEFAULTS = 'https://wiki.php.net/rfc/session_security_defaults';
    public const URL_RFC_UNPACK_ENDIAN = 'https://wiki.php.net/rfc/pack-unpack-endianness-signed-integers-support';
    public const URL_RFC_CLAMP = 'https://wiki.php.net/rfc/clamp_v2';
    public const URL_RFC_STREAM_ERRORS = 'https://wiki.php.net/rfc/stream_errors';
    public const URL_RFC_TRIM_FORM_FEED = 'https://wiki.php.net/rfc/trim_form_feed';

    /**
     * Returns the list of official PHP 8.6 resources used to build the checks.
     *
     * @return array<int, array{title: string, url: string, description: string}>
     */
    public static function getReferenceResources(): array
    {
        return [
            [
                'title' => 'PHP 8.6 Official UPGRADING Guide (php-src)',
                'url' => self::URL_UPGRADING,
                'description' => 'Authoritative list of PHP 8.6 backward incompatible changes, deprecations, changed functions, and new symbols.',
            ],
            [
                'title' => 'PHP Manual: Migrating from PHP 8.5.x to PHP 8.6.x',
                'url' => self::URL_MIGRATION,
                'description' => 'Official PHP 8.6 migration overview.',
            ],
            [
                'title' => 'PHP Manual: Deprecated Features in PHP 8.6',
                'url' => self::URL_DEPRECATED,
                'description' => 'Official documentation of features deprecated in PHP 8.6.',
            ],
            [
                'title' => 'PHP Manual: Backward Incompatible Changes in PHP 8.6',
                'url' => self::URL_INCOMPATIBLE,
                'description' => 'Official documentation of backward incompatible changes in PHP 8.6.',
            ],
            [
                'title' => 'RFC: Deprecations for PHP 8.6',
                'url' => self::URL_RFC_DEPRECATIONS,
                'description' => 'Consolidated RFC for PHP 8.6 language, SPL, MySQLi, Reflection, Session, Standard, BZ2, and Zlib deprecations.',
            ],
            [
                'title' => 'RFC: Deprecate mbregex (EOL Oniguruma)',
                'url' => self::URL_RFC_ONIGURUMA,
                'description' => 'Deprecation of all mb_ereg*, mb_eregi*, mb_regex_*, and mb_split() functions.',
            ],
            [
                'title' => 'RFC: Deprecate returning values / generators in __construct() and __destruct()',
                'url' => self::URL_RFC_CONSTRUCT_RETURN,
                'description' => 'Compile-time deprecation for returning values or yielding in constructors and destructors.',
            ],
            [
                'title' => 'RFC: Limit maximum number of php://filter chains',
                'url' => self::URL_RFC_FILTER_LIMIT,
                'description' => 'Deprecation of more than 16 filters in php://filter URLs without filter.max_filter_count.',
            ],
            [
                'title' => 'RFC: Secure Session Defaults',
                'url' => self::URL_RFC_SESSION_DEFAULTS,
                'description' => 'New defaults for session.use_strict_mode, session.cookie_httponly, and session.cookie_samesite.',
            ],
            [
                'title' => 'RFC: pack() / unpack() endianness modifiers',
                'url' => self::URL_RFC_UNPACK_ENDIAN,
                'description' => 'Breaking change in unpack() format strings with < or > immediately following a format code.',
            ],
            [
                'title' => 'RFC: Stream Errors API',
                'url' => self::URL_RFC_STREAM_ERRORS,
                'description' => 'New StreamError* classes/enums and stream_context_set_default() ValueError restrictions.',
            ],
            [
                'title' => 'RFC: Add clamp() function',
                'url' => self::URL_RFC_CLAMP,
                'description' => 'New global clamp() function that conflicts with userland global clamp() declarations.',
            ],
        ];
    }

    /**
     * Returns all deprecated mbregex function names (lowercase).
     *
     * @return array<int, string>
     */
    public static function getMbregexFunctions(): array
    {
        return [
            'mb_ereg',
            'mb_ereg_match',
            'mb_ereg_replace',
            'mb_ereg_replace_callback',
            'mb_ereg_search',
            'mb_ereg_search_getpos',
            'mb_ereg_search_getregs',
            'mb_ereg_search_init',
            'mb_ereg_search_pos',
            'mb_ereg_search_regs',
            'mb_ereg_search_setpos',
            'mb_eregi',
            'mb_eregi_replace',
            'mb_regex_encoding',
            'mb_regex_set_options',
            'mb_split',
        ];
    }

    /**
     * Returns newly introduced PHP 8.6 global function names (lowercase) that can conflict with userland declarations.
     *
     * @return array<int, string>
     */
    public static function getNewGlobalFunctions(): array
    {
        return [
            'clamp',
            'gmp_powm_sec',
            'gmp_prevprime',
            'grapheme_strrev',
            'locale_get_display_keyword',
            'locale_get_display_keyword_value',
            'mysqli_quote_string',
            'snmp_init_mib',
            'snmp_set_mib_option',
            'snmp_set_output_option',
            'snmp_set_string_output_format',
            'stream_clear_errors',
            'stream_last_errors',
            'stream_socket_get_crypto_status',
        ];
    }

    /**
     * Returns newly introduced PHP 8.6 global class/interface/enum names (lowercase) that can conflict with userland declarations.
     *
     * @return array<int, string>
     */
    public static function getNewGlobalClasses(): array
    {
        return [
            'intlnumberrangeformatter',
            'sodiumcryptoxofshake128state',
            'sodiumcryptoxofshake256state',
            'sodiumcryptoxofturboshake128state',
            'sodiumcryptoxofturboshake256state',
            'sortdirection',
            'streamerror',
            'streamerrorcode',
            'streamerrormode',
            'streamerrorstore',
            'streamexception',
            'streampollhandle',
        ];
    }

    /**
     * Returns deprecated ArrayIterator method names (lowercase).
     *
     * @return array<int, string>
     */
    public static function getDeprecatedArrayIteratorMethods(): array
    {
        return [
            'asort',
            'getflags',
            'ksort',
            'natcasesort',
            'natsort',
            'serialize',
            'setflags',
            'uasort',
            'uksort',
            'unserialize',
        ];
    }

    /**
     * Returns deprecated SplFileObject CSV method names (lowercase).
     *
     * @return array<int, string>
     */
    public static function getDeprecatedSplFileObjectMethods(): array
    {
        return [
            'fgetcsv',
            'fputcsv',
            'getcsvcontrol',
            'setcsvcontrol',
        ];
    }

    /**
     * Returns functions that now throw ValueError when their first argument (or specified arg index) contains NUL bytes.
     *
     * @return array<string, int> Map of lowercase function name => 0-based argument index.
     */
    public static function getNulByteStrictFunctions(): array
    {
        return [
            'dl' => 0,
            'file_exists' => 0,
            'fileatime' => 0,
            'filectime' => 0,
            'filegroup' => 0,
            'fileinode' => 0,
            'filemtime' => 0,
            'fileowner' => 0,
            'fileperms' => 0,
            'filesize' => 0,
            'filetype' => 0,
            'getenv' => 0,
            'is_dir' => 0,
            'is_executable' => 0,
            'is_file' => 0,
            'is_link' => 0,
            'is_readable' => 0,
            'is_writable' => 0,
            'lstat' => 0,
            'openlog' => 0,
            'parse_str' => 0,
            'proc_open' => 2,
            'putenv' => 0,
            'session_module_name' => 0,
            'setlocale' => 1,
            'stat' => 0,
        ];
    }

    /**
     * Returns Date* classes and their methods that received tentative static return types in PHP 8.6.
     *
     * @return array<string, array<int, string>> Map of lowercase parent class => lowercase method names.
     */
    public static function getDateTentativeStaticMethods(): array
    {
        return [
            'datetime' => [
                'createfrominterface',
            ],
            'datetimeimmutable' => [
                '__set_state',
                'add',
                'createfrominterface',
                'modify',
                'setdate',
                'setisodate',
                'settime',
                'settimestamp',
                'settimezone',
                'sub',
            ],
            'datetimezone' => [
                '__set_state',
            ],
            'dateinterval' => [
                '__set_state',
            ],
            'dateperiod' => [
                '__set_state',
            ],
        ];
    }
}
