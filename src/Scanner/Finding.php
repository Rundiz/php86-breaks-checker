<?php

declare(strict_types=1);

namespace Php86BreaksCheck\Scanner;

/**
 * Represents a single PHP 8.6 compatibility issue or deprecation finding.
 */
class Finding
{
    public const SEVERITY_BREAKING = 'breaking';
    public const SEVERITY_DEPRECATED = 'deprecated';
    public const SEVERITY_REVIEW = 'review';

    public string $file;
    public int $line;
    public string $ruleId;
    public string $category;
    public string $severity;
    public string $title;
    public string $message;
    public string $suggestion;
    public string $referenceUrl;
    public string $codeSnippet;

    /**
     * @param string $file Absolute file path.
     * @param int $line 1-based line number.
     * @param string $ruleId Unique rule identifier.
     * @param string $category Rule category (e.g. Core, Mbstring, SPL, Standard).
     * @param string $severity One of SEVERITY_BREAKING, SEVERITY_DEPRECATED, SEVERITY_REVIEW.
     * @param string $title Short rule title.
     * @param string $message Detailed finding description.
     * @param string $suggestion Recommended fix or migration path.
     * @param string $referenceUrl Official documentation or RFC URL.
     * @param string $codeSnippet Source code line or context snippet.
     */
    public function __construct(
        string $file,
        int $line,
        string $ruleId,
        string $category,
        string $severity,
        string $title,
        string $message,
        string $suggestion,
        string $referenceUrl,
        string $codeSnippet = ''
    ) {
        $this->file = $file;
        $this->line = $line;
        $this->ruleId = $ruleId;
        $this->category = $category;
        $this->severity = $severity;
        $this->title = $title;
        $this->message = $message;
        $this->suggestion = $suggestion;
        $this->referenceUrl = $referenceUrl;
        $this->codeSnippet = $codeSnippet;
    }
}
