<?php

declare(strict_types=1);

namespace Php86BreaksCheck\Cli;

/**
 * Parsed CLI options for php86bc.
 */
class Options
{
    /**
     * @var array<int, string>
     */
    public array $targets = [];

    /**
     * @var array<int, string>
     */
    public array $ignorePatterns = [];

    /**
     * @var array<int, string>
     */
    public array $extensions = ['php'];

    public string $outputPath = '';

    public bool $showHelp = false;

    public bool $showVersion = false;
}
