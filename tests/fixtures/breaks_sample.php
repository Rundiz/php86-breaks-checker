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
