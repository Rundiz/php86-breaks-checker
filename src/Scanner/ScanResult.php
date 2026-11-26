<?php

declare(strict_types=1);

namespace Php86BreaksCheck\Scanner;

/**
 * Aggregated results of a PHP 8.6 compatibility scan.
 */
class ScanResult
{
    /**
     * @var array<int, string>
     */
    public array $targets = [];

    /**
     * @var array<int, string>
     */
    public array $ignorePatterns = [];

    public int $totalFilesScanned = 0;

    /**
     * @var array<string, array<int, Finding>>
     */
    public array $findingsByFile = [];

    /**
     * @var array<string, string>
     */
    public array $parseErrors = [];

    /**
     * @var array<int, string>
     */
    public array $warnings = [];

    public float $durationSeconds = 0.0;

    public string $scannedAt = '';

    /**
     * Adds a finding to the result set.
     *
     * @param Finding $finding Finding instance.
     * @return void
     */
    public function addFinding(Finding $finding): void
    {
        if (!isset($this->findingsByFile[$finding->file])) {
            $this->findingsByFile[$finding->file] = [];
        }
        $this->findingsByFile[$finding->file][] = $finding;
    }

    /**
     * Returns the total number of findings across all files.
     *
     * @return int
     */
    public function getTotalFindings(): int
    {
        $total = 0;
        foreach ($this->findingsByFile as $findings) {
            $total += count($findings);
        }

        return $total;
    }

    /**
     * Returns the number of files that have at least one finding.
     *
     * @return int
     */
    public function getAffectedFilesCount(): int
    {
        return count($this->findingsByFile);
    }

    /**
     * Returns finding counts grouped by severity.
     *
     * @return array<string, int>
     */
    public function getCountsBySeverity(): array
    {
        $counts = [
            Finding::SEVERITY_BREAKING => 0,
            Finding::SEVERITY_DEPRECATED => 0,
            Finding::SEVERITY_REVIEW => 0,
        ];

        foreach ($this->findingsByFile as $findings) {
            foreach ($findings as $finding) {
                if (!isset($counts[$finding->severity])) {
                    $counts[$finding->severity] = 0;
                }
                $counts[$finding->severity]++;
            }
        }

        return $counts;
    }
}
