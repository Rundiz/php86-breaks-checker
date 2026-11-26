<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Php86BreaksCheck\Scanner\FileCollector;
use Php86BreaksCheck\Scanner\GlobMatcher;
use Php86BreaksCheck\Scanner\Scanner;

$testsPassed = 0;
$testsFailed = 0;

$assert = static function (bool $condition, string $label) use (&$testsPassed, &$testsFailed): void {
    if ($condition) {
        $testsPassed++;
        echo '[PASS] ' . $label . PHP_EOL;
    } else {
        $testsFailed++;
        echo '[FAIL] ' . $label . PHP_EOL;
    }
};

$fixturesDir = __DIR__ . '/fixtures';
$breaksFile = $fixturesDir . '/breaks_sample.php';
$cleanFile = $fixturesDir . '/clean_sample.php';

// 1. Test clean_sample.php produces ZERO findings (no junk).
$scanner = new Scanner();
$cleanResult = $scanner->scanFiles([$cleanFile], [$cleanFile], []);
$assert(
    $cleanResult->getTotalFindings() === 0 && $cleanResult->parseErrors === [],
    'clean_sample.php produces 0 findings and 0 parse errors (got ' . $cleanResult->getTotalFindings() . ')'
);

if ($cleanResult->getTotalFindings() > 0) {
    foreach ($cleanResult->findingsByFile as $file => $findings) {
        foreach ($findings as $f) {
            echo '  Unexpected finding in clean_sample.php line ' . $f->line . ': [' . $f->ruleId . '] ' . $f->title . PHP_EOL;
        }
    }
}

// 2. Test breaks_sample.php detects all expected PHP 8.6 rule IDs.
$breaksResult = $scanner->scanFiles([$breaksFile], [$breaksFile], []);
$foundRules = [];
foreach ($breaksResult->findingsByFile as $findings) {
    foreach ($findings as $f) {
        $foundRules[$f->ruleId] = true;
    }
}

$expectedRules = [
    'core.identifier_let_or_is',
    'core.identifier_underscore',
    'core.function_named_readonly',
    'standard.new_global_function_conflict',
    'standard.new_global_class_conflict',
    'core.const_namespace',
    'core.construct_destruct_return_value',
    'core.construct_destruct_generator',
    'core.debuginfo_nullable_return',
    'core.return_in_finally',
    'session.handler_missing_methods',
    'core.define_third_arg',
    'core.is_a_string_not_allowed',
    'mbstring.mbregex',
    'standard.deprecated_aliases',
    'standard.metaphone',
    'standard.strcoll',
    'standard.sort_locale_string',
    'spl.spl_classes',
    'spl.spl_object_hash',
    'mysqli.get_charset',
    'mysqli.stmt_init',
    'mysqli.stmt_construct_no_query',
    'spl.arrayiterator_deprecated_methods',
    'spl.splfileobject_csv_methods',
    'standard.object_param_deprecated',
    'zlib.init_non_int_option',
    'standard.php_filter_chain_limit',
    'standard.unpack_endianness_modifier',
    'standard.setlocale_array_extra_args',
    'standard.linkinfo_empty_path',
    'standard.stream_context_set_default_error_options',
    'standard.array_filter_invalid_mode',
    'soap.classmap_int_keys',
    'zip.serialize_ziparchive',
    'zip.extractto_non_string',
    'session.encode_false_check',
];

$missingRules = [];
foreach ($expectedRules as $rule) {
    if (!isset($foundRules[$rule])) {
        $missingRules[] = $rule;
    }
}

$assert(
    $missingRules === [],
    'breaks_sample.php detected all ' . count($expectedRules) . ' expected rules'
        . ($missingRules !== [] ? ' (missing: ' . implode(', ', $missingRules) . ')' : '')
);

// 3. Test GlobMatcher & FileCollector ignore patterns.
$matcher = new GlobMatcher(['ignored_dir/*']);
$collector = new FileCollector($matcher);
$collected = $collector->collect([$fixturesDir]);
$collectedBasenames = array_map('basename', $collected['files']);
$assert(
    in_array('breaks_sample.php', $collectedBasenames, true)
    && in_array('clean_sample.php', $collectedBasenames, true)
    && !in_array('ignored_break.php', $collectedBasenames, true),
    'FileCollector ignores ignored_dir/* while keeping other fixture files'
);

// 4. Test CLI --help, multiple files, single folder with --ignore, and YYYY-MM-DD HTML report output.
$phpBin = PHP_BINARY;
$entryScript = realpath(__DIR__ . '/../php86bc.php');
$baseTemp = getenv('TEMP');
if (!is_string($baseTemp) || $baseTemp === '' || !is_dir($baseTemp)) {
    $baseTemp = getenv('TMP');
}
if (!is_string($baseTemp) || $baseTemp === '' || !is_dir($baseTemp)) {
    $baseTemp = sys_get_temp_dir();
}
$tempReportDir = rtrim($baseTemp, '/\\') . DIRECTORY_SEPARATOR . 'php86bc_test_' . uniqid('', true);
mkdir($tempReportDir, 0777, true);

$helpOut = [];
$helpCode = 0;
exec(escapeshellarg($phpBin) . ' ' . escapeshellarg((string) $entryScript) . ' --help', $helpOut, $helpCode);
$assert(
    $helpCode === 0 && str_contains(implode("\n", $helpOut), 'USAGE:'),
    'CLI --help exits 0 and prints usage text'
);

$reportOut = [];
$reportCode = 0;
$cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg((string) $entryScript)
    . ' ' . escapeshellarg($fixturesDir)
    . ' --ignore=' . escapeshellarg('ignored_dir/**')
    . ' --output=' . escapeshellarg($tempReportDir);
exec($cmd, $reportOut, $reportCode);

$expectedReportFile = $tempReportDir . DIRECTORY_SEPARATOR . 'php86-report-' . date('Y-m-d') . '.html';
$assert(
    $reportCode === 1 && is_file($expectedReportFile),
    'CLI folder scan exits 1 (issues found) and writes HTML report with YYYY-MM-DD suffix'
);

$htmlContent = is_file($expectedReportFile) ? (string) file_get_contents($expectedReportFile) : '';
$assert(
    str_contains($htmlContent, 'breaks_sample.php')
    && !str_contains($htmlContent, 'clean_sample.php')
    && !str_contains($htmlContent, 'ignored_break.php')
    && str_contains($htmlContent, 'https://github.com/php/php-src/blob/PHP-8.6/UPGRADING'),
    'HTML report includes breaks_sample.php & reference links, and omits clean_sample.php & ignored_break.php'
);

// Clean up temp report in system temp folder.
if (is_file($expectedReportFile)) {
    @unlink($expectedReportFile);
}
@rmdir($tempReportDir);

echo PHP_EOL . 'Summary: ' . $testsPassed . ' passed, ' . $testsFailed . ' failed.' . PHP_EOL;
exit($testsFailed > 0 ? 1 : 0);
