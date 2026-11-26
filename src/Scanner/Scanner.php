<?php

declare(strict_types=1);

namespace Php86BreaksCheck\Scanner;

use PhpParser\Error as PhpParserError;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Orchestrates parsing PHP files and executing PHP 8.6 AST checks.
 */
class Scanner
{
    private Parser $parser;

    public function __construct()
    {
        $factory = new ParserFactory();
        $this->parser = $factory->createForNewestSupportedVersion();
    }

    /**
     * Scans a list of PHP files and returns aggregated results.
     *
     * @param array<int, string> $files Absolute paths of PHP files to scan.
     * @param array<int, string> $targets Original CLI target arguments.
     * @param array<int, string> $ignorePatterns Glob patterns that were ignored.
     * @param array<int, string> $warnings Non-fatal collection warnings.
     * @return ScanResult
     */
    public function scanFiles(
        array $files,
        array $targets,
        array $ignorePatterns,
        array $warnings = []
    ): ScanResult {
        $startTime = microtime(true);
        $result = new ScanResult();
        $result->targets = $targets;
        $result->ignorePatterns = $ignorePatterns;
        $result->warnings = $warnings;
        $result->scannedAt = date('Y-m-d H:i:s');

        foreach ($files as $filePath) {
            $result->totalFilesScanned++;
            $this->scanSingleFile($filePath, $result);
        }

        $result->durationSeconds = microtime(true) - $startTime;

        return $result;
    }

    /**
     * Parses and scans a single PHP file.
     *
     * @param string $filePath Absolute file path.
     * @param ScanResult $result Result accumulator.
     * @return void
     */
    private function scanSingleFile(string $filePath, ScanResult $result): void
    {
        $code = @file_get_contents($filePath);
        if ($code === false) {
            $result->parseErrors[$filePath] = 'Unable to read file.';
            return;
        }

        try {
            $ast = $this->parser->parse($code);
        } catch (PhpParserError $e) {
            $result->parseErrors[$filePath] = $e->getMessage();
            return;
        }

        if ($ast === null) {
            return;
        }

        $lines = preg_split('/\R/', $code);
        if (!is_array($lines)) {
            $lines = [];
        }

        $nameResolver = new NameResolver(null, [
            'preserveOriginalNames' => true,
            'replaceNodes' => false,
        ]);

        $visitor = new Php86NodeVisitor($filePath, $lines);

        $traverser = new NodeTraverser();
        $traverser->addVisitor($nameResolver);
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);

        foreach ($visitor->getFindings() as $finding) {
            $result->addFinding($finding);
        }
    }
}
