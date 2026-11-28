<?php

// Deliberate PHP 8.6 deprecations and backward-incompatible changes for testing.

use Some\Lib\Helper as let;
use Some\Lib\Other as _;

const _ = 'underscore';

function readonly(): void
{
}

function clamp(int $v, int $min, int $max): int
{
    return max($min, min($max, $v));
}

class SortDirection
{
}

class SampleBreaks
{
    public const NAMESPACE = 'bad';

    public function __construct()
    {
        return 123;
    }

    public function __destruct()
    {
        yield 1;
    }

    public function __debugInfo(): ?array
    {
        return [];
    }

    public function tryFinallyReturn(): int
    {
        try {
            return 1;
        } finally {
            return 2;
        }
    }
}

class CustomSessionHandler implements SessionHandlerInterface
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
}

define('MY_CONST', 1, true);
$ok1 = is_a('MyClass', 'BaseClass');
$ok2 = is_subclass_of('MyClass', 'BaseClass', false);

$m1 = mb_ereg('foo', 'foobar');
$m2 = mb_split(',', 'a,b,c');
$m3 = MB_ONIGURUMA_VERSION;
$m4 = constant('MB_ONIGURUMA_VERSION');
ini_set('mbstring.regex_retry_limit', '1000000');
$m5 = ini_get('mbstring.regex_stack_limit');
$t1 = is_double(1.5);
$t2 = is_long(1);
$t3 = is_integer(1);
$t4 = doubleval('1.5');
$p1 = metaphone('test');
$s1 = strcoll('a', 'b');
$arr = ['b', 'a'];
sort($arr, SORT_LOCALE_STRING);

$sc = spl_classes();
$sh = spl_object_hash(new stdClass());

$db = new mysqli('localhost', 'user', 'pass', 'db');
$cs = mysqli_get_charset($db);
$cs2 = $db->get_charset();
$st1 = mysqli_stmt_init($db);
$st2 = $db->stmt_init();
$st3 = new mysqli_stmt($db);

$it = new ArrayIterator([1, 2, 3]);
$it->asort();

$sf = new SplFileObject('php://memory');
$sf->fgetcsv();

$obj = new stdClass();
array_walk($obj, static function ($v): void {
});
http_build_query($obj);
deflate_init(ZLIB_ENCODING_GZIP, ['level' => 'high']);
$fp = fopen('php://memory', 'rb+');
stream_filter_append($fp, 'zlib.deflate', STREAM_FILTER_WRITE, $obj);
stream_filter_prepend($fp, 'bzip2.compress', STREAM_FILTER_WRITE, new stdClass());

$filterUrl = 'php://filter/read=a|b|c|d|e|f|g|h|i|j|k|l|m|n|o|p|q/resource=test.txt';
$u1 = unpack('C>name', "\x01");
setlocale(LC_ALL, ['en_US'], 'C');
linkinfo('');
stream_context_set_default(['error_mode' => 1]);
array_filter([1, 2], null, 99);
$soap = new SoapClient(null, ['classmap' => [0 => 'Foo']]);
$zip = new ZipArchive();
$ser = serialize($zip);
$zip->extractTo('/tmp', [123]);
if (session_encode() === false) {
    echo 'empty';
}

$rp = new ReflectionProperty(SampleBreaks::class, 'x');
$rp->name = 'renamed';
$rp->class = 'OtherClass';
unset($rp->name);
$rc = new ReflectionClass(SampleBreaks::class);
$rc->getProperty('x')->name = 'mutated';

$gmpVal = gmp_init('10');
$g1 = $gmpVal << 1.5;
$g2 = $gmpVal ** 2.5;
$gmpVal >>= 0.5;

http_build_query(['nested' => ['item' => $obj]]);

class PlainSessionHandler
{
    public function open(string $path, string $name): bool
    {
        return true;
    }
}
session_set_save_handler(new PlainSessionHandler());
session_set_save_handler(new class {
    public function open(string $path, string $name): bool
    {
        return true;
    }
});

// Backward incompatible changes (flags, ranges, NUL bytes, GD, Curl, DOM, Session, INI).
pathinfo('/tmp/file.txt', 99);
Phar::mungServer(['REQUEST_URI', 'INVALID_KEY']);
$zip->addGlob('*.txt', 0, ['remove_all_path' => 'yes', 'comp_method' => 'deflate']);
socket_set_option($sock, IPPROTO_TCP, SO_ATTACH_REUSEPORT_CBPF, 'bad');
$bi = IntlBreakIterator::createWordInstance('en_US');
$bi->getLocale(99);
UConverter::transcode('abc', 'UTF-8', 'ISO-8859-1', ['to_subst' => 'xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx']);
gmp_fact(-1);
gmp_pow($gmpVal, -2);
$gNeg = $gmpVal << -1;
gmp_init("123\0456");
new GMP("99\0");
ini_set('session.cookie_path', "/app\0bad");
setlocale(LC_ALL, ["en_US\0bad"]);
is_writeable("/tmp/a\0b");
sleep(5000000000);
usleep(5000000000);
number_format(1.23, 3000000000);
shmop_open(5000000000, 'c', 0644, 100);
pcntl_alarm(5000000000);
imagesetstyle($img, ['red']);
imagecrop($img, ['x' => 0, 'y' => 0, 'width' => 0, 'height' => 10]);
imageaffinematrixget(IMG_AFFINE_TRANSLATE, 'invalid');
curl_setopt($ch, CURLOPT_READFUNCTION, static function ($ch, $fp, $len) {
    return 1;
});
function readDtdMap(\Dom\DtdNamedNodeMap $map): void
{
    $node = $map[-1];
    unset($node);
}
$domEl = new DOMElement('div');
$domEl->tagName = 'span';
class BrokenSessionHandler extends SessionHandler
{
    public function open(string $path, string $name): bool
    {
        return true;
    }
}
ini_set('mysqli.default_port', '70000');

// Global function and constant conflicts with new PHP 8.6 built-in symbols.
function sodium_bin2ip(string $bin): string
{
    return $bin;
}
const ARRAY_FILTER_USE_VALUE = 0;
define('AF_UNSPEC', 0);
