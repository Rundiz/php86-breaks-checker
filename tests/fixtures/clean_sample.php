<?php

declare(strict_types=1);

namespace CleanApp\Example;

use ArrayIterator;
use DateTimeImmutable;
use mysqli;
use mysqli_stmt;
use SessionHandlerInterface;

/**
 * Valid modern PHP code that must produce ZERO findings (no junk).
 */
class CleanService
{
    public const APP_NAMESPACE = 'CleanApp';

    public function __construct()
    {
        $cb = static function (): int {
            return 42;
        };
        $gen = static function (): \Generator {
            yield 1;
        };
        if ($cb() === 0) {
            return;
        }
        unset($gen);
    }

    public function __debugInfo(): array
    {
        return ['status' => 'ok'];
    }

    public function safeFinally(): int
    {
        $result = 1;
        try {
            $result = 2;
        } finally {
            $cb = static function (): int {
                return 99;
            };
            unset($cb);
        }

        return $result;
    }

    public function safeStandardCalls(object $instance, mysqli $db): void
    {
        define('CLEAN_CONST', 1);
        is_a($instance, self::class);
        is_a('CleanApp\\Example\\CleanService', self::class, true);
        is_subclass_of('CleanApp\\Example\\CleanService', self::class);

        is_float(1.5);
        is_int(1);
        floatval('1.5');
        spl_object_id($instance);

        $stmt = new mysqli_stmt($db, 'SELECT 1');
        unset($stmt);

        $it = new ArrayIterator([1, 2, 3]);
        $it->count();

        $arr = ['a' => 1];
        array_walk($arr, static function ($v): void {
        });
        http_build_query($arr);
        http_build_query(['nested' => ['key' => 'value', 'count' => 2]]);

        $gmpVal = gmp_init('10');
        $gShift = $gmpVal << 2;
        $gWhole = $gmpVal ** 2.0;
        $gBin = gmp_import("\0\x01\x02");
        gmp_fact(5);
        gmp_pow($gmpVal, 3);
        session_set_save_handler(new CleanSessionHandler());
        session_set_save_handler(new \SessionHandler());

        pathinfo('/tmp/file.txt', PATHINFO_EXTENSION);
        pathinfo('/tmp/file.txt', 3);
        \Phar::mungServer(['REQUEST_URI', 'PHP_SELF', 'SCRIPT_NAME', 'SCRIPT_FILENAME']);
        $zip = new \ZipArchive();
        $zip->addGlob('*.txt', 0, ['remove_all_path' => true, 'comp_method' => '8']);
        socket_set_option($instance, SOL_SOCKET, SO_ATTACH_REUSEPORT_CBPF, 0);
        $bi = \IntlBreakIterator::createWordInstance('en_US');
        $bi->getLocale(\Locale::ACTUAL_LOCALE);
        $bi->getLocale(1);
        \UConverter::transcode('abc', 'UTF-8', 'ISO-8859-1', ['to_subst' => '?']);
        ini_set('session.cookie_path', '/app');
        ini_set('mysqli.default_port', '3306');
        sleep(1);
        usleep(1000);
        number_format(1.23, 2);
        shmop_open(12345, 'c', 0644, 100);
        pcntl_alarm(60);
        imagesetstyle($instance, [1, 2, 3]);
        imagecrop($instance, ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10]);
        imageaffinematrixget(IMG_AFFINE_TRANSLATE, ['x' => 1, 'y' => 2]);
        imageaffinematrixget(IMG_AFFINE_ROTATE, 45);
        curl_setopt($instance, CURLOPT_READFUNCTION, static function ($ch, $fp, $len) {
            if ($len === 0) {
                return CURL_READFUNC_ABORT;
            }
            return '';
        });
        $doc = new \DOMDocument();
        $doc->encoding = 'UTF-8';
        $doc->version = '1.0';
        unset($gShift, $gWhole, $gBin, $zip, $bi, $doc);

        deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        $fp = fopen('php://memory', 'rb+');
        stream_filter_append($fp, 'zlib.deflate', STREAM_FILTER_WRITE, ['level' => 6]);
        stream_filter_prepend($fp, 'bzip2.decompress', STREAM_FILTER_READ, ['small' => true]);
        stream_filter_append($fp, 'string.toupper', STREAM_FILTER_WRITE, $instance);
        fclose($fp);
        unpack('s1<value', "\x01\x00");
        setlocale(LC_ALL, ['en_US.UTF-8', 'en_US']);
        array_filter($arr, static fn ($v): bool => $v > 0, ARRAY_FILTER_USE_BOTH);

        $rp = new \ReflectionProperty(self::class, 'prop');
        $propName = $rp->name;
        $propClass = $rp->class;
        $hasOnig = defined('MB_ONIGURUMA_VERSION');
        $mbEnc = ini_get('mbstring.internal_encoding');
        ini_set('memory_limit', '256M');
        unset($propName, $propClass, $hasOnig, $mbEnc);
    }
}

class CleanSessionHandler implements SessionHandlerInterface
{
    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        return '';
    }

    public function write(string $id, string $data): bool
    {
        return true;
    }

    public function destroy(string $id): bool
    {
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return 0;
    }

    public function create_sid(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function validateId(string $id): bool
    {
        return $id !== '';
    }
}

class CleanDateTime extends DateTimeImmutable
{
    public function modify(string $modifier): static
    {
        return parent::modify($modifier);
    }
}

class CleanExtendingSessionHandler extends \SessionHandler
{
    public function open(string $path, string $name): bool
    {
        return parent::open($path, $name);
    }
}

function readCleanDtdMap(\Dom\DtdNamedNodeMap $map): void
{
    $node = $map[0];
    unset($node);
}

function clamp(int $v, int $min, int $max): int
{
    // Namespaced clamp() does NOT conflict with global clamp().
    return max($min, min($max, $v));
}

const ARRAY_FILTER_USE_VALUE = 0;

class Duration
{
}

function url_percent_encode(string $input): string
{
    return $input;
}

if (!defined('ARRAY_FILTER_USE_VALUE')) {
    define('ARRAY_FILTER_USE_VALUE', 0);
}
if (defined('MYSQLI_OPT_COMPRESS') === false) {
    define('MYSQLI_OPT_COMPRESS', 32);
}
defined('AF_UNSPEC') || define('AF_UNSPEC', 0);
if (defined('TCP_USER_TIMEOUT')) {
    $tcpTimeoutConfigured = true;
    unset($tcpTimeoutConfigured);
} else {
    define('TCP_USER_TIMEOUT', 18);
}
