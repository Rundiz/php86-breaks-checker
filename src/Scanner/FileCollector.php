<?php

declare(strict_types=1);

namespace Php86BreaksCheck\Scanner;

use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Collects PHP files from specified files or directories while honoring glob ignore patterns.
 */
class FileCollector
{
    /**
     * @var array<int, string>
     */
    private array $extensions;

    private GlobMatcher $globMatcher;

    /**
     * @param GlobMatcher $globMatcher Glob matcher for ignore patterns.
     * @param array<int, string> $extensions File extensions to scan (lowercase without dot).
     */
    public function __construct(GlobMatcher $globMatcher, array $extensions = ['php'])
    {
        $this->globMatcher = $globMatcher;
        $this->extensions = array_map('strtolower', $extensions);
    }

    /**
     * Collects all matching PHP files from the given targets (files and/or directories).
     *
     * @param array<int, string> $targets List of file or directory paths.
     * @return array{files: array<int, string>, warnings: array<int, string>}
     */
    public function collect(array $targets): array
    {
        $files = [];
        $seen = [];
        $warnings = [];
        $cwd = getcwd();
        $cwdNormalized = is_string($cwd) ? $this->normalizePath($cwd) : '';

        foreach ($targets as $target) {
            $realPath = realpath($target);
            if ($realPath === false) {
                $warnings[] = 'Path not found: ' . $target;
                continue;
            }

            if (is_file($realPath)) {
                $relative = $this->makeRelativePath($realPath, $cwdNormalized);
                if ($this->globMatcher->isIgnored($relative, false)) {
                    continue;
                }
                if (!isset($seen[$realPath])) {
                    $seen[$realPath] = true;
                    $files[] = $realPath;
                }
                continue;
            }

            if (is_dir($realPath)) {
                $baseNormalized = $this->normalizePath($realPath);
                $dirFiles = $this->collectFromDirectory($realPath, $baseNormalized);
                foreach ($dirFiles as $dirFile) {
                    if (!isset($seen[$dirFile])) {
                        $seen[$dirFile] = true;
                        $files[] = $dirFile;
                    }
                }
            }
        }

        sort($files);

        return [
            'files' => $files,
            'warnings' => $warnings,
        ];
    }

    /**
     * Recursively collects matching PHP files from a directory.
     *
     * @param string $directory Absolute directory path.
     * @param string $baseNormalized Normalized base directory path.
     * @return array<int, string>
     */
    private function collectFromDirectory(string $directory, string $baseNormalized): array
    {
        $collected = [];

        $dirIterator = new RecursiveDirectoryIterator(
            $directory,
            RecursiveDirectoryIterator::SKIP_DOTS
        );

        $filterIterator = new RecursiveCallbackFilterIterator(
            $dirIterator,
            function (SplFileInfo $current) use ($baseNormalized): bool {
                $pathname = $current->getPathname();
                $relative = $this->makeRelativePath($pathname, $baseNormalized);
                $isDir = $current->isDir();

                if ($this->globMatcher->isIgnored($relative, $isDir)) {
                    return false;
                }

                if ($isDir) {
                    return true;
                }

                $ext = strtolower($current->getExtension());

                return in_array($ext, $this->extensions, true);
            }
        );

        $iterator = new RecursiveIteratorIterator(
            $filterIterator,
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $fileInfo) {
            if ($fileInfo instanceof SplFileInfo && $fileInfo->isFile()) {
                $real = $fileInfo->getRealPath();
                if ($real !== false) {
                    $collected[] = $real;
                }
            }
        }

        return $collected;
    }

    /**
     * Computes a forward-slash relative path from a base directory.
     *
     * @param string $path Full path.
     * @param string $baseNormalized Normalized base directory path.
     * @return string
     */
    private function makeRelativePath(string $path, string $baseNormalized): string
    {
        $normalized = $this->normalizePath($path);
        if ($baseNormalized !== '') {
            $prefix = rtrim($baseNormalized, '/') . '/';
            if (PHP_OS_FAMILY === 'Windows') {
                if (stripos($normalized, $prefix) === 0) {
                    return substr($normalized, strlen($prefix));
                }
            } elseif (str_starts_with($normalized, $prefix)) {
                return substr($normalized, strlen($prefix));
            }
        }

        return $normalized;
    }

    /**
     * Normalizes path separators to forward slashes.
     *
     * @param string $path Raw path.
     * @return string
     */
    private function normalizePath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
