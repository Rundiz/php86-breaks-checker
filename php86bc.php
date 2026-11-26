#!/usr/bin/env php
<?php

declare(strict_types=1);

use Php86BreaksCheck\Cli\Application;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, 'This tool must be run from the command line.' . PHP_EOL);
    exit(2);
}

$php86bcAutoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($php86bcAutoload)) {
    fwrite(
        STDERR,
        'Composer autoloader not found. Please run "composer install" in ' . __DIR__ . PHP_EOL
    );
    exit(2);
}

ini_set('memory_limit', '-1');

require_once $php86bcAutoload;

$php86bcApp = new Application();
exit($php86bcApp->run($argv));
