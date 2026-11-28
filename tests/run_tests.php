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
$namespacedBreaksFile = $fixturesDir . '/namespaced_breaks_sample.php';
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

// 2. Test breaks_sample.php and namespaced_breaks_sample.php detect all expected PHP 8.6 rule IDs.
$breaksResult = $scanner->scanFiles([$breaksFile, $namespacedBreaksFile], [$breaksFile, $namespacedBreaksFile], []);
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
    'standard.new_namespaced_function_conflict',
    'standard.new_global_class_conflict',
    'standard.new_namespaced_class_conflict',
    'standard.new_global_constant_conflict',
    'core.const_namespace',
    'core.construct_destruct_return_value',
    'core.construct_destruct_generator',
    'core.debuginfo_nullable_return',
    'core.return_in_finally',
    'session.handler_missing_methods',
    'session.set_save_handler_missing_methods',
    'core.define_third_arg',
    'core.is_a_string_not_allowed',
    'gmp.operator_lossy_float',
    'mbstring.mbregex',
    'mbstring.oniguruma_version_constant',
    'mbstring.mbregex_ini_directive',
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
    'standard.http_build_query_nested_object',
    'streams.filter_object_param_deprecated',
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
    'session.ini_nul_byte',
    'session.handler_open_missing_parent_call',
    'reflection.readonly_property_write',
    'standard.pathinfo_invalid_flags',
    'standard.sleep_out_of_range',
    'standard.usleep_out_of_range',
    'standard.number_format_decimals_range',
    'standard.nul_byte_value_error',
    'shm.key_out_of_range',
    'pcntl.alarm_out_of_range',
    'phar.mungserver_invalid_entry',
    'zip.addglob_pattern_invalid_option',
    'sockets.so_attach_reuseport_cbpf',
    'intl.breakiterator_getlocale_invalid_type',
    'intl.uconverter_subst_too_long',
    'gmp.unsigned_long_out_of_range',
    'gmp.nul_byte_value_error',
    'gd.invalid_argument_type',
    'curl.readfunction_invalid_return',
    'dom.dtdnamednodemap_invalid_index',
    'dom.readonly_asymmetric_visibility',
    'mysqli.default_port_out_of_range',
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

$expectedReportFile = $tempReportDir . DIRECTORY_SEPARATOR . 'fixtures-' . date('Y-m-d') . '.html';
$assert(
    $reportCode === 1 && is_file($expectedReportFile),
    'CLI folder scan with folder --output exits 1 and writes <folder>-YYYY-MM-DD.html'
);

$htmlContent = is_file($expectedReportFile) ? (string) file_get_contents($expectedReportFile) : '';
$assert(
    str_contains($htmlContent, 'breaks_sample.php')
    && !str_contains($htmlContent, 'clean_sample.php')
    && !str_contains($htmlContent, 'ignored_break.php')
    && str_contains($htmlContent, 'https://github.com/php/php-src/blob/PHP-8.6/UPGRADING')
    && str_contains($htmlContent, 'https://github.com/Rundiz/php86-breaks-checker'),
    'HTML report includes breaks_sample.php, reference & repository links, and omits clean_sample.php & ignored_break.php'
);

// 5. Test --output as folder with single file target (<folder>-<file>-YYYY-MM-DD.html).
$singleFileOut = [];
$singleFileCode = 0;
$cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg((string) $entryScript)
    . ' ' . escapeshellarg($cleanFile)
    . ' --output=' . escapeshellarg($tempReportDir);
exec($cmd, $singleFileOut, $singleFileCode);

$expectedSingleFileReport = $tempReportDir . DIRECTORY_SEPARATOR . 'fixtures-clean_sample.php-' . date('Y-m-d') . '.html';
$assert(
    $singleFileCode === 0 && is_file($expectedSingleFileReport),
    'CLI single file scan with folder --output writes <folder>-<file>-YYYY-MM-DD.html'
);

// 6. Test --output as folder with multiple file targets (<md5>-YYYY-MM-DD.html).
$multiTargets = [$breaksFile, $cleanFile];
$multiOut = [];
$multiCode = 0;
$cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg((string) $entryScript)
    . ' ' . escapeshellarg($multiTargets[0])
    . ' ' . escapeshellarg($multiTargets[1])
    . ' --output=' . escapeshellarg($tempReportDir);
exec($cmd, $multiOut, $multiCode);

$expectedMultiReport = $tempReportDir . DIRECTORY_SEPARATOR . md5(implode("\n", $multiTargets)) . '-' . date('Y-m-d') . '.html';
$assert(
    $multiCode === 1 && is_file($expectedMultiReport),
    'CLI multiple file scan with folder --output writes <md5>-YYYY-MM-DD.html'
);

// 7. Test --output as file path (<name>-YYYY-MM-DD.html).
$customFileOption = $tempReportDir . DIRECTORY_SEPARATOR . 'custom-audit.html';
$customFileOut = [];
$customFileCode = 0;
$cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg((string) $entryScript)
    . ' ' . escapeshellarg($cleanFile)
    . ' --output=' . escapeshellarg($customFileOption);
exec($cmd, $customFileOut, $customFileCode);

$expectedCustomFileReport = $tempReportDir . DIRECTORY_SEPARATOR . 'custom-audit-' . date('Y-m-d') . '.html';
$assert(
    $customFileCode === 0 && is_file($expectedCustomFileReport),
    'CLI file --output uses file name as report prefix (<name>-YYYY-MM-DD.html)'
);

// 8. Test missing --output writes ./php86-report-YYYY-MM-DD.html in current working directory.
$origCwd = getcwd();
chdir($tempReportDir);
$defaultOut = [];
$defaultCode = 0;
$cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg((string) $entryScript)
    . ' ' . escapeshellarg($cleanFile);
exec($cmd, $defaultOut, $defaultCode);
if (is_string($origCwd)) {
    chdir($origCwd);
}

$expectedDefaultReport = $tempReportDir . DIRECTORY_SEPARATOR . 'php86-report-' . date('Y-m-d') . '.html';
$assert(
    $defaultCode === 0 && is_file($expectedDefaultReport),
    'CLI without --output keeps default ./php86-report-YYYY-MM-DD.html'
);

// Clean up temp reports in system temp folder.
foreach ([
    $expectedReportFile,
    $expectedSingleFileReport,
    $expectedMultiReport,
    $expectedCustomFileReport,
    $expectedDefaultReport,
] as $fileToRemove) {
    if (is_file($fileToRemove)) {
        @unlink($fileToRemove);
    }
}
@rmdir($tempReportDir);

echo PHP_EOL . 'Summary: ' . $testsPassed . ' passed, ' . $testsFailed . ' failed.' . PHP_EOL;
exit($testsFailed > 0 ? 1 : 0);
