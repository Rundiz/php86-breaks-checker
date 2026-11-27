<?php

declare(strict_types=1);

namespace Php86BreaksCheck\Report;

use Php86BreaksCheck\Scanner\Finding;
use Php86BreaksCheck\Scanner\RuleRegistry;
use Php86BreaksCheck\Scanner\ScanResult;

/**
 * Generates a self-contained single-file HTML report of PHP 8.6 compatibility findings.
 */
class HtmlReportGenerator
{
    /**
     * Renders the complete HTML report document.
     *
     * @param ScanResult $result Aggregated scan result.
     * @return string
     */
    public function generate(ScanResult $result): string
    {
        $counts = $result->getCountsBySeverity();
        $totalFindings = $result->getTotalFindings();
        $affectedFiles = $result->getAffectedFilesCount();
        $parseErrorsCount = count($result->parseErrors);
        $cleanFiles = max(0, $result->totalFilesScanned - $affectedFiles - $parseErrorsCount);
        $resources = RuleRegistry::getReferenceResources();

        $categories = [];
        foreach ($result->findingsByFile as $findings) {
            foreach ($findings as $finding) {
                $categories[$finding->category] = true;
            }
        }
        ksort($categories);

        $html = '<!DOCTYPE html>' . "\n";
        $html .= '<html lang="en">' . "\n";
        $html .= '<head>' . "\n";
        $html .= '<meta charset="UTF-8">' . "\n";
        $html .= '<meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n";
        $html .= '<title>PHP 8.6 Compatibility Report (' . $this->e(substr($result->scannedAt, 0, 10)) . ')</title>' . "\n";
        $html .= '<style>' . $this->getCss() . '</style>' . "\n";
        $html .= '</head>' . "\n";
        $html .= '<body>' . "\n";
        $html .= '<div class="container">' . "\n";

        // Header
        $html .= '<header class="header">' . "\n";
        $html .= '<div>' . "\n";
        $html .= '<h1>PHP 8.6 Compatibility &amp; Deprecation Report</h1>' . "\n";
        $html .= '<p class="subtitle">PHP 8.6-only checks &middot; Clean files omitted to avoid clutter</p>' . "\n";
        $html .= '</div>' . "\n";
        $statusClass = $totalFindings === 0 ? 'status-clean' : 'status-issues';
        $statusLabel = $totalFindings === 0 ? 'No PHP 8.6 Breaks Found' : $totalFindings . ' Issue(s) Found';
        $html .= '<div class="status-pill ' . $statusClass . '">' . $this->e($statusLabel) . '</div>' . "\n";
        $html .= '</header>' . "\n";

        // Summary cards
        $html .= '<section class="summary-grid">' . "\n";
        $html .= $this->renderCard('Files Scanned', (string) $result->totalFilesScanned, 'card-neutral');
        $html .= $this->renderCard('Affected Files', (string) $affectedFiles, $affectedFiles > 0 ? 'card-warn' : 'card-ok');
        $html .= $this->renderCard('Clean Files (Omitted)', (string) $cleanFiles, 'card-ok');
        $html .= $this->renderCard('Breaking / Error', (string) $counts[Finding::SEVERITY_BREAKING], 'card-breaking');
        $html .= $this->renderCard('Deprecated', (string) $counts[Finding::SEVERITY_DEPRECATED], 'card-deprecated');
        $html .= $this->renderCard('Behavior Review', (string) $counts[Finding::SEVERITY_REVIEW], 'card-review');
        $html .= '</section>' . "\n";

        // Scan metadata
        $html .= '<section class="meta-box">' . "\n";
        $html .= '<div class="meta-row"><strong>Scanned At:</strong> ' . $this->e($result->scannedAt) . ' (' . number_format($result->durationSeconds, 3) . 's)</div>' . "\n";
        $html .= '<div class="meta-row"><strong>Targets:</strong> <code>' . $this->e(implode(', ', $result->targets)) . '</code></div>' . "\n";
        if ($result->ignorePatterns !== []) {
            $html .= '<div class="meta-row"><strong>Ignored Patterns:</strong> <code>' . $this->e(implode(', ', $result->ignorePatterns)) . '</code></div>' . "\n";
        }
        $html .= '<div class="meta-row"><strong>Scanner Runtime:</strong> PHP ' . $this->e(PHP_VERSION) . '</div>' . "\n";
        $html .= '</section>' . "\n";

        // Findings section
        $html .= '<section class="findings-section">' . "\n";
        $html .= '<div class="section-header">' . "\n";
        $html .= '<h2>Findings</h2>' . "\n";
        if ($totalFindings > 0) {
            $html .= '<div class="controls">' . "\n";
            $html .= '<div class="filter-buttons" role="group" aria-label="Filter by severity">' . "\n";
            $html .= '<button type="button" class="filter-btn active" data-severity="all">All (' . $totalFindings . ')</button>' . "\n";
            $html .= '<button type="button" class="filter-btn" data-severity="breaking">Breaking (' . $counts[Finding::SEVERITY_BREAKING] . ')</button>' . "\n";
            $html .= '<button type="button" class="filter-btn" data-severity="deprecated">Deprecated (' . $counts[Finding::SEVERITY_DEPRECATED] . ')</button>' . "\n";
            $html .= '<button type="button" class="filter-btn" data-severity="review">Review (' . $counts[Finding::SEVERITY_REVIEW] . ')</button>' . "\n";
            $html .= '</div>' . "\n";
            $html .= '<select id="categoryFilter" class="category-select" aria-label="Filter by category">' . "\n";
            $html .= '<option value="all">All Categories</option>' . "\n";
            foreach (array_keys($categories) as $category) {
                $html .= '<option value="' . $this->e($category) . '">' . $this->e($category) . '</option>' . "\n";
            }
            $html .= '</select>' . "\n";
            $html .= '<input type="search" id="searchInput" class="search-input" placeholder="Filter by file, rule, or message...">' . "\n";
            $html .= '</div>' . "\n";
        }
        $html .= '</div>' . "\n";

        if ($totalFindings === 0) {
            $html .= '<div class="empty-state">' . "\n";
            $html .= '<h3>All scanned files are clean!</h3>' . "\n";
            $html .= '<p>No PHP 8.6 deprecations or backward-incompatible changes were detected across ' . $result->totalFilesScanned . ' scanned file(s).</p>' . "\n";
            $html .= '</div>' . "\n";
        } else {
            foreach ($result->findingsByFile as $filePath => $findings) {
                usort($findings, static function (Finding $a, Finding $b): int {
                    return $a->line <=> $b->line;
                });

                $html .= '<div class="file-card" data-file="' . $this->e(strtolower($filePath)) . '">' . "\n";
                $html .= '<div class="file-header">' . "\n";
                $html .= '<span class="file-path">' . $this->e($filePath) . '</span>' . "\n";
                $html .= '<span class="file-count">' . count($findings) . ' issue(s)</span>' . "\n";
                $html .= '</div>' . "\n";
                $html .= '<div class="finding-list">' . "\n";

                foreach ($findings as $finding) {
                    $searchBlob = strtolower(
                        $filePath . ' ' . $finding->ruleId . ' ' . $finding->category . ' '
                        . $finding->title . ' ' . $finding->message . ' ' . $finding->codeSnippet
                    );
                    $html .= '<div class="finding-item" data-severity="' . $this->e($finding->severity) . '" data-category="' . $this->e($finding->category) . '" data-search="' . $this->e($searchBlob) . '">' . "\n";
                    $html .= '<div class="finding-top">' . "\n";
                    $html .= '<span class="badge badge-' . $this->e($finding->severity) . '">' . $this->e(strtoupper($finding->severity)) . '</span>' . "\n";
                    $html .= '<span class="badge badge-cat">' . $this->e($finding->category) . '</span>' . "\n";
                    $html .= '<span class="line-num">Line ' . $finding->line . '</span>' . "\n";
                    $html .= '<strong class="finding-title">' . $this->e($finding->title) . '</strong>' . "\n";
                    $html .= '<code class="rule-id">' . $this->e($finding->ruleId) . '</code>' . "\n";
                    $html .= '</div>' . "\n";
                    $html .= '<p class="finding-msg">' . $this->e($finding->message) . '</p>' . "\n";
                    if ($finding->codeSnippet !== '') {
                        $html .= '<pre class="code-snippet"><code>' . $this->e($finding->codeSnippet) . '</code></pre>' . "\n";
                    }
                    $html .= '<div class="finding-footer">' . "\n";
                    $html .= '<span class="suggestion"><strong>Fix:</strong> ' . $this->e($finding->suggestion) . '</span>' . "\n";
                    $html .= '<a class="ref-link" href="' . $this->e($finding->referenceUrl) . '" target="_blank" rel="noopener noreferrer">Reference &nearr;</a>' . "\n";
                    $html .= '</div>' . "\n";
                    $html .= '</div>' . "\n";
                }

                $html .= '</div>' . "\n";
                $html .= '</div>' . "\n";
            }
        }
        $html .= '</section>' . "\n";

        // Parse errors section (only if any)
        if ($result->parseErrors !== []) {
            $html .= '<section class="errors-section">' . "\n";
            $html .= '<h2>Parse Errors (' . count($result->parseErrors) . ')</h2>' . "\n";
            $html .= '<p class="section-note">These files could not be parsed as valid PHP and were skipped:</p>' . "\n";
            $html .= '<ul class="error-list">' . "\n";
            foreach ($result->parseErrors as $file => $errorMessage) {
                $html .= '<li><code>' . $this->e($file) . '</code>: ' . $this->e($errorMessage) . '</li>' . "\n";
            }
            $html .= '</ul>' . "\n";
            $html .= '</section>' . "\n";
        }

        // Resources section
        $html .= '<section class="resources-section">' . "\n";
        $html .= '<h2>PHP 8.6 Reference Resources</h2>' . "\n";
        $html .= '<p class="section-note">All checks in this report are based strictly on the following official PHP 8.6 documentation and RFCs:</p>' . "\n";
        $html .= '<ul class="resource-list">' . "\n";
        foreach ($resources as $resource) {
            $html .= '<li>' . "\n";
            $html .= '<a href="' . $this->e($resource['url']) . '" target="_blank" rel="noopener noreferrer">' . $this->e($resource['title']) . '</a>' . "\n";
            $html .= '<div class="resource-desc">' . $this->e($resource['description']) . '</div>' . "\n";
            $html .= '<div class="resource-url"><code>' . $this->e($resource['url']) . '</code></div>' . "\n";
            $html .= '</li>' . "\n";
        }
        $html .= '</ul>' . "\n";
        $html .= '</section>' . "\n";

        // Footer
        $html .= '<footer class="report-footer">' . "\n";
        $html .= 'Generated by <a href="https://github.com/Rundiz/php86-breaks-checker" target="_blank" rel="noopener noreferrer">PHP 8.6 Breaks Checker</a>' . "\n";
        $html .= '</footer>' . "\n";

        $html .= '</div>' . "\n";
        $html .= '<script>' . $this->getJs() . '</script>' . "\n";
        $html .= '</body>' . "\n";
        $html .= '</html>' . "\n";

        return $html;
    }

    /**
     * Renders a summary metric card.
     *
     * @param string $label Card label.
     * @param string $value Card value.
     * @param string $modifier CSS modifier class.
     * @return string
     */
    private function renderCard(string $label, string $value, string $modifier): string
    {
        return '<div class="card ' . $modifier . '">'
            . '<div class="card-value">' . $this->e($value) . '</div>'
            . '<div class="card-label">' . $this->e($label) . '</div>'
            . '</div>' . "\n";
    }

    /**
     * Escapes text for safe HTML output.
     *
     * @param string $value Raw text.
     * @return string
     */
    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Returns embedded CSS for the single-file HTML report.
     *
     * @return string
     */
    private function getCss(): string
    {
        return <<<'CSS'
:root {
  --bg: #f6f8fa;
  --surface: #ffffff;
  --border: #d8dee4;
  --text: #1f2328;
  --muted: #656d76;
  --breaking: #cf222e;
  --breaking-bg: #ffebe9;
  --deprecated: #9a6700;
  --deprecated-bg: #fff8c5;
  --review: #0969da;
  --review-bg: #ddf4ff;
  --ok: #1a7f37;
  --ok-bg: #dafbe1;
  --code-bg: #f3f4f6;
}
* { box-sizing: border-box; }
body {
  margin: 0;
  padding: 24px 16px 48px;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
  background: var(--bg);
  color: var(--text);
  line-height: 1.5;
}
.container { max-width: 1180px; margin: 0 auto; }
.header {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
  margin-bottom: 20px;
}
.header h1 { margin: 0; font-size: 1.6rem; }
.subtitle { margin: 4px 0 0; color: var(--muted); font-size: 0.92rem; }
.status-pill {
  padding: 8px 16px;
  border-radius: 999px;
  font-weight: 600;
  font-size: 0.9rem;
}
.status-clean { background: var(--ok-bg); color: var(--ok); }
.status-issues { background: var(--breaking-bg); color: var(--breaking); }
.summary-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: 12px;
  margin-bottom: 18px;
}
.card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 14px 16px;
  border-top: 4px solid var(--border);
}
.card-value { font-size: 1.7rem; font-weight: 700; line-height: 1.2; }
.card-label { font-size: 0.82rem; color: var(--muted); margin-top: 4px; }
.card-ok { border-top-color: var(--ok); }
.card-warn { border-top-color: var(--deprecated); }
.card-breaking { border-top-color: var(--breaking); }
.card-deprecated { border-top-color: var(--deprecated); }
.card-review { border-top-color: var(--review); }
.meta-box {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 12px 16px;
  margin-bottom: 24px;
  font-size: 0.88rem;
}
.meta-row { margin: 4px 0; word-break: break-all; }
.section-header {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-bottom: 14px;
}
.section-header h2, .errors-section h2, .resources-section h2 {
  margin: 0;
  font-size: 1.25rem;
}
.controls {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}
.filter-buttons { display: flex; gap: 6px; flex-wrap: wrap; }
.filter-btn {
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  padding: 6px 12px;
  border-radius: 6px;
  cursor: pointer;
  font-size: 0.85rem;
  font-weight: 500;
}
.filter-btn.active {
  background: var(--text);
  color: #ffffff;
  border-color: var(--text);
}
.category-select, .search-input {
  border: 1px solid var(--border);
  background: var(--surface);
  border-radius: 6px;
  padding: 6px 10px;
  font-size: 0.85rem;
}
.search-input { min-width: 230px; }
.empty-state {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 32px;
  text-align: center;
}
.empty-state h3 { margin: 0 0 8px; color: var(--ok); }
.file-card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  margin-bottom: 16px;
  overflow: hidden;
}
.file-header {
  background: #f0f3f6;
  padding: 10px 16px;
  border-bottom: 1px solid var(--border);
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  font-size: 0.9rem;
}
.file-path { font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-weight: 600; word-break: break-all; }
.file-count { color: var(--muted); white-space: nowrap; font-size: 0.82rem; }
.finding-item {
  padding: 14px 16px;
  border-bottom: 1px solid #eaeef2;
}
.finding-item:last-child { border-bottom: none; }
.finding-top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 6px;
}
.badge {
  display: inline-block;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.03em;
}
.badge-breaking { background: var(--breaking-bg); color: var(--breaking); }
.badge-deprecated { background: var(--deprecated-bg); color: var(--deprecated); }
.badge-review { background: var(--review-bg); color: var(--review); }
.badge-cat { background: #eaeef2; color: var(--text); font-weight: 600; }
.line-num {
  font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
  font-size: 0.82rem;
  color: var(--muted);
}
.finding-title { font-size: 0.96rem; }
.rule-id {
  margin-left: auto;
  font-size: 0.76rem;
  color: var(--muted);
  background: var(--code-bg);
  padding: 2px 6px;
  border-radius: 4px;
}
.finding-msg { margin: 4px 0 8px; font-size: 0.9rem; color: #333b44; }
.code-snippet {
  margin: 0 0 8px;
  padding: 8px 12px;
  background: var(--code-bg);
  border-left: 3px solid #9aa4b0;
  border-radius: 4px;
  overflow-x: auto;
  font-size: 0.84rem;
}
.finding-footer {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  font-size: 0.86rem;
}
.suggestion { color: #24292f; }
.ref-link {
  color: var(--review);
  text-decoration: none;
  font-weight: 500;
  white-space: nowrap;
}
.ref-link:hover { text-decoration: underline; }
.errors-section, .resources-section {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 18px 20px;
  margin-top: 24px;
}
.section-note { margin: 6px 0 12px; color: var(--muted); font-size: 0.88rem; }
.error-list, .resource-list { margin: 0; padding-left: 20px; }
.error-list li { margin-bottom: 6px; color: var(--breaking); font-size: 0.88rem; }
.resource-list li { margin-bottom: 12px; }
.resource-list a { color: var(--review); font-weight: 600; text-decoration: none; }
.resource-list a:hover { text-decoration: underline; }
.resource-desc { font-size: 0.86rem; color: var(--muted); margin-top: 2px; }
.resource-url { font-size: 0.78rem; color: var(--muted); margin-top: 2px; word-break: break-all; }
.report-footer {
  margin-top: 28px;
  padding-top: 16px;
  border-top: 1px solid var(--border);
  text-align: center;
  font-size: 0.85rem;
  color: var(--muted);
}
.report-footer a { color: var(--review); text-decoration: none; font-weight: 500; }
.report-footer a:hover { text-decoration: underline; }
.hidden { display: none !important; }
CSS;
    }

    /**
     * Returns embedded JavaScript for interactive report filtering.
     *
     * @return string
     */
    private function getJs(): string
    {
        return <<<'JS'
(function () {
  var activeSeverity = 'all';
  var buttons = document.querySelectorAll('.filter-btn');
  var categorySelect = document.getElementById('categoryFilter');
  var searchInput = document.getElementById('searchInput');

  function applyFilters() {
    var category = categorySelect ? categorySelect.value : 'all';
    var query = searchInput ? searchInput.value.trim().toLowerCase() : '';
    var fileCards = document.querySelectorAll('.file-card');

    fileCards.forEach(function (card) {
      var items = card.querySelectorAll('.finding-item');
      var visibleCount = 0;

      items.forEach(function (item) {
        var sev = item.getAttribute('data-severity');
        var cat = item.getAttribute('data-category');
        var blob = item.getAttribute('data-search') || '';
        var matchSev = activeSeverity === 'all' || sev === activeSeverity;
        var matchCat = category === 'all' || cat === category;
        var matchQuery = query === '' || blob.indexOf(query) !== -1;

        if (matchSev && matchCat && matchQuery) {
          item.classList.remove('hidden');
          visibleCount++;
        } else {
          item.classList.add('hidden');
        }
      });

      if (visibleCount === 0) {
        card.classList.add('hidden');
      } else {
        card.classList.remove('hidden');
      }
    });
  }

  buttons.forEach(function (btn) {
    btn.addEventListener('click', function () {
      buttons.forEach(function (b) { b.classList.remove('active'); });
      btn.classList.add('active');
      activeSeverity = btn.getAttribute('data-severity') || 'all';
      applyFilters();
    });
  });

  if (categorySelect) {
    categorySelect.addEventListener('change', applyFilters);
  }
  if (searchInput) {
    searchInput.addEventListener('input', applyFilters);
  }
})();
JS;
    }
}
