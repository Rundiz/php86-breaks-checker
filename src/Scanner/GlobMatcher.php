<?php

declare(strict_types=1);

namespace Php86BreaksCheck\Scanner;

/**
 * Matches relative or absolute file/folder paths against glob patterns.
 */
class GlobMatcher
{
    /**
     * @var array<int, string>
     */
    private array $patterns = [];

    /**
     * @param array<int, string> $patterns Glob patterns to ignore.
     */
    public function __construct(array $patterns = [])
    {
        foreach ($patterns as $pattern) {
            $normalized = $this->normalizePattern($pattern);
            if ($normalized !== '') {
                $this->patterns[] = $normalized;
            }
        }
    }

    /**
     * Returns the normalized list of glob patterns.
     *
     * @return array<int, string>
     */
    public function getPatterns(): array
    {
        return $this->patterns;
    }

    /**
     * Checks whether a relative path (or directory path) matches any configured ignore pattern.
     *
     * @param string $relativePath Path relative to the scan base directory.
     * @param bool $isDirectory Whether the path represents a directory.
     * @return bool
     */
    public function isIgnored(string $relativePath, bool $isDirectory = false): bool
    {
        if ($this->patterns === []) {
            return false;
        }

        $path = $this->normalizePath($relativePath);
        if ($path === '') {
            return false;
        }

        $segments = explode('/', $path);

        foreach ($this->patterns as $pattern) {
            if ($this->matchesPattern($path, $segments, $pattern, $isDirectory)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalizes a glob pattern.
     *
     * @param string $pattern Raw glob pattern.
     * @return string
     */
    private function normalizePattern(string $pattern): string
    {
        $pattern = trim($pattern);
        $pattern = str_replace('\\', '/', $pattern);
        while (str_starts_with($pattern, './')) {
            $pattern = substr($pattern, 2);
        }
        $pattern = trim($pattern, '/');

        return $pattern;
    }

    /**
     * Normalizes a file or directory path to forward slashes.
     *
     * @param string $path Raw path.
     * @return string
     */
    private function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        while (str_starts_with($path, './')) {
            $path = substr($path, 2);
        }

        return trim($path, '/');
    }

    /**
     * Tests a normalized path against a single normalized glob pattern.
     *
     * @param string $path Normalized relative path.
     * @param array<int, string> $segments Path segments.
     * @param string $pattern Normalized glob pattern.
     * @param bool $isDirectory Whether the target is a directory.
     * @return bool
     */
    private function matchesPattern(string $path, array $segments, string $pattern, bool $isDirectory): bool
    {
        $hasSlash = str_contains($pattern, '/');

        if (!$hasSlash) {
            $regex = $this->globToRegex($pattern);
            foreach ($segments as $segment) {
                if (preg_match($regex, $segment) === 1) {
                    return true;
                }
            }

            return preg_match($regex, $path) === 1;
        }

        // Exact glob match against the full relative path.
        $regex = $this->globToRegex($pattern);
        if (preg_match($regex, $path) === 1) {
            return true;
        }

        // If the pattern ends with "/*" or "/**", also match the directory itself (e.g. "vendor/*" matches dir "vendor").
        if ($isDirectory) {
            if (str_ends_with($pattern, '/**')) {
                $dirPattern = substr($pattern, 0, -3);
                if ($dirPattern !== '' && preg_match($this->globToRegex($dirPattern), $path) === 1) {
                    return true;
                }
            } elseif (str_ends_with($pattern, '/*')) {
                $dirPattern = substr($pattern, 0, -2);
                if ($dirPattern !== '' && preg_match($this->globToRegex($dirPattern), $path) === 1) {
                    return true;
                }
            }
        }

        // Match any file/subfolder inside a matched directory pattern (e.g. "foo/bar" ignores "foo/bar/baz.php").
        $prefixRegex = $this->globToRegex($pattern . '/**');
        if (preg_match($prefixRegex, $path) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Converts a glob pattern (*, **, ?, [...]) to a case-insensitive PCRE regex on Windows or case-sensitive on POSIX.
     *
     * @param string $glob Normalized glob pattern.
     * @return string
     */
    private function globToRegex(string $glob): string
    {
        $length = strlen($glob);
        $regex = '^';
        $i = 0;

        while ($i < $length) {
            $char = $glob[$i];

            if ($char === '*') {
                if ($i + 1 < $length && $glob[$i + 1] === '*') {
                    // Handle "**/" to match zero or more directory levels.
                    if ($i + 2 < $length && $glob[$i + 2] === '/') {
                        $regex .= '(?:.*/)?';
                        $i += 3;
                        continue;
                    }
                    $regex .= '.*';
                    $i += 2;
                    continue;
                }
                $regex .= '[^/]*';
                $i++;
                continue;
            }

            if ($char === '?') {
                $regex .= '[^/]';
                $i++;
                continue;
            }

            if ($char === '[') {
                $closePos = strpos($glob, ']', $i + 1);
                if ($closePos !== false) {
                    $classContent = substr($glob, $i + 1, $closePos - $i - 1);
                    if (str_starts_with($classContent, '!')) {
                        $classContent = '^' . substr($classContent, 1);
                    }
                    $regex .= '[' . str_replace('#', '\\#', $classContent) . ']';
                    $i = $closePos + 1;
                    continue;
                }
            }

            $regex .= preg_quote($char, '#');
            $i++;
        }

        $regex .= '$';
        $modifiers = PHP_OS_FAMILY === 'Windows' ? 'i' : '';

        return '#' . $regex . '#' . $modifiers;
    }
}
