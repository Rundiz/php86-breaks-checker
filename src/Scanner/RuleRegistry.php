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
                'description' => 'Deprecation of all mb_ereg*, mb_eregi*, mb_regex_*, and mb_split() functions, the MB_ONIGURUMA_VERSION constant, and the mbstring.regex_retry_limit / mbstring.regex_stack_limit INI directives.',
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
     * Returns deprecated mbregex INI directive names.
     *
     * @return array<int, string>
     */
    public static function getDeprecatedMbregexIniDirectives(): array
    {
        return [
            'mbstring.regex_retry_limit',
            'mbstring.regex_stack_limit',
        ];
    }

    /**
     * Returns stream filters whose object $params argument is deprecated in PHP 8.6.
     *
     * @return array<string, string> Map of filter name => category name.
     */
    public static function getDeprecatedObjectParamStreamFilters(): array
    {
        return [
            'bzip2.compress' => 'BZ2',
            'bzip2.decompress' => 'BZ2',
            'zlib.deflate' => 'Zlib',
            'zlib.inflate' => 'Zlib',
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
            'sodium_bin2ip',
            'sodium_crypto_ipcrypt_decrypt',
            'sodium_crypto_ipcrypt_encrypt',
            'sodium_crypto_ipcrypt_keygen',
            'sodium_crypto_ipcrypt_nd_decrypt',
            'sodium_crypto_ipcrypt_nd_encrypt',
            'sodium_crypto_ipcrypt_nd_keygen',
            'sodium_crypto_ipcrypt_ndx_decrypt',
            'sodium_crypto_ipcrypt_ndx_encrypt',
            'sodium_crypto_ipcrypt_ndx_keygen',
            'sodium_crypto_ipcrypt_pfx_decrypt',
            'sodium_crypto_ipcrypt_pfx_encrypt',
            'sodium_crypto_ipcrypt_pfx_keygen',
            'sodium_crypto_kem_dec',
            'sodium_crypto_kem_enc',
            'sodium_crypto_kem_keypair',
            'sodium_crypto_kem_mlkem768_dec',
            'sodium_crypto_kem_mlkem768_enc',
            'sodium_crypto_kem_mlkem768_keypair',
            'sodium_crypto_kem_mlkem768_publickey',
            'sodium_crypto_kem_mlkem768_secretkey',
            'sodium_crypto_kem_mlkem768_seed_keypair',
            'sodium_crypto_kem_publickey',
            'sodium_crypto_kem_secretkey',
            'sodium_crypto_kem_seed_keypair',
            'sodium_crypto_xof_shake128',
            'sodium_crypto_xof_shake128_init',
            'sodium_crypto_xof_shake128_squeeze',
            'sodium_crypto_xof_shake128_update',
            'sodium_crypto_xof_shake256',
            'sodium_crypto_xof_shake256_init',
            'sodium_crypto_xof_shake256_squeeze',
            'sodium_crypto_xof_shake256_update',
            'sodium_crypto_xof_turboshake128',
            'sodium_crypto_xof_turboshake128_init',
            'sodium_crypto_xof_turboshake128_squeeze',
            'sodium_crypto_xof_turboshake128_update',
            'sodium_crypto_xof_turboshake256',
            'sodium_crypto_xof_turboshake256_init',
            'sodium_crypto_xof_turboshake256_squeeze',
            'sodium_crypto_xof_turboshake256_update',
            'sodium_ip2bin',
            'stream_clear_errors',
            'stream_last_errors',
            'stream_socket_get_crypto_status',
        ];
    }

    /**
     * Returns newly introduced PHP 8.6 built-in namespaced function names (lowercase FQFN).
     *
     * @return array<int, string>
     */
    public static function getNewNamespacedFunctions(): array
    {
        return [
            'uri\\whatwg\\url_percent_encode',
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
     * Returns newly introduced PHP 8.6 built-in namespaced class/interface/enum names (lowercase FQCN).
     *
     * @return array<int, string>
     */
    public static function getNewNamespacedClasses(): array
    {
        return [
            'io\\ioexception',
            'io\\poll\\backend',
            'io\\poll\\backendunavailableexception',
            'io\\poll\\context',
            'io\\poll\\event',
            'io\\poll\\failedcontextinitializationexception',
            'io\\poll\\failedhandleaddexception',
            'io\\poll\\failedpolloperationexception',
            'io\\poll\\failedpollwaitexception',
            'io\\poll\\failedwatchermodificationexception',
            'io\\poll\\handle',
            'io\\poll\\handlealreadywatchedexception',
            'io\\poll\\inactivewatcherexception',
            'io\\poll\\invalidhandleexception',
            'io\\poll\\pollexception',
            'io\\poll\\watcher',
            'openssl\\opensslexception',
            'openssl\\psk',
            'openssl\\session',
            'snmp\\mib',
            'snmp\\oidoutput',
            'snmp\\output',
            'snmp\\stringoutput',
            'time\\duration',
            'time\\timeexception',
            'uri\\rfc3986\\uribuilder',
            'uri\\whatwg\\urlbuilder',
            'uri\\whatwg\\urlpercentencodingmode',
        ];
    }

    /**
     * Returns newly introduced PHP 8.6 global constant names (case-sensitive).
     *
     * @return array<int, string>
     */
    public static function getNewGlobalConstants(): array
    {
        return [
            'AF_UNSPEC',
            'ARRAY_FILTER_USE_VALUE',
            'CURLINFO_SIZE_DELIVERED',
            'CURLOPT_SEEKFUNCTION',
            'CURL_READFUNC_ABORT',
            'CURL_SEEKFUNC_CANTSEEK',
            'CURL_SEEKFUNC_FAIL',
            'CURL_SEEKFUNC_OK',
            'EAI_ADDRFAMILY',
            'EAI_AGAIN',
            'EAI_ALLDONE',
            'EAI_BADFLAGS',
            'EAI_CANCELED',
            'EAI_FAIL',
            'EAI_FAMILY',
            'EAI_IDN_ENCODE',
            'EAI_INPROGRESS',
            'EAI_INTR',
            'EAI_NODATA',
            'EAI_NONAME',
            'EAI_NOTCANCELED',
            'EAI_OVERFLOW',
            'EAI_SERVICE',
            'EAI_SOCKTYPE',
            'EAI_SYSTEM',
            'MYSQLI_OPT_COMPRESS',
            'OPENSSL_RSA_PSS_SALTLEN_AUTO',
            'OPENSSL_RSA_PSS_SALTLEN_DIGEST',
            'OPENSSL_RSA_PSS_SALTLEN_MAX',
            'SODIUM_CRYPTO_IPCRYPT_BYTES',
            'SODIUM_CRYPTO_IPCRYPT_KEYBYTES',
            'SODIUM_CRYPTO_IPCRYPT_NDX_INPUTBYTES',
            'SODIUM_CRYPTO_IPCRYPT_NDX_KEYBYTES',
            'SODIUM_CRYPTO_IPCRYPT_NDX_OUTPUTBYTES',
            'SODIUM_CRYPTO_IPCRYPT_NDX_TWEAKBYTES',
            'SODIUM_CRYPTO_IPCRYPT_ND_INPUTBYTES',
            'SODIUM_CRYPTO_IPCRYPT_ND_KEYBYTES',
            'SODIUM_CRYPTO_IPCRYPT_ND_OUTPUTBYTES',
            'SODIUM_CRYPTO_IPCRYPT_ND_TWEAKBYTES',
            'SODIUM_CRYPTO_IPCRYPT_PFX_BYTES',
            'SODIUM_CRYPTO_IPCRYPT_PFX_KEYBYTES',
            'SODIUM_CRYPTO_KEM_CIPHERTEXTBYTES',
            'SODIUM_CRYPTO_KEM_KEYPAIRBYTES',
            'SODIUM_CRYPTO_KEM_MLKEM768_CIPHERTEXTBYTES',
            'SODIUM_CRYPTO_KEM_MLKEM768_KEYPAIRBYTES',
            'SODIUM_CRYPTO_KEM_MLKEM768_PUBLICKEYBYTES',
            'SODIUM_CRYPTO_KEM_MLKEM768_SECRETKEYBYTES',
            'SODIUM_CRYPTO_KEM_MLKEM768_SEEDBYTES',
            'SODIUM_CRYPTO_KEM_MLKEM768_SHAREDSECRETBYTES',
            'SODIUM_CRYPTO_KEM_PUBLICKEYBYTES',
            'SODIUM_CRYPTO_KEM_SECRETKEYBYTES',
            'SODIUM_CRYPTO_KEM_SEEDBYTES',
            'SODIUM_CRYPTO_KEM_SHAREDSECRETBYTES',
            'SODIUM_CRYPTO_XOF_SHAKE128_BLOCKBYTES',
            'SODIUM_CRYPTO_XOF_SHAKE128_STATEBYTES',
            'SODIUM_CRYPTO_XOF_SHAKE256_BLOCKBYTES',
            'SODIUM_CRYPTO_XOF_SHAKE256_STATEBYTES',
            'SODIUM_CRYPTO_XOF_TURBOSHAKE128_BLOCKBYTES',
            'SODIUM_CRYPTO_XOF_TURBOSHAKE128_STATEBYTES',
            'SODIUM_CRYPTO_XOF_TURBOSHAKE256_BLOCKBYTES',
            'SODIUM_CRYPTO_XOF_TURBOSHAKE256_STATEBYTES',
            'SO_DETACH_REUSEPORT_BPF',
            'STREAM_CRYPTO_STATUS_NONE',
            'STREAM_CRYPTO_STATUS_WANT_READ',
            'STREAM_CRYPTO_STATUS_WANT_WRITE',
            'TCP_USER_TIMEOUT',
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
            'is_writeable' => 0,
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

    /**
     * Returns Reflection* classes and their public properties that became readonly in PHP 8.6.
     *
     * @return array<string, array{class: string, properties: array<int, string>}> Map of lowercase class name => display name and readonly property names.
     */
    public static function getReadonlyReflectionProperties(): array
    {
        return [
            'reflectionattribute' => [
                'class' => 'ReflectionAttribute',
                'properties' => ['name'],
            ],
            'reflectionclass' => [
                'class' => 'ReflectionClass',
                'properties' => ['name'],
            ],
            'reflectionclassconstant' => [
                'class' => 'ReflectionClassConstant',
                'properties' => ['name', 'class'],
            ],
            'reflectionconstant' => [
                'class' => 'ReflectionConstant',
                'properties' => ['name'],
            ],
            'reflectionenum' => [
                'class' => 'ReflectionEnum',
                'properties' => ['name'],
            ],
            'reflectionenumbackedcase' => [
                'class' => 'ReflectionEnumBackedCase',
                'properties' => ['name', 'class'],
            ],
            'reflectionenumunitcase' => [
                'class' => 'ReflectionEnumUnitCase',
                'properties' => ['name', 'class'],
            ],
            'reflectionextension' => [
                'class' => 'ReflectionExtension',
                'properties' => ['name'],
            ],
            'reflectionfunction' => [
                'class' => 'ReflectionFunction',
                'properties' => ['name'],
            ],
            'reflectionfunctionabstract' => [
                'class' => 'ReflectionFunctionAbstract',
                'properties' => ['name'],
            ],
            'reflectionmethod' => [
                'class' => 'ReflectionMethod',
                'properties' => ['name', 'class'],
            ],
            'reflectionobject' => [
                'class' => 'ReflectionObject',
                'properties' => ['name'],
            ],
            'reflectionparameter' => [
                'class' => 'ReflectionParameter',
                'properties' => ['name'],
            ],
            'reflectionproperty' => [
                'class' => 'ReflectionProperty',
                'properties' => ['name', 'class'],
            ],
            'reflectionzendextension' => [
                'class' => 'ReflectionZendExtension',
                'properties' => ['name'],
            ],
        ];
    }

    /**
     * Returns GMP functions whose string integer arguments reject NUL bytes in PHP 8.6 (excluding binary gmp_import()).
     *
     * @return array<string, array<int, int>> Map of lowercase function name => list of 0-based arg indices.
     */
    public static function getGmpNulByteStrictFunctions(): array
    {
        return [
            'gmp_abs' => [0],
            'gmp_add' => [0, 1],
            'gmp_and' => [0, 1],
            'gmp_binomial' => [0],
            'gmp_cmp' => [0, 1],
            'gmp_com' => [0],
            'gmp_div' => [0, 1],
            'gmp_div_q' => [0, 1],
            'gmp_div_qr' => [0, 1],
            'gmp_div_r' => [0, 1],
            'gmp_divexact' => [0, 1],
            'gmp_fact' => [0],
            'gmp_gcd' => [0, 1],
            'gmp_gcdext' => [0, 1],
            'gmp_hamdist' => [0, 1],
            'gmp_init' => [0],
            'gmp_intval' => [0],
            'gmp_invert' => [0, 1],
            'gmp_jacobi' => [0, 1],
            'gmp_kronecker' => [0, 1],
            'gmp_lcm' => [0, 1],
            'gmp_legendre' => [0, 1],
            'gmp_mod' => [0, 1],
            'gmp_mul' => [0, 1],
            'gmp_neg' => [0],
            'gmp_nextprime' => [0],
            'gmp_or' => [0, 1],
            'gmp_perfect_power' => [0],
            'gmp_perfect_square' => [0],
            'gmp_popcount' => [0],
            'gmp_pow' => [0],
            'gmp_powm' => [0, 1, 2],
            'gmp_powm_sec' => [0, 1, 2],
            'gmp_prevprime' => [0],
            'gmp_prob_prime' => [0],
            'gmp_random_range' => [0, 1],
            'gmp_root' => [0],
            'gmp_rootrem' => [0],
            'gmp_scan0' => [0],
            'gmp_scan1' => [0],
            'gmp_sign' => [0],
            'gmp_sqrt' => [0],
            'gmp_sqrtrem' => [0],
            'gmp_strval' => [0],
            'gmp_sub' => [0, 1],
            'gmp_testbit' => [0],
            'gmp_xor' => [0, 1],
        ];
    }

    /**
     * Returns legacy DOM classes and their @readonly properties that became public private(set) in PHP 8.6.
     *
     * @return array<string, array{class: string, properties: array<int, string>}> Map of lowercase class name => display name and private(set) property names.
     */
    public static function getDomPrivateSetProperties(): array
    {
        $domNodeProps = [
            'nodeName',
            'nodeType',
            'parentNode',
            'parentElement',
            'childNodes',
            'firstChild',
            'lastChild',
            'previousSibling',
            'nextSibling',
            'attributes',
            'isConnected',
            'ownerDocument',
            'namespaceURI',
            'localName',
            'baseURI',
        ];
        $domCharacterDataProps = array_merge($domNodeProps, [
            'length',
            'previousElementSibling',
            'nextElementSibling',
        ]);
        $domTextProps = array_merge($domCharacterDataProps, [
            'wholeText',
        ]);

        return [
            'domnode' => [
                'class' => 'DOMNode',
                'properties' => $domNodeProps,
            ],
            'domdocument' => [
                'class' => 'DOMDocument',
                'properties' => array_merge($domNodeProps, [
                    'doctype',
                    'implementation',
                    'documentElement',
                    'actualEncoding',
                    'xmlEncoding',
                    'config',
                    'childElementCount',
                    'firstElementChild',
                    'lastElementChild',
                ]),
            ],
            'domelement' => [
                'class' => 'DOMElement',
                'properties' => array_merge($domNodeProps, [
                    'tagName',
                    'schemaTypeInfo',
                    'childElementCount',
                    'firstElementChild',
                    'lastElementChild',
                    'previousElementSibling',
                    'nextElementSibling',
                ]),
            ],
            'domattr' => [
                'class' => 'DOMAttr',
                'properties' => array_merge($domNodeProps, [
                    'name',
                    'specified',
                    'ownerElement',
                    'schemaTypeInfo',
                ]),
            ],
            'domcharacterdata' => [
                'class' => 'DOMCharacterData',
                'properties' => $domCharacterDataProps,
            ],
            'domtext' => [
                'class' => 'DOMText',
                'properties' => $domTextProps,
            ],
            'domcdatasection' => [
                'class' => 'DOMCdataSection',
                'properties' => $domTextProps,
            ],
            'domcomment' => [
                'class' => 'DOMComment',
                'properties' => $domCharacterDataProps,
            ],
            'domdocumenttype' => [
                'class' => 'DOMDocumentType',
                'properties' => array_merge($domNodeProps, [
                    'name',
                    'entities',
                    'notations',
                    'publicId',
                    'systemId',
                    'internalSubset',
                ]),
            ],
            'domentity' => [
                'class' => 'DOMEntity',
                'properties' => array_merge($domNodeProps, [
                    'publicId',
                    'systemId',
                    'notationName',
                    'actualEncoding',
                    'encoding',
                    'version',
                ]),
            ],
            'domentityreference' => [
                'class' => 'DOMEntityReference',
                'properties' => $domNodeProps,
            ],
            'domnotation' => [
                'class' => 'DOMNotation',
                'properties' => array_merge($domNodeProps, [
                    'publicId',
                    'systemId',
                ]),
            ],
            'domprocessinginstruction' => [
                'class' => 'DOMProcessingInstruction',
                'properties' => array_merge($domNodeProps, [
                    'target',
                ]),
            ],
            'domdocumentfragment' => [
                'class' => 'DOMDocumentFragment',
                'properties' => array_merge($domNodeProps, [
                    'childElementCount',
                    'firstElementChild',
                    'lastElementChild',
                ]),
            ],
            'domnodelist' => [
                'class' => 'DOMNodeList',
                'properties' => ['length'],
            ],
            'domnamednodemap' => [
                'class' => 'DOMNamedNodeMap',
                'properties' => ['length'],
            ],
            'domxpath' => [
                'class' => 'DOMXPath',
                'properties' => ['document'],
            ],
        ];
    }
}
