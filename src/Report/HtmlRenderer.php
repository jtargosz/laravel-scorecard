<?php

namespace Jtargosz\Scorecard\Report;

use DateTimeZone;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Checks\Status;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Scorecard;
use Jtargosz\Scorecard\Scoring\ScoreCalculator;
use RuntimeException;

/**
 * A self-contained HTML report to open in a browser. It has no scripts: the
 * Content-Security-Policy allows only the stylesheet below by its hash.
 * The output is well-formed XML, so tests can parse it, and depends only on
 * the report, so the same report always gives the same file.
 *
 * Everything from the scanned app (messages, paths, snippets) is escaped and
 * printed as text. Backticks and links are formatted only in the metadata of
 * the checks, which ships with the package.
 */
final class HtmlRenderer
{
    private const STYLESHEET = __DIR__.'/../../resources/report/report.css';

    /** Gauge circle: radius 42 in a 100 x 100 box. */
    private const RADIUS = 42;

    public function render(Report $report): string
    {
        $css = $this->stylesheet();
        $hash = base64_encode(hash('sha256', $css, true));
        $overall = $report->scores->overall;

        $parts = [
            '<!DOCTYPE html>',
            '<html lang="en" xmlns="http://www.w3.org/1999/xhtml">',
            '<head>',
            '<meta charset="utf-8" />',
            sprintf('<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'sha256-%s\'; base-uri \'none\'; form-action \'none\'" />', $hash),
            '<meta name="viewport" content="width=device-width, initial-scale=1" />',
            '<meta name="referrer" content="no-referrer" />',
            sprintf('<title>Laravel Scorecard: %s</title>', $overall === null ? 'n/a' : $overall.' / 100'),
            '<style>'.$css.'</style>',
            '</head>',
            '<body>',
            $this->header($report),
            '<main>',
            $this->scores($report),
        ];

        foreach (Category::cases() as $category) {
            $parts[] = $this->category($report, $category);
        }

        $parts[] = $this->suggestions($report);
        $parts[] = $this->suppressed($report);
        $parts[] = $this->crashed($report);
        $parts[] = $this->notes($report);
        $parts[] = '</main>';
        $parts[] = $this->footer();
        $parts[] = '</body>';
        $parts[] = '</html>';

        return implode("\n", array_filter($parts, static fn (string $part): bool => $part !== ''))."\n";
    }

    private function stylesheet(): string
    {
        $css = @file_get_contents(self::STYLESHEET);

        if ($css === false) {
            throw new RuntimeException('The stylesheet of the HTML report is missing.');
        }

        return str_replace("\r\n", "\n", $css);
    }

    private function header(Report $report): string
    {
        $generated = $report->generatedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i').' UTC';

        $lines = [
            '<header>',
            '<h1>Laravel Scorecard</h1>',
            sprintf(
                '<p class="meta">laravel-scorecard %s · Laravel %s · PHP %s · env %s · profile %s · %s</p>',
                $this->e($report->toolVersion),
                $this->e($report->laravelVersion),
                $this->e($report->phpVersion),
                $this->e($report->environment),
                $report->profile->value,
                $generated
            ),
        ];

        if ($report->baselineFile !== null) {
            $new = $report->newIssueCount();
            $lines[] = sprintf(
                '<p class="meta">Baseline <code>%s</code>: %d known, %d new %s.</p>',
                $this->e($report->baselineFile),
                $report->knownIssueCount(),
                $new,
                $new === 1 ? 'issue' : 'issues'
            );
        }

        $lines[] = '</header>';

        return implode("\n", $lines);
    }

    private function scores(Report $report): string
    {
        // The gauge carries the accessible name, so the visible label is hidden
        // from screen readers instead of being read twice.
        $lines = ['<nav class="scores" aria-label="Scores">'];
        $lines[] = sprintf('<div class="score">%s<span class="score-label" aria-hidden="true">Overall</span></div>', $this->gauge('Overall', $report->scores->overall, 96));

        foreach (Category::cases() as $category) {
            $lines[] = sprintf(
                '<a class="score" href="#%s">%s<span class="score-label" aria-hidden="true">%s</span></a>',
                $category->value,
                $this->gauge($category->label(), $report->scores->category($category), 96),
                $category->label()
            );
        }

        $lines[] = '</nav>';

        $suggestions = count($report->suggestions());
        $lines[] = sprintf(
            '<p class="counts">%d %s: %d passed, %d failed, %d skipped, %d disabled, %d %s%s</p>',
            count($report->runs),
            count($report->runs) === 1 ? 'check' : 'checks',
            count($report->withStatus(Status::Passed)),
            count($report->withStatus(Status::Failed)) - $suggestions,
            count($report->withStatus(Status::Skipped)),
            count($report->withStatus(Status::Disabled)),
            count($report->withStatus(Status::Error)),
            count($report->withStatus(Status::Error)) === 1 ? 'error' : 'errors',
            $suggestions > 0 ? sprintf(', %d %s', $suggestions, $suggestions === 1 ? 'suggestion' : 'suggestions') : ''
        );

        return implode("\n", $lines);
    }

    private function gauge(string $label, ?int $score, int $size): string
    {
        $circumference = 2 * M_PI * self::RADIUS;
        $arc = '';

        if ($score !== null && $score > 0) {
            $arc = sprintf(
                '<circle class="arc" cx="50" cy="50" r="%d" stroke-dasharray="%s %s" transform="rotate(-90 50 50)" />',
                self::RADIUS,
                self::number($circumference * min(100, $score) / 100),
                self::number($circumference)
            );
        }

        return sprintf(
            '<svg class="gauge%s level-%s" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="%d" height="%d" role="img" aria-label="%s">'
            .'<circle class="track" cx="50" cy="50" r="%d" />%s'
            .'<text class="value" x="50" y="50" text-anchor="middle" dominant-baseline="central">%s</text></svg>',
            $size < 96 ? ' gauge-small' : '',
            self::level($score),
            $size,
            $size,
            $this->e($score === null ? $label.': n/a' : sprintf('%s: %d of 100', $label, $score)),
            self::RADIUS,
            $arc,
            $score === null ? 'n/a' : (string) $score
        );
    }

    private function category(Report $report, Category $category): string
    {
        $runs = array_values(array_filter($report->runs, static fn (CheckRun $run): bool => $run->check->category() === $category));
        $failed = array_values(array_filter($report->fixOrder(), static fn (CheckRun $run): bool => $run->check->category() === $category));
        $passed = array_values(array_filter($runs, static fn (CheckRun $run): bool => $run->result->status === Status::Passed));
        $skipped = array_values(array_filter($runs, static fn (CheckRun $run): bool => $run->result->status === Status::Skipped && $run->result->reason !== Runner::PRODUCTION_ONLY && $run->result->reason !== Runner::NOT_FOR_PACKAGES));
        $notForPackages = array_filter($runs, static fn (CheckRun $run): bool => $run->result->reason === Runner::NOT_FOR_PACKAGES);
        $productionOnly = array_filter($runs, static fn (CheckRun $run): bool => $run->result->status === Status::Skipped && $run->result->reason === Runner::PRODUCTION_ONLY);
        $disabled = array_values(array_filter($runs, static fn (CheckRun $run): bool => $run->result->status === Status::Disabled));
        $score = $report->scores->category($category);

        $lines = [
            sprintf('<section id="%s" aria-labelledby="%s-title">', $category->value, $category->value),
            sprintf(
                '<div class="section-head">%s<h2 id="%s-title">%s</h2></div>',
                $this->gauge($category->label(), $score, 56),
                $category->value,
                $category->label()
            ),
        ];

        if ($runs === []) {
            $lines[] = '<p class="none">No checks ran in this category.</p>';
        }

        if ($failed !== []) {
            $lines[] = sprintf('<h3>Failed (%d)</h3>', count($failed));

            foreach ($failed as $run) {
                $lines[] = $this->check($report, $run, true);
            }
        }

        if ($productionOnly !== [] && $report->profile !== Profile::Production) {
            $count = count($productionOnly);
            $lines[] = sprintf(
                '<p class="none">%d %s only in production. Add <code>--production</code> to include %s.</p>',
                $count,
                $count === 1 ? 'check runs' : 'checks run',
                $count === 1 ? 'it' : 'them'
            );
        } elseif ($notForPackages !== []) {
            $count = count($notForPackages);
            $lines[] = sprintf(
                '<p class="none">%d %s a running app and %s not run for a package.</p>',
                $count,
                $count === 1 ? 'check needs' : 'checks need',
                $count === 1 ? 'is' : 'are'
            );
        } elseif ($score === null && $runs !== []) {
            $lines[] = '<p class="none">No scored check ran in this category.</p>';
        }

        if ($passed !== []) {
            $lines[] = $this->group('Passed', 'mark-pass', $passed, false);
        }

        if ($skipped !== []) {
            $lines[] = $this->group('Skipped', 'mark-skip', $skipped, true);
        }

        if ($disabled !== []) {
            $lines[] = $this->group('Disabled', 'mark-skip', $disabled, false);
        }

        $lines[] = '</section>';

        return implode("\n", $lines);
    }

    /**
     * @param  list<CheckRun>  $runs
     */
    private function group(string $label, string $mark, array $runs, bool $withReason): string
    {
        $lines = [sprintf('<details class="group"><summary><span class="mark %s" aria-hidden="true"></span>%s (%d)</summary>', $mark, $label, count($runs)), '<ul class="plain">'];

        foreach ($runs as $run) {
            $reason = $withReason && $run->result->reason !== null ? ': '.$this->e($run->result->reason) : '';
            $lines[] = sprintf('<li>%s <code class="id">%s</code>%s</li>', $this->e($run->check->title()), $this->e($run->check->id()), $reason);
        }

        $lines[] = '</ul>';
        $lines[] = '</details>';

        return implode("\n", $lines);
    }

    private function check(Report $report, CheckRun $run, bool $open): string
    {
        $check = $run->check;
        $severity = $check->severity();
        $impact = $report->impact($run) ?? 0;

        $summary = [
            sprintf('<span class="mark %s" aria-hidden="true"></span>', $severity === Severity::Suggestion ? 'mark-skip' : 'mark-fail-'.self::severityLevel($severity)),
            sprintf('<span class="title">%s</span>', $this->e($check->title())),
            sprintf('<code class="id">%s</code>', $this->e($check->id())),
            sprintf('<span class="severity-%s">%s</span>', $severity->value, $severity->value),
        ];

        if ($impact > 0) {
            $summary[] = sprintf('<span class="extra">overall +%d</span>', $impact);
        }

        if ($check->precision() !== 'very-high') {
            $summary[] = sprintf('<span class="extra">precision %s</span>', $this->e($check->precision()));
        }

        $lines = [
            sprintf('<details class="check"%s>', $open ? ' open="open"' : ''),
            '<summary>'.implode(' ', $summary).'</summary>',
            '<div class="check-body">',
            '<p>'.$this->format($check->why()).'</p>',
        ];

        $issues = $report->issuesNewFirst($run);
        $shown = array_slice($issues, 0, AgentSummary::MAX_ISSUES_PER_FIX, true);
        $rest = array_slice($issues, AgentSummary::MAX_ISSUES_PER_FIX, null, true);

        $lines[] = $this->issues($report, $run, $shown);

        if ($rest !== []) {
            $lines[] = sprintf('<details class="more"><summary>%d more %s</summary>', count($rest), count($rest) === 1 ? 'issue' : 'issues');
            $lines[] = $this->issues($report, $run, $rest);
            $lines[] = '</details>';
        }

        $steps = $check->fixSteps();

        if ($steps !== []) {
            $lines[] = '<h4>How to fix</h4>';
            $lines[] = '<ol>';

            foreach ($steps as $step) {
                $lines[] = '<li>'.$this->format($step).'</li>';
            }

            $lines[] = '</ol>';
        }
        $lines[] = '<h4>Check the fix</h4>';
        $lines[] = sprintf('<pre><code>%s</code></pre>', $this->e($report->verifyCommand($check)));
        $lines[] = sprintf('<p><a href="%s" rel="noopener noreferrer">Docs</a></p>', $this->e(Scorecard::docsUrl($check->id())));
        $lines[] = '</div>';
        $lines[] = '</details>';

        return implode("\n", $lines);
    }

    /**
     * @param  array<int, Issue>  $issues  keyed by the index in the run
     */
    private function issues(Report $report, CheckRun $run, array $issues): string
    {
        $lines = ['<ul class="issues">'];

        foreach ($issues as $index => $issue) {
            $item = '<li>';
            $location = $report->location($issue);

            if ($location !== null) {
                $item .= sprintf('<code class="location">%s</code>', $this->e($location));
            }

            if ($report->isBaselined($run, $index)) {
                $item .= ' <span class="known">known, in the baseline</span>';
            }

            $item .= '<p>'.$this->e($issue->message).'</p>';

            if ($issue->snippet !== null && trim($issue->snippet) !== '') {
                $item .= sprintf('<pre><code>%s</code></pre>', $this->e($issue->snippet));
            }

            $lines[] = $item.'</li>';
        }

        $lines[] = '</ul>';

        return implode("\n", $lines);
    }

    private function suggestions(Report $report): string
    {
        $suggestions = $report->suggestions();

        if ($suggestions === []) {
            return '';
        }

        $lines = ['<section id="suggestions">', sprintf('<h2>Suggestions (%d)</h2>', count($suggestions)), '<p class="none">Optional, not counted in the score.</p>'];

        foreach ($suggestions as $run) {
            $lines[] = $this->check($report, $run, false);
        }

        $lines[] = '</section>';

        return implode("\n", $lines);
    }

    private function suppressed(Report $report): string
    {
        $runs = $report->withSuppressed();

        if ($runs === []) {
            return '';
        }

        $count = array_sum(array_map(static fn (CheckRun $run): int => count($run->result->suppressed), $runs));
        $lines = ['<section id="silenced">', sprintf('<h2>Silenced by the team (%d)</h2>', $count), '<p class="none">Not counted in the score.</p>', '<ul class="plain">'];

        foreach ($runs as $run) {
            foreach ($run->result->suppressed as $suppressed) {
                $location = $report->location($suppressed->issue);
                $lines[] = sprintf(
                    '<li><code class="id">%s</code>%s: %s (%s)</li>',
                    $this->e($run->check->id()),
                    $location !== null ? ' <code class="location">'.$this->e($location).'</code>' : '',
                    $this->e($suppressed->reason),
                    $suppressed->source === 'config' ? 'ignore rule in config/scorecard.php' : 'scorecard-ignore comment'
                );
            }
        }

        $lines[] = '</ul>';
        $lines[] = '</section>';

        return implode("\n", $lines);
    }

    private function crashed(Report $report): string
    {
        $errors = $report->withStatus(Status::Error);

        if ($errors === []) {
            return '';
        }

        $lines = ['<section id="crashed">', sprintf('<h2>Checks that crashed (%d)</h2>', count($errors)), '<p class="none">Not counted in the score. This is a bug in laravel-scorecard, not in the app.</p>', '<ul class="plain">'];

        foreach ($errors as $run) {
            $lines[] = sprintf('<li><code class="id">%s</code>: %s</li>', $this->e($run->check->id()), $this->e((string) $run->result->reason));
        }

        $lines[] = '</ul>';
        $lines[] = sprintf('<p><a href="%s/issues/new?template=bug.yml" rel="noopener noreferrer">Report it</a></p>', Scorecard::REPOSITORY_URL);
        $lines[] = '</section>';

        return implode("\n", $lines);
    }

    private function notes(Report $report): string
    {
        if ($report->notes === []) {
            return '';
        }

        $lines = ['<section id="notes">', '<h2>Notes</h2>', '<ul class="plain">'];

        foreach ($report->notes as $note) {
            $lines[] = '<li>'.$this->e($note).'</li>';
        }

        $lines[] = '</ul>';
        $lines[] = '</section>';

        return implode("\n", $lines);
    }

    private function footer(): string
    {
        return sprintf(
            '<footer><p>Score model %d: checks count by severity (critical 10, high 5, medium 3, low 1). A failing critical check caps the score at 49, a failing high check at 89, any other failing check at 99. <a href="%s#scores" rel="noopener noreferrer">How scores work</a></p></footer>',
            ScoreCalculator::MODEL_VERSION,
            Scorecard::REPOSITORY_URL
        );
    }

    /**
     * Metadata of a check, which ships with the package: escaped, then
     * `code` and https links are formatted.
     */
    private function format(string $text): string
    {
        $parts = explode('`', $text);
        // An unpaired backtick stays as text: the last part has no closing one.
        $last = count($parts) % 2 === 0 ? count($parts) - 1 : -1;
        $html = '';

        foreach ($parts as $number => $part) {
            if ($number % 2 === 1 && $number !== $last) {
                $html .= '<code>'.$this->e($part).'</code>';
            } else {
                $html .= $this->linked(($number === $last ? '`' : '').$part);
            }
        }

        return $html;
    }

    /**
     * Raw text with https links: the links are found before escaping, so
     * quotes or brackets around a link never end up inside it, and each
     * piece is escaped once.
     */
    private function linked(string $text): string
    {
        $pieces = preg_split('~(https://[^\s<>"\'`]+)~', $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($pieces === false) {
            return $this->e($text);
        }

        $html = '';

        foreach ($pieces as $number => $piece) {
            if ($number % 2 === 0) {
                $html .= $this->e($piece);

                continue;
            }

            // Punctuation after a link belongs to the sentence.
            $url = rtrim($piece, '.,;:)');
            $href = $this->e($url);
            $html .= sprintf('<a href="%s" rel="noopener noreferrer">%s</a>%s', $href, $href, $this->e(substr($piece, strlen($url))));
        }

        return $html;
    }

    /**
     * Text from the report as XML-safe HTML: invalid UTF-8 and the
     * noncharacters U+FFFE and U+FFFF become U+FFFD, and control characters,
     * which XML does not allow, are dropped.
     */
    private function e(string $text): string
    {
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');

        // Valid UTF-8 after ENT_SUBSTITUTE, so the /u pattern cannot fail.
        return (string) preg_replace('/[\x{FFFE}\x{FFFF}]/u', "\u{FFFD}", $escaped);
    }

    private static function level(?int $score): string
    {
        return match (true) {
            $score === null => 'na',
            $score >= 90 => 'green',
            $score >= 50 => 'orange',
            default => 'red',
        };
    }

    private static function severityLevel(Severity $severity): string
    {
        return $severity === Severity::Critical || $severity === Severity::High ? 'red' : 'orange';
    }

    private static function number(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
