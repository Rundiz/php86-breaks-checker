<?php

declare(strict_types=1);

namespace Php86BreaksCheck\Cli;

use Php86BreaksCheck\Report\HtmlReportGenerator;
use Php86BreaksCheck\Scanner\FileCollector;
use Php86BreaksCheck\Scanner\Finding;
use Php86BreaksCheck\Scanner\GlobMatcher;
use Php86BreaksCheck\Scanner\Scanner;

/**
 * Main CLI application controller for the PHP 8.6 Breaks Checker.
 */
class Application
{
    public const VERSION = '1.0.1';

    /**
     * Runs the CLI application with raw $argv arguments.
     *
     * @param array<int, string> $argv Command line arguments.
     * @return int Exit code (0 = clean/help, 1 = issues found, 2 = CLI error).
     */
    public function run(array $argv): int
    {
        try {
            $options = $this->parseArguments($argv);
        } catch (\InvalidArgumentException $e) {
            fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
            fwrite(STDERR, 'Run with --help for usage information.' . PHP_EOL);
            return 2;
        }

        if ($options->showHelp) {
            echo $this->getHelpText();
            return 0;
        }

        if ($options->showVersion) {
            echo 'PHP 8.6 Breaks Checker (php86bc) v' . self::VERSION . PHP_EOL;
            return 0;
        }

        if ($options->targets === []) {
            $cwd = getcwd();
            if ($cwd === false) {
                fwrite(STDERR, 'Error: Unable to determine current working directory.' . PHP_EOL);
                return 2;
            }
            $options->targets = [$cwd];
        }

        $globMatcher = new GlobMatcher($options->ignorePatterns);
        $collector = new FileCollector($globMatcher, $options->extensions);
        $collection = $collector->collect($options->targets);

        foreach ($collection['warnings'] as $warning) {
            fwrite(STDERR, 'Warning: ' . $warning . PHP_EOL);
        }

        $scanner = new Scanner();
        $result = $scanner->scanFiles(
            $collection['files'],
            $options->targets,
            $globMatcher->getPatterns(),
            $collection['warnings']
        );

        $reportPath = $this->resolveReportPath($options->outputPath, $options->targets);
        $reportGenerator = new HtmlReportGenerator();
        $html = $reportGenerator->generate($result);

        $reportDir = dirname($reportPath);
        if (!is_dir($reportDir) && !@mkdir($reportDir, 0777, true) && !is_dir($reportDir)) {
            fwrite(STDERR, 'Error: Unable to create output directory: ' . $reportDir . PHP_EOL);
            return 2;
        }

        if (@file_put_contents($reportPath, $html) === false) {
            fwrite(STDERR, 'Error: Unable to write HTML report to: ' . $reportPath . PHP_EOL);
            return 2;
        }

        $this->printSummary($result, $reportPath);

        return $result->getTotalFindings() > 0 ? 1 : 0;
    }

    /**
     * Parses CLI arguments into an Options object.
     *
     * @param array<int, string> $argv Raw argv array.
     * @return Options
     * @throws \InvalidArgumentException When an unknown option or missing value is encountered.
     */
    private function parseArguments(array $argv): Options
    {
        $options = new Options();
        $count = count($argv);
        $parsingOptions = true;

        for ($i = 1; $i < $count; $i++) {
            $arg = $argv[$i];

            if ($parsingOptions && $arg === '--') {
                $parsingOptions = false;
                continue;
            }

            if ($parsingOptions && ($arg === '--help' || $arg === '-h')) {
                $options->showHelp = true;
                return $options;
            }

            if ($parsingOptions && ($arg === '--version' || $arg === '-V')) {
                $options->showVersion = true;
                return $options;
            }

            if ($parsingOptions && ($arg === '--ignore' || $arg === '-i')) {
                if (!isset($argv[$i + 1])) {
                    throw new \InvalidArgumentException('Option ' . $arg . ' requires a glob pattern value.');
                }
                $this->appendCommaSeparated($options->ignorePatterns, $argv[++$i]);
                continue;
            }

            if ($parsingOptions && str_starts_with($arg, '--ignore=')) {
                $this->appendCommaSeparated($options->ignorePatterns, substr($arg, 9));
                continue;
            }

            if ($parsingOptions && ($arg === '--output' || $arg === '-o')) {
                if (!isset($argv[$i + 1])) {
                    throw new \InvalidArgumentException('Option ' . $arg . ' requires a file or directory path.');
                }
                $options->outputPath = $argv[++$i];
                continue;
            }

            if ($parsingOptions && str_starts_with($arg, '--output=')) {
                $options->outputPath = substr($arg, 9);
                continue;
            }

            if ($parsingOptions && ($arg === '--ext' || $arg === '-e')) {
                if (!isset($argv[$i + 1])) {
                    throw new \InvalidArgumentException('Option ' . $arg . ' requires a comma-separated list of extensions.');
                }
                $options->extensions = $this->parseExtensions($argv[++$i]);
                continue;
            }

            if ($parsingOptions && str_starts_with($arg, '--ext=')) {
                $options->extensions = $this->parseExtensions(substr($arg, 6));
                continue;
            }

            if ($parsingOptions && str_starts_with($arg, '-')) {
                throw new \InvalidArgumentException('Unknown option: ' . $arg);
            }

            $options->targets[] = $arg;
        }

        return $options;
    }

    /**
     * Splits a comma-separated list and appends non-empty trimmed items.
     *
     * @param array<int, string> $targetList Target array to append into.
     * @param string $raw Raw comma-separated string.
     * @return void
     */
    private function appendCommaSeparated(array &$targetList, string $raw): void
    {
        foreach (explode(',', $raw) as $part) {
            $trimmed = trim($part);
            if ($trimmed !== '') {
                $targetList[] = $trimmed;
            }
        }
    }

    /**
     * Parses a comma-separated list of file extensions.
     *
     * @param string $raw Raw extension list.
     * @return array<int, string>
     */
    private function parseExtensions(string $raw): array
    {
        $exts = [];
        foreach (explode(',', $raw) as $part) {
            $clean = strtolower(ltrim(trim($part), '.'));
            if ($clean !== '') {
                $exts[] = $clean;
            }
        }

        return $exts !== [] ? array_values(array_unique($exts)) : ['php'];
    }

    /**
     * Resolves the HTML report output path, ensuring it always ends with a YYYY-MM-DD suffix.
     *
     * @param string $outputOption User-provided output path (file or directory) or empty string.
     * @param array<int, string> $targets Target paths passed to the CLI.
     * @return string
     */
    private function resolveReportPath(string $outputOption, array $targets): string
    {
        $dateSuffix = date('Y-m-d');
        $defaultFilename = 'php86-report-' . $dateSuffix . '.html';

        if ($outputOption === '') {
            $cwd = getcwd();
            $baseDir = is_string($cwd) ? $cwd : '.';
            return $baseDir . DIRECTORY_SEPARATOR . $defaultFilename;
        }

        if (is_dir($outputOption) || str_ends_with($outputOption, '/') || str_ends_with($outputOption, '\\')) {
            $prefix = $this->resolveFolderOutputPrefix($targets);
            return rtrim($outputOption, '/\\') . DIRECTORY_SEPARATOR . $prefix . '-' . $dateSuffix . '.html';
        }

        $dir = dirname($outputOption);
        $base = basename($outputOption);

        // Strip .html/.htm extension if present so we can ensure -YYYY-MM-DD.html suffix.
        if (preg_match('/\.html?$/i', $base) === 1) {
            $stem = preg_replace('/\.html?$/i', '', $base);
        } else {
            $stem = $base;
        }

        if (!is_string($stem) || $stem === '') {
            $stem = 'php86-report';
        }

        if (preg_match('/-\d{4}-\d{2}-\d{2}$/', $stem) !== 1) {
            $stem .= '-' . $dateSuffix;
        }

        return ($dir === '.' ? '' : $dir . DIRECTORY_SEPARATOR) . $stem . '.html';
    }

    /**
     * Builds the report filename prefix when --output is a directory.
     *
     * @param array<int, string> $targets Target paths passed to the CLI.
     * @return string
     */
    private function resolveFolderOutputPrefix(array $targets): string
    {
        if ($targets === []) {
            return 'php86-report';
        }

        if (count($targets) > 1) {
            return md5(implode("\n", $targets));
        }

        $target = $targets[0];
        $realTarget = realpath($target);
        $resolvedTarget = $realTarget !== false ? $realTarget : $target;
        $trimmedTarget = rtrim($resolvedTarget, '/\\');

        if (is_dir($resolvedTarget)) {
            $folderName = $this->sanitizePrefix(basename($trimmedTarget));
            return $folderName !== '' ? $folderName : 'php86-report';
        }

        $fileName = $this->sanitizePrefix(basename($trimmedTarget));
        $parentDir = dirname($trimmedTarget);
        if ($parentDir === '.' || $parentDir === '') {
            $cwd = getcwd();
            $parentDir = is_string($cwd) ? $cwd : '';
        }
        $parentName = $this->sanitizePrefix(basename(rtrim($parentDir, '/\\')));

        if ($parentName !== '' && $fileName !== '') {
            return $parentName . '-' . $fileName;
        }

        if ($fileName !== '') {
            return $fileName;
        }

        return 'php86-report';
    }

    /**
     * Sanitizes a string for safe use as a report filename prefix.
     *
     * @param string $value Raw prefix value.
     * @return string
     */
    private function sanitizePrefix(string $value): string
    {
        $sanitized = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/', '-', $value);
        if (!is_string($sanitized)) {
            return '';
        }

        return trim($sanitized, ' .-');
    }

    /**
     * Prints a concise summary of the scan results to stdout.
     *
     * @param \Php86BreaksCheck\Scanner\ScanResult $result Scan result.
     * @param string $reportPath Path to generated HTML report.
     * @return void
     */
    private function printSummary(\Php86BreaksCheck\Scanner\ScanResult $result, string $reportPath): void
    {
        $counts = $result->getCountsBySeverity();
        $totalFindings = $result->getTotalFindings();
        $affectedFiles = $result->getAffectedFilesCount();
        $cleanFiles = max(0, $result->totalFilesScanned - $affectedFiles - count($result->parseErrors));

        echo PHP_EOL;
        echo 'PHP 8.6 Breaks Checker - Scan Complete' . PHP_EOL;
        echo str_repeat('-', 44) . PHP_EOL;
        echo 'Files scanned: ' . $result->totalFilesScanned . PHP_EOL;
        echo 'Affected files: ' . $affectedFiles . PHP_EOL;
        echo 'Clean files (omitted): ' . $cleanFiles . PHP_EOL;
        if ($result->parseErrors !== []) {
            echo 'Parse errors: ' . count($result->parseErrors) . PHP_EOL;
        }
        echo 'Total findings: ' . $totalFindings
            . ' (Breaking: ' . $counts[Finding::SEVERITY_BREAKING]
            . ', Deprecated: ' . $counts[Finding::SEVERITY_DEPRECATED]
            . ', Review: ' . $counts[Finding::SEVERITY_REVIEW] . ')' . PHP_EOL;
        echo 'Duration: ' . number_format($result->durationSeconds, 3) . 's' . PHP_EOL;
        echo 'HTML report: ' . (realpath($reportPath) ?: $reportPath) . PHP_EOL;
        echo PHP_EOL;
    }

    /**
     * Builds the CLI --help text.
     *
     * @return string
     */
    private function getHelpText(): string
    {
        return <<<'HELP'
PHP 8.6 Breaks Checker (php86bc)
Scans a single folder or multiple PHP files for PHP 8.6-only deprecations,
removals, and backward-incompatible changes, and generates a single HTML report.

USAGE:
  php php86bc.php [OPTIONS] [TARGET ...]

TARGETS:
  [TARGET ...]          A single folder path OR one or more PHP file/folder paths.
                        If omitted, the current working directory is scanned.

OPTIONS:
  -i, --ignore=<GLOB>   Ignore folders or files matching a glob pattern.
                        Supports *, **, ?, and character classes [...].
                        Can be passed multiple times or comma-separated.
                        Examples:
                          --ignore="vendor/*"
                          --ignore="vendor/**,node_modules/**,tests/fixtures/*"
                          -i "cache/*" -i "*.blade.php"
  -o, --output=<PATH>   Output path (file or directory) for the HTML report.
                        Always receives the -YYYY-MM-DD.html suffix:
                        - Omitted: ./php86-report-YYYY-MM-DD.html
                        - File path: uses the file name as prefix
                          (<name>-YYYY-MM-DD.html)
                        - Directory path: prefixes by scan target:
                          * Single folder: <folder>-YYYY-MM-DD.html
                          * Single file: <folder>-<file>-YYYY-MM-DD.html
                          * Multiple targets: <md5-of-targets>-YYYY-MM-DD.html
  -e, --ext=<LIST>      Comma-separated file extensions to scan.
                        Default: php
  -V, --version         Display version information.
  -h, --help            Display this help text.

EXAMPLES:
  php php86bc.php
  php php86bc.php C:\projects\myapp --ignore="vendor/**,storage/**"
  php php86bc.php src/index.php src/helpers.php --output=reports/myapp.html

EXIT CODES:
  0  No PHP 8.6 compatibility issues found (or --help / --version).
  1  One or more PHP 8.6 issues were detected.
  2  Invalid arguments or I/O error.

HELP;
    }
}
