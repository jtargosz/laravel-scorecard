<?php

namespace Jtargosz\Scorecard\Tests\Unit;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Jtargosz\Scorecard\Baseline\Fingerprint;
use Jtargosz\Scorecard\Checks\Category;
use Jtargosz\Scorecard\Checks\CheckResult;
use Jtargosz\Scorecard\Checks\Issue;
use Jtargosz\Scorecard\Checks\Severity;
use Jtargosz\Scorecard\Checks\SuppressedIssue;
use Jtargosz\Scorecard\Engine\CheckRun;
use Jtargosz\Scorecard\Engine\Profile;
use Jtargosz\Scorecard\Engine\Runner;
use Jtargosz\Scorecard\Report\HtmlRenderer;
use Jtargosz\Scorecard\Report\Report;
use Jtargosz\Scorecard\Scoring\ScoreCalculator;
use Jtargosz\Scorecard\Tests\Fixtures\FakeCheck;
use PHPUnit\Framework\TestCase;

class HtmlRendererTest extends TestCase
{
    private const SNAPSHOTS = __DIR__.'/../Fixtures/snapshots/';

    public function test_the_report_is_well_formed_and_runs_no_code(): void
    {
        $html = (new HtmlRenderer)->render($this->report($this->allSections()));
        $xpath = $this->xpath($html);

        $this->assertStringStartsWith("<!DOCTYPE html>\n", $html);

        // The policy allows exactly the stylesheet in the page.
        preg_match('~<style>(.*)</style>~s', $html, $style);
        $csp = $this->attribute($xpath, '//*[local-name()="meta"][@http-equiv="Content-Security-Policy"]', 'content');
        $this->assertStringContainsString("default-src 'none'", $csp);
        $this->assertStringContainsString("style-src 'sha256-".base64_encode(hash('sha256', $style[1], true))."'", $csp);
        $this->assertLessThan(strpos($html, '<style>'), strpos($html, 'Content-Security-Policy'));

        $this->assertSame(0, $xpath->query('//*[local-name()="script" or local-name()="img" or local-name()="iframe" or local-name()="object"]')->length);
        $this->assertSame(0, $xpath->query('//@style | //@src | //@*[starts-with(local-name(), "on")]')->length);

        foreach ($xpath->query('//@href') as $href) {
            $this->assertMatchesRegularExpression('~^(#[a-z-]+|https://)~', $href->nodeValue);
        }

        foreach ($xpath->query('//*[local-name()="a"][starts-with(@href, "https://")]') as $link) {
            $this->assertInstanceOf(DOMElement::class, $link);
            $this->assertSame('noopener noreferrer', $link->getAttribute('rel'));
        }
    }

    public function test_score_gauges_are_labelled(): void
    {
        $report = $this->report($this->allSections());
        $xpath = $this->xpath((new HtmlRenderer)->render($report));
        $labels = array_map(static fn ($node) => $node->nodeValue, iterator_to_array($xpath->query('//*[local-name()="nav"]//*[local-name()="svg"]/@aria-label')));
        $label = static fn (string $name, ?int $score): string => $score === null ? $name.': n/a' : sprintf('%s: %d of 100', $name, $score);

        $this->assertNull($report->scores->category(Category::Performance), 'production-only checks and a suggestion leave performance unscored');
        $this->assertSame([
            $label('Overall', $report->scores->overall),
            $label('Security', $report->scores->category(Category::Security)),
            'Performance: n/a',
            $label('Reliability', $report->scores->category(Category::Reliability)),
        ], $labels);
        $this->assertSame(['#security', '#performance', '#reliability'], array_map(static fn ($node) => $node->nodeValue, iterator_to_array($xpath->query('//*[local-name()="nav"]//@href'))));
    }

    public function test_failed_checks_are_open_in_fix_order_and_the_rest_is_folded(): void
    {
        $html = (new HtmlRenderer)->render($this->report([
            new CheckRun(new FakeCheck('small', Category::Reliability, Severity::Low), CheckResult::failed(new Issue('Small.'))),
            new CheckRun(new FakeCheck('big', Category::Reliability, Severity::High), CheckResult::failed(new Issue('Big.'))),
            new CheckRun(new FakeCheck('fine', Category::Reliability), CheckResult::passed()),
            new CheckRun(new FakeCheck('no-horizon', Category::Reliability), CheckResult::skipped('Horizon is not installed.')),
            new CheckRun(new FakeCheck('off', Category::Reliability), CheckResult::disabled()),
            new CheckRun(new FakeCheck('cached', Category::Performance), CheckResult::skipped(Runner::PRODUCTION_ONLY)),
        ]));
        $xpath = $this->xpath($html);

        $this->assertLessThan(strpos($html, '>small</code>'), strpos($html, '>big</code>'));
        $this->assertSame(2, $xpath->query('//*[@id="reliability"]//*[local-name()="details"][@class="check"][@open="open"]')->length);
        $this->assertSame(['Passed (1)', 'Skipped (1)', 'Disabled (1)'], array_map(
            static fn ($node) => trim($node->textContent),
            iterator_to_array($xpath->query('//*[@id="reliability"]//*[local-name()="details"][@class="group"][not(@open)]/*[local-name()="summary"]'))
        ));
        $this->assertStringContainsString('<code class="id">no-horizon</code>: Horizon is not installed.', $html);
        $this->assertStringContainsString('1 check runs only in production. Add <code>--production</code> to include it.', $html);
        $this->assertStringContainsString('<span class="extra">overall +', $html);
    }

    public function test_long_lists_fold_after_20_issues_and_new_issues_come_first(): void
    {
        $issues = array_map(fn (int $line) => new Issue('dd() left in code.', 'app/Debug.php', $line, 'dd($x'.$line.');'), range(1, 23));
        $runs = [new CheckRun(new FakeCheck('debug-calls-left', Category::Reliability), CheckResult::failed(...$issues))];
        $known = array_fill_keys(array_slice(Fingerprint::forIssues('debug-calls-left', $issues), 0, 22), true);

        $html = (new HtmlRenderer)->render($this->report($runs, baselined: $known));
        $xpath = $this->xpath($html);

        $this->assertSame(20, $xpath->query('//*[local-name()="details"][@class="check"]/*[local-name()="div"]/*[local-name()="ul"]/*[local-name()="li"]')->length);
        $this->assertSame('3 more issues', trim($xpath->query('//*[local-name()="details"][@class="more"]/*[local-name()="summary"]')->item(0)->textContent));
        $this->assertLessThan(strpos($html, 'dd($x1);'), strpos($html, 'dd($x23);'), 'the new issue first');
        $this->assertSame(22, substr_count($html, 'known, in the baseline'));
        $this->assertStringContainsString('Baseline <code>scorecard-baseline.json</code>: 22 known, 1 new issue.', $html);
    }

    public function test_data_from_the_app_is_printed_as_text(): void
    {
        $attack = '</code><script>alert(1)</script>"><img src=x onerror=alert(1)>';
        $html = (new HtmlRenderer)->render($this->report([
            new CheckRun(
                new FakeCheck('x"><img src=x onerror=alert(1)>', Category::Security, Severity::High),
                CheckResult::failed(new Issue($attack."\xFF\x01", 'resources/views/'.$attack.'.blade.php', 3, '{!! $x !!} '.$attack))
            ),
        ]));
        $xpath = $this->xpath($html);

        $this->assertSame(0, $xpath->query('//*[local-name()="script" or local-name()="img"]')->length);
        $this->assertSame(0, $xpath->query('//@src | //@*[starts-with(local-name(), "on")]')->length);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString("\u{FFFD}", $html);
        $this->assertStringNotContainsString("\x01", $html);
        $this->assertStringNotContainsString('<code>$x</code>', $html, 'backticks are formatted only in check metadata');
    }

    public function test_check_metadata_gets_code_and_links(): void
    {
        $html = (new HtmlRenderer)->render($this->report([
            new CheckRun(new FakeCheck('framework-eol', Category::Security, Severity::High), CheckResult::failed(new Issue('Old.'))),
        ]));

        $this->assertStringContainsString('<pre><code>php artisan scorecard --only=framework-eol</code></pre>', $html);
        $this->assertStringContainsString('<a href="https://github.com/jtargosz/laravel-scorecard/blob/main/docs/checks/framework-eol.md" rel="noopener noreferrer">Docs</a>', $html);
    }

    public function test_report_matches_the_snapshot(): void
    {
        $this->assertSnapshot('report.html', (new HtmlRenderer)->render($this->report($this->allSections(), notes: ['A note for the team.'])));
    }

    public function test_the_same_report_gives_the_same_file(): void
    {
        $report = $this->report($this->allSections());

        $this->assertSame((new HtmlRenderer)->render($report), (new HtmlRenderer)->render($report));
    }

    /**
     * @return list<CheckRun>
     */
    private function allSections(): array
    {
        $suppressed = new Issue('dump() left in code.', 'app/Support/Debug.php', 4, 'dump($x);');

        return [
            new CheckRun(new FakeCheck('app-key-set', Category::Security, Severity::Critical), CheckResult::failed(new Issue('APP_KEY is not set.', configKey: 'app.key'))),
            new CheckRun(new FakeCheck('csrf-protection'), CheckResult::passed()),
            new CheckRun(new FakeCheck('config-cached', Category::Performance), CheckResult::skipped(Runner::PRODUCTION_ONLY)),
            new CheckRun(
                new FakeCheck('debug-calls-left', Category::Reliability),
                CheckResult::failed(new Issue('dd() left in code.', 'app/Http/Controllers/UserController.php', 12, 'dd($user);'))
                    ->withSuppressed([new Issue('dd() left in code.', 'app/Http/Controllers/UserController.php', 12, 'dd($user);')], [new SuppressedIssue($suppressed, 'shown on the support page')])
            ),
            new CheckRun(new FakeCheck('queue-retry-after', Category::Reliability), CheckResult::skipped('Horizon is not installed.')),
            new CheckRun(new FakeCheck('lazy-loading-prevention', Category::Performance, Severity::Suggestion), CheckResult::failed(new Issue('Lazy loading is not prevented.'))),
            new CheckRun(new FakeCheck('broken', Category::Reliability), CheckResult::error('RuntimeException: boom')),
        ];
    }

    /**
     * @param  list<CheckRun>  $runs
     * @param  array<string, true>  $baselined
     * @param  list<string>  $notes
     */
    private function report(array $runs, Profile $profile = Profile::Development, array $baselined = [], array $notes = []): Report
    {
        $calculator = new ScoreCalculator;
        $impacts = [];

        foreach ($runs as $run) {
            if ($run->result->status->value === 'failed') {
                $impacts[$run->check->id()] = $calculator->impact($runs, $run);
            }
        }

        return new Report(
            '0.2.0', '13.0.0', '8.4.0', 'local', $profile, $runs, $calculator->calculate($runs), $impacts, $notes,
            new DateTimeImmutable('2026-12-01T10:00:00+00:00'),
            baselined: $baselined,
            baselineFile: $baselined === [] ? null : 'scorecard-baseline.json',
        );
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($html, LIBXML_NONET);
        $errors = array_map(static fn ($error) => trim($error->message).' on line '.$error->line, libxml_get_errors());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->assertTrue($loaded, 'well-formed XML: '.implode('; ', $errors));

        return new DOMXPath($document);
    }

    private function attribute(DOMXPath $xpath, string $query, string $name): string
    {
        $node = $xpath->query($query)->item(0);
        $this->assertInstanceOf(DOMElement::class, $node, $query);

        return $node->getAttribute($name);
    }

    private function assertSnapshot(string $name, string $actual): void
    {
        $path = self::SNAPSHOTS.$name;

        if (! is_file($path) || getenv('UPDATE_SNAPSHOTS')) {
            @mkdir(self::SNAPSHOTS, 0775, true);
            file_put_contents($path, $actual);
            $this->markTestIncomplete("Snapshot {$name} written, review it and run the tests again.");
        }

        $this->assertSame(file_get_contents($path), $actual);
    }
}
