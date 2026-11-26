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

        deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        unpack('s1<value', "\x01\x00");
        setlocale(LC_ALL, ['en_US.UTF-8', 'en_US']);
        array_filter($arr, static fn ($v): bool => $v > 0, ARRAY_FILTER_USE_BOTH);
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

function clamp(int $v, int $min, int $max): int
{
    // Namespaced clamp() does NOT conflict with global clamp().
    return max($min, min($max, $v));
}
